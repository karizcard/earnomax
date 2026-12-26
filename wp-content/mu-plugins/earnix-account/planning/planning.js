(() => {
    'use strict';

    const root = document.querySelector('[data-earnix-plan]');
    if (!root) return;

    const part = name => root.querySelector(`[data-plan-${name}]`);
    const config = JSON.parse(part('config').textContent);
    const { steps, markets } = config;
    const entry = new URLSearchParams(location.search);
    const openEdit = entry.get('edit') === '1';
    const openResult = entry.get('result') === '1';
    const openingSavedAssessment = openEdit || openResult;
    const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
    const date = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });
    const resultTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const colors = { gold: '#c88d31', currency: '#508aca', stocks: '#8972c7', fixed_income: '#149c84', deposit: '#498b70', property: '#b76f63', crypto: '#c46198', reserve: '#8295a1' };
    const icons = { gold: 'money-alt', currency: 'translation', stocks: 'chart-line', fixed_income: 'chart-bar', deposit: 'bank', property: 'admin-home', crypto: 'chart-area' };
    const form = part('form');
    const fieldHost = part('fields');
    const stepperItems = root.querySelectorAll('[data-plan-step]');
    let profile = {};
    let portfolioSync = null;
    let step = 0;
    let consent = false;
    let result = null;
    let resultProfile = null;
    let assessment = null;
    let busy = false;
    let retry = null;

    function element(tag, className, value) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (value !== undefined) node.textContent = value;
        return node;
    }

    function icon(name) {
        const node = element('span', `dashicons dashicons-${name}`);
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    function show(view, focus = true) {
        if (view === 'start') part('last').hidden = !result;
        root.querySelectorAll('[data-plan-view]').forEach(node => { node.hidden = node.dataset.planView !== view; });
        if (focus) root.querySelector(`[data-plan-view="${view}"] [tabindex="-1"]`)?.focus();
    }

    function feedback(message = '', action = null, error = false) {
        retry = action;
        part('feedback').hidden = !message;
        part('feedback').classList.toggle('is-error', error);
        part('message').textContent = message;
        part('retry').hidden = !action;
    }

    function setBusy(active) {
        busy = active;
        form.setAttribute('aria-busy', String(active));
        ['save', 'back', 'next'].forEach(name => { part(name).disabled = active; });
    }

    async function request(body, selected = assessment) {
        const url = new URL(config.url, location.href);
        if (!body && selected !== null) url.searchParams.set('assessment', selected);
        if (body && selected !== null) body = { ...body, assessment: selected };
        const response = await fetch(url, {
            method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
            headers: { 'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json' },
            ...(body ? { body: JSON.stringify(body) } : {}),
        });
        const data = await response.json().catch(() => null);
        if ([401, 403].includes(response.status)) throw new Error('نشست شما پایان یافته است. صفحه را دوباره باز کنید و وارد شوید.');
        if (!response.ok || !data) {
            const error = new Error(data?.message || 'اتصال به سایت برقرار نشد. دوباره تلاش کنید.');
            error.code = data?.code;
            throw error;
        }
        return data;
    }

    function select(data, updateUrl = false) {
        assessment = data.assessment ?? null;
        profile = data.draft?.profile && !Array.isArray(data.draft.profile) ? data.draft.profile : {};
        portfolioSync = data.portfolio_sync ?? null;
        step = data.draft?.step ?? 0;
        result = data.result;
        resultProfile = result ? data.profile ?? profile : null;
        part('start').hidden = !data.draft;
        part('last').hidden = !result;
        if (updateUrl && assessment !== null) {
            const url = new URL(location.href);
            url.searchParams.set('assessment', assessment);
            url.searchParams.delete('edit');
            url.searchParams.delete('result');
            history.replaceState(history.state, '', url);
        }
    }

    const moneyValue = raw => raw
        .replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
        .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
        .replace(/[٬,\s]/g, '');
    const amount = value => `${number.format(value)} تومان`;
    const portfolioLabel = id => id === 'currency' ? 'فارکس' : markets[id];
    const pct = value => `${number.format(value)}٪`;

    function profileKey(data) {
        return JSON.stringify(steps.flatMap(([, , fields]) => Object.keys(fields).map(key => {
            if (key !== 'portfolio') return data[key] ?? null;
            return data.holdings === 'yes' ? Object.keys(markets).map(id => data.portfolio?.[id] ?? null) : null;
        })));
    }

    function moneyField(key, label, value, update) {
        const wrapper = element('label', 'earnix-plan-money');
        const input = element('input');
        input.type = 'text';
        input.name = key;
        input.dir = 'ltr';
        input.inputMode = 'numeric';
        input.autocomplete = 'off';
        input.maxLength = 21;
        input.placeholder = '۰';
        input.value = value === undefined ? '' : number.format(value);
        input.addEventListener('input', () => {
            const raw = moneyValue(input.value);
            const valid = /^\d{1,15}$/.test(raw);
            input.setCustomValidity(!raw || valid ? '' : 'یک مبلغ صحیح و نامنفی وارد کنید.');
            update(valid ? Number(raw) : undefined);
            if (valid) {
                const suffix = moneyValue(input.value.slice(input.selectionStart)).length;
                input.value = number.format(Number(raw));
                let position = input.value.length;
                for (let remaining = suffix; remaining > 0 && position > 0;) {
                    if (input.value[--position] !== '٬') remaining--;
                }
                input.setSelectionRange(position, position);
            }
        });
        const control = element('span', 'earnix-plan-money-control');
        control.append(input, element('small', 'earnix-plan-money-unit', 'تومان'));
        wrapper.append(element('span', '', label), control);
        if (key === 'emergency') {
            const hint = element('small', 'earnix-plan-field-help');
            hint.append(icon('info-outline'), element('span', '', 'پولی که همین حالا برای اتفاق‌های پیش‌بینی‌نشده، مثل قطع درآمد، درمان یا تعمیر ضروری، کنار گذاشته‌اید و سریع در دسترس است. اگر چنین پس‌اندازی ندارید، صفر وارد کنید.'));
            hint.id = 'earnix-plan-emergency-help';
            input.setAttribute('aria-describedby', hint.id);
            wrapper.append(hint);
        }
        return wrapper;
    }

    function field(key, [label, type, options]) {
        if (type === 'money') return moneyField(key, label, profile[key], value => { profile[key] = value; });
        const group = element('fieldset', 'earnix-plan-field');
        group.append(element('legend', '', label));
        if (type === 'choice') {
            const choices = element('div', 'earnix-plan-choices');
            for (const [value, text] of Object.entries(options)) {
                const choice = element('label', 'earnix-plan-choice');
                const radio = element('input');
                radio.type = 'radio';
                radio.name = key;
                radio.value = value;
                radio.checked = profile[key] === value;
                radio.addEventListener('change', () => {
                    profile[key] = value;
                    if (key === 'holdings') {
                        fieldHost.querySelector('fieldset[data-portfolio]').hidden = value !== 'yes';
                    }
                });
                choice.append(radio, element('span', '', text));
                choices.append(choice);
            }
            group.append(choices);
        }
        if (type === 'range') {
            const input = element('input');
            input.type = 'range';
            input.name = key;
            input.id = `earnix-plan-${key}`;
            input.setAttribute('aria-label', label);
            [input.min, input.max] = options;
            input.value = profile[key] ?? 12;
            const rangeCard = element('div', 'earnix-plan-range-card');
            const display = element('output', 'earnix-plan-range-value');
            display.setAttribute('for', input.id);
            function renderRange() {
                const value = Number(input.value);
                display.textContent = `${number.format(value)} ماه`;
                input.setAttribute('aria-valuetext', display.textContent);
                const [min, max] = options;
                input.style.setProperty('--range-progress', `${((value - min) / (max - min)) * 100}%`);
            }
            input.addEventListener('input', () => {
                profile[key] = Number(input.value);
                renderRange();
            });
            const limits = element('div', 'earnix-plan-range-limits');
            limits.setAttribute('aria-hidden', 'true');
            limits.append(...options.map(value => element('span', '', `${number.format(value)} ماه`)));
            renderRange();
            rangeCard.append(display, input, limits);
            group.append(rangeCard);
        }
        if (type === 'portfolio') {
            group.dataset.portfolio = '';
            group.hidden = profile.holdings !== 'yes';
            const grid = element('div', 'earnix-plan-money-grid');
            for (const [id, name] of Object.entries(markets)) {
                grid.append(moneyField(`portfolio-${id}`, name, profile.portfolio?.[id], value => {
                    profile.portfolio ??= {};
                    profile.portfolio[id] = value;
                }));
            }
            group.append(grid);
        }
        return group;
    }

    function portfolioLink() {
        const link = element('a', 'earnix-plan-secondary', 'مدیریت در پرتفوی من');
        link.href = config.portfolioUrl;
        return link;
    }

    function portfolioNote() {
        const notes = [];
        if (portfolioSync.estimated) notes.push('معادل مبالغ ارزی با نرخ موجود سایت برآورد شده است.');
        if (portfolioSync.excluded) notes.push('مبالغ بدون معادل تومانی معتبر در تحلیل محاسبه نمی‌شوند.');
        return notes.join(' ');
    }

    function portfolioFields() {
        const cards = element('div', 'earnix-plan-money-grid');
        for (const [id, holdings] of Object.entries(portfolioSync.groups)) {
            const card = element('section', 'earnix-plan-review-card');
            const values = element('dl');
            for (const holding of holdings) {
                values.append(element('dt', '', holding.name), element('dd', '', holding.amount + ' ' + holding.currency));
            }
            const total = portfolioSync.totals[id];
            if (Number.isInteger(total)) {
                values.append(element('dt', '', 'ارزش محاسبه‌شده برای تحلیل'), element('dd', '', amount(total)));
            }
            card.append(element('h3', '', portfolioLabel(id)), values);
            cards.append(card);
        }
        const actions = element('div', 'earnix-plan-actions');
        actions.append(portfolioLink());
        const note = portfolioNote();
        return note ? [cards, element('p', 'earnix-plan-intro', note), actions] : [cards, actions];
    }

    function portfolioRequestValues(data) {
        const outgoing = { ...data };
        if (portfolioSync) {
            delete outgoing.holdings;
            delete outgoing.portfolio;
        }
        return outgoing;
    }

    function review() {
        const cards = element('div', 'earnix-plan-review');
        const sectionIcons = ['money-alt', 'flag', 'dashboard', 'chart-bar', 'portfolio'];
        const riskLabels = { decline: 'واکنش به افت ۱۵٪', liquidity: 'نیاز به دسترسی سریع', volatility: 'تغییر قابل‌تحمل' };
        steps.slice(0, -1).forEach(([title, , fields], index) => {
            const card = element('section', 'earnix-plan-review-card');
            card.dataset.planReviewSection = String(index);
            const head = element('div', 'earnix-plan-review-head');
            const titleGroup = element('div', 'earnix-plan-review-title');
            titleGroup.append(icon(sectionIcons[index]), element('h3', '', title));
            const actions = element('div', 'earnix-plan-actions earnix-plan-review-actions');
            if (portfolioSync && fields.portfolio) {
                const values = element('dl');
                for (const id of Object.keys(portfolioSync.groups)) {
                    const total = portfolioSync.totals[id];
                    values.append(
                        element('dt', '', portfolioLabel(id)),
                        element('dd', '', Number.isInteger(total) ? amount(total) : 'معادل تومانی در دسترس نیست')
                    );
                }
                const note = portfolioNote();
                if (note) values.append(element('dt', '', 'ارزش‌گذاری'), element('dd', '', note));
                actions.append(portfolioLink());
                head.append(titleGroup, actions);
                card.append(head, values);
                cards.append(card);
                return;
            }
            const edit = element('button', 'earnix-plan-text-button', 'ویرایش');
            edit.type = 'button';
            edit.prepend(icon('edit'));
            edit.setAttribute('aria-label', `ویرایش ${title}`);
            edit.addEventListener('click', () => { if (!busy) { step = index; renderForm(); } });
            const clear = element('button', 'earnix-plan-text-button earnix-plan-review-clear', 'پاک کردن');
            clear.type = 'button';
            clear.prepend(icon('trash'));
            clear.dataset.planClearSection = String(index);
            clear.setAttribute('aria-label', `پاک کردن پاسخ‌های ${title}`);
            clear.disabled = !Object.keys(fields).some(key => profile[key] !== undefined);
            clear.addEventListener('click', () => { void save(step, index); });
            actions.append(edit, clear);
            head.append(titleGroup, actions);
            const values = element('dl');
            for (const [key, [label, type, options]] of Object.entries(fields)) {
                if (type === 'portfolio') {
                    Object.entries(profile.holdings === 'yes' ? profile.portfolio || {} : {}).filter(([, value]) => Number.isInteger(value)).forEach(([id, value]) => {
                        values.append(element('dt', '', markets[id]), element('dd', '', amount(value)));
                    });
                    continue;
                }
                const value = profile[key];
                const display = type === 'choice' ? options[value] : type === 'money' ? amount(value) : `${number.format(value)} ماه`;
                values.append(element('dt', '', riskLabels[key] ?? label), element('dd', '', value === undefined ? '—' : display));
            }
            card.append(head, values);
            cards.append(card);
        });
        const permission = element('label', 'earnix-plan-consent');
        const checkbox = element('input');
        checkbox.type = 'checkbox';
        checkbox.name = 'consent';
        checkbox.checked = consent;
        checkbox.addEventListener('change', () => { consent = checkbox.checked; });
        const explanation = element('span', 'earnix-plan-consent-copy');
        explanation.append(element('strong', '', 'رضایت برای شروع تحلیل'), element('span', '', 'رضایت می‌دهم اطلاعات مالی این فرم، بدون نام و شمارهٔ موبایل، برای تحلیل به سرویس هوش مصنوعی ارسال شود.'));
        permission.append(icon('lock'), explanation, checkbox);
        return [cards, permission];
    }

    function renderForm(focus = true) {
        const [title, description, fields] = steps[step];
        const reviewing = step === steps.length - 1;
        const synced = portfolioSync && fields.portfolio;
        const heading = element('h2', '', title);
        heading.tabIndex = -1;
        const inputs = element('div', 'earnix-plan-fields');
        const entries = Object.entries(fields);
        if (entries.length && entries.every(([, item]) => item[1] === 'money')) inputs.classList.add('earnix-plan-money-grid');
        inputs.append(...(reviewing ? review() : synced ? portfolioFields() : entries.map(([key, spec]) => field(key, spec))));
        const intro = synced ? 'دارایی‌های ثبت‌شده در «پرتفوی من» به‌صورت خودکار اینجا نمایش داده می‌شوند.' : description;
        fieldHost.replaceChildren(heading, element('p', 'earnix-plan-intro', intro), inputs);
        fieldHost.closest('.earnix-plan-wizard').classList.toggle('is-review', reviewing);
        stepperItems.forEach((item, index) => {
            item.classList.toggle('is-complete', index < step);
            if (index === step) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
        root.querySelector('progress').value = step + 1;
        part('next').textContent = reviewing ? 'ثبت و شروع تحلیل' : 'ادامه';
        show('form', focus);
    }

    function invalidField(index) {
        const fields = steps[index][2];
        if (portfolioSync && fields.portfolio) return null;
        for (const [key, [, type]] of Object.entries(fields)) {
            if (type === 'portfolio') {
                if (profile.holdings === 'yes' && !Object.values(profile.portfolio || {}).some(value => value > 0)) return 'portfolio';
            } else if (profile[key] === undefined) {
                return key;
            }
        }
        return null;
    }

    function highlightField(index, key) {
        if (step !== index) { step = index; renderForm(false); }
        const input = form.elements.namedItem(key === 'portfolio' ? 'portfolio-gold' : key);
        (input instanceof RadioNodeList ? input[0] : input)?.focus();
        feedback(key === 'portfolio' ? 'ارزش دست‌کم یکی از دارایی‌هایتان را وارد کنید.' : 'پاسخ این بخش را کامل کنید. اگر مبلغی ندارید، صفر وارد کنید.', null, true);
    }

    async function save(nextStep = step, clearSection = null) {
        if (busy) return;
        const invalid = form.querySelector('input:invalid');
        if (invalid && !invalid.closest('[hidden]')) { invalid.reportValidity(); return; }
        setBusy(true);
        feedback();
        const revision = portfolioSync?.revision ?? null;
        const draft = portfolioRequestValues(profile);
        if (clearSection !== null) {
            for (const key of Object.keys(steps[clearSection][2])) delete draft[key];
        }
        try {
            const advancing = nextStep !== step;
            select(await request({ action: 'save', profile: draft, step: nextStep, portfolio_revision: revision }), true);
            const changed = revision !== (portfolioSync?.revision ?? null);
            if (changed) consent = false;
            if (clearSection !== null) {
                consent = false;
                renderForm(false);
                root.querySelector(`[data-plan-review-section="${clearSection}"] button`)?.focus();
                feedback(`پاسخ‌های «${steps[clearSection][0]}» از پیش‌نویس پاک شد.`);
            } else {
                if (advancing || changed) renderForm();
                if (!advancing) feedback('پیش‌نویس ذخیره شد.');
            }
        } catch (error) {
            feedback(error.message || 'ذخیرهٔ پیش‌نویس انجام نشد.', () => save(nextStep, clearSection), true);
        } finally { setBusy(false); }
    }

    async function analyze() {
        if (busy) return;
        for (let index = 0; index < steps.length - 1; index++) {
            const key = invalidField(index);
            if (key) { highlightField(index, key); return; }
        }
        if (!consent) {
            form.elements.consent?.focus();
            feedback('برای شروع تحلیل، رضایت خود را تأیید کنید.', null, true);
            return;
        }
        setBusy(true);
        feedback();
        show('loading');
        try {
            select(await request({
                action: 'analyze', profile: portfolioRequestValues(profile), step, consent,
                portfolio_revision: portfolioSync?.revision ?? null,
            }), true);
            consent = false;
            renderResult();
        } catch (error) {
            if (error.code === 'earnix_plan_portfolio_changed') {
                consent = false;
                try {
                    select(await request(null));
                    renderForm();
                    feedback(error.message, null, true);
                } catch (refreshError) {
                    renderForm();
                    feedback(refreshError.message, () => location.reload(), true);
                }
            } else {
                renderForm();
                feedback(error.message || 'تحلیل انجام نشد. دوباره تلاش کنید.', analyze, true);
            }
        } finally { setBusy(false); }
    }

    function card(title) {
        const node = element('section', 'earnix-plan-card earnix-plan-result-card');
        node.append(element('h2', '', title));
        return node;
    }

    function list(items) {
        const node = element('ul', 'earnix-plan-list');
        node.append(...items.map(item => element('li', '', item)));
        return node;
    }

    function marketCard(entry) {
        const { id, score, eligible, reason, risk, scenarios, date: asOf, series, reference } = entry;
        const node = element('article', 'earnix-plan-market');
        const title = element('h3');
        title.append(icon(icons[id]), document.createTextNode(markets[id]));
        const header = element('div', 'earnix-plan-market-head');
        header.append(title, element('strong', '', score === null ? (reference ? 'دادهٔ مرجع' : 'دادهٔ ناکافی') : pct(score)));
        node.append(header);
        if (score !== null) {
            const meter = element('meter');
            meter.min = 0;
            meter.max = 100;
            meter.value = score;
            meter.setAttribute('aria-label', `تناسب ${markets[id]}`);
            node.append(meter, element('small', 'earnix-plan-market-status', eligible ? 'متناسب با این ارزیابی' : 'فعلاً پیشنهاد نمی‌شود'));
        }
        if (reference?.source === 'nemuda') {
            node.append(element('p', '', `میانهٔ قیمت پیشنهادی هر مترمربع آپارتمان در کل ایران ${amount(reference.price_per_m2)}، بر پایهٔ ${number.format(reference.sample_count)} قیمت اعلام‌شده.`));
            node.append(element('p', 'earnix-plan-market-risk', 'این آمار آگهی است. برای برآورد بازده خرید ملک، دادهٔ معاملات و سابقهٔ کافی لازم است.'));
        } else {
            node.append(element('p', '', reason));
        }
        if (Number.isFinite(reference?.close)) node.append(element('p', '', `پایانی شاخص کل ${number.format(reference.close)} واحد`));
        if (Number.isFinite(reference?.annual_return)) node.append(element('p', '', `میانگین وزنی بازده ثبت‌شدهٔ یک‌سالهٔ دسته ${pct(reference.annual_return)}، پوشش ${number.format(reference.fund_count)} صندوق فعال`));
        if (Number.isFinite(reference?.annual_rate)) node.append(element('p', '', `نرخ مصوب گزارش‌شده برای سپردهٔ ${number.format(reference.term_months)} ماهه، سالانه ${pct(reference.annual_rate)}`));
        node.append(element('p', 'earnix-plan-market-risk', `ریسک: ${risk}`));
        if (scenarios) {
            const details = element('details', 'earnix-plan-scenarios');
            details.append(element('summary', '', `سناریوهای تاریخی ${number.format(scenarios.months)} ماهه`));
            const labels = [['low', 'بدبینانه'], ['mid', 'معمولی'], ['high', 'خوش‌بینانه']];
            const lines = element('dl');
            for (const [key, label] of labels) lines.append(element('dt', '', label), element('dd', '', pct(scenarios[key])));
            details.append(lines, element('small', '', 'برگرفته از صدک‌های ۱۰، ۵۰ و ۹۰ بازده تاریخی اسمی. هزینه و تورم در آن لحاظ نشده و پیش‌بینی آینده نیست.'));
            node.append(details);
        }
        const sourceDate = reference?.date || asOf;
        if (sourceDate) {
            const recorded = reference?.computed_at ? resultTime.format(new Date(reference.computed_at)) : date.format(new Date(`${sourceDate}T12:00:00Z`));
            node.append(element('small', 'earnix-plan-attribution', `${series}، ${recorded}`));
        }
        return node;
    }

    function renderResult() {
        const content = part('result');
        const edit = part('edit');
        const analyzed = resultProfile;
        const primary = result.markets.find(entry => entry.id === result.primary);
        const draftChanged = profileKey(analyzed) !== profileKey(profile);
        const lead = element('header', 'earnix-plan-card earnix-plan-lead');
        const title = element('h1', '', primary ? markets[primary.id] : result.readiness === 'pause' ? 'اولویت فعلی، آمادگی مالی است' : 'فعلاً بازار اول قابل پیشنهاد نیست');
        title.tabIndex = -1;
        const kicker = primary ? (result.reserve_caution ? 'گزینهٔ محتاطانه برای بخشی از سرمایهٔ اولیه' : 'بازار پیشنهادی اول') : 'نتیجهٔ ارزیابی';
        lead.append(element('p', 'earnix-plan-kicker', kicker), title, element('p', '', result.summary));
        if (draftChanged) lead.append(element('p', 'earnix-plan-intro', 'این نتیجه بر اساس پاسخ‌های آخرین تحلیل است. تغییرات پیش‌نویس هنوز تحلیل نشده‌اند.'));
        if (result.explained_by_ai === false) lead.append(element('small', 'earnix-plan-intro', 'توضیح این نتیجه، از محاسبات فرم تهیه شده است.'));
        if (typeof result.created === 'string' && !Number.isNaN(Date.parse(result.created))) {
            const timestamp = element('time', 'earnix-plan-intro', `زمان تحلیل ${resultTime.format(new Date(result.created))}`);
            timestamp.dateTime = result.created;
            lead.append(timestamp);
        }
        if ([analyzed.income, analyzed.expenses, analyzed.payments, analyzed.capital, analyzed.monthly].every(Number.isInteger)) {
            const obligations = analyzed.expenses + analyzed.payments;
            const surplus = analyzed.income - obligations;
            const budget = element('section', 'earnix-plan-review-card');
            budget.append(element('h2', '', 'مبلغ‌های استفاده‌شده در تحلیل'));
            const amounts = element('dl');
            const entries = [
                ['درآمد ماهانه', analyzed.income], ['هزینهٔ ضروری و اقساط ماهانه', obligations],
                [surplus < 0 ? 'کسری بودجهٔ ماهانه' : 'ماندهٔ بودجهٔ ماهانه', Math.abs(surplus)],
                ['سرمایهٔ اولیهٔ ثبت‌شده', analyzed.capital], ['مبلغ ماهانهٔ درخواستی', analyzed.monthly],
            ];
            if (Number.isInteger(result.monthly_applied)) entries.push(['مبلغ ماهانهٔ لحاظ‌شده در پیشنهاد', result.monthly_applied]);
            for (const [label, value] of entries) amounts.append(element('dt', '', label), element('dd', '', amount(value)));
            budget.append(amounts);
            if (!Number.isInteger(result.monthly_applied)) budget.append(element('p', 'earnix-plan-intro', 'این نتیجه با نسخهٔ قبلی محاسبه شده است. برای اعمال روش جدید، پاسخ‌ها را دوباره تحلیل کنید.'));
            lead.append(budget);
        }
        if ([analyzed.emergency, analyzed.expenses, analyzed.payments].every(Number.isInteger)) {
            const obligations = analyzed.expenses + analyzed.payments;
            const target = 3 * obligations;
            const gap = Math.max(0, target - analyzed.emergency);
            lead.append(element('p', 'earnix-plan-intro', `ذخیرهٔ ثبت‌شده ${amount(analyzed.emergency)} است.`));
            if (obligations > 0) {
                lead.append(element('p', '', `این ذخیره حدود ${number.format(analyzed.emergency / obligations)} ماه را پوشش می‌دهد. معیار سه‌ماههٔ این ارزیابی ${amount(target)} است.${gap ? ` کسری تا این معیار ${amount(gap)} است.` : ''}`));
            }
        }
        const actions = element('div', 'earnix-plan-actions');
        const recalculate = element('button', 'earnix-plan-secondary', 'تحلیل دوباره با همین پاسخ‌ها');
        recalculate.type = 'button';
        recalculate.addEventListener('click', () => { step = steps.length - 1; consent = false; feedback(); renderForm(); });
        if (!draftChanged) actions.append(recalculate);
        actions.append(edit);
        lead.append(actions);

        const comparison = card('مقایسهٔ بازارها');
        comparison.append(element('p', 'earnix-plan-intro', 'درصدها میزان تناسب بازار را نشان می‌دهند. پیشنهاد سرمایه‌گذاری به آمادگی مالی و ریسک هم بستگی دارد. بازارهای بدون دادهٔ کافی امتیاز نمی‌گیرند.'));
        const cards = element('div', 'earnix-plan-market-grid');
        cards.append(...result.markets.map(marketCard));
        comparison.append(cards);

        const allocation = card('تقسیم پیشنهادی سرمایه');
        if (result.allocation.length) {
            if (result.reserve_caution) allocation.append(element('p', 'earnix-plan-intro', 'این تقسیم فقط برای سرمایهٔ اولیه است. مبلغ ماهانه فعلاً در برنامهٔ سرمایه‌گذاری لحاظ نشده است.'));
            else if (result.monthly_applied === 0) allocation.append(element('p', 'earnix-plan-intro', 'این تقسیم فقط برای سرمایهٔ اولیه است.'));
            else if (Number.isInteger(result.monthly_applied) && profile.capital === 0) allocation.append(element('p', 'earnix-plan-intro', `این تقسیم برای بودجهٔ ماهانهٔ ${amount(result.monthly_applied)} است.`));
            const donut = element('div', 'earnix-plan-donut');
            donut.setAttribute('aria-hidden', 'true');
            let offset = 0;
            donut.style.background = `conic-gradient(${result.allocation.map(({ id, share }) => {
                const start = offset;
                offset += share;
                return `${colors[id]} ${start}% ${offset}%`;
            }).join(',')})`;
            const legend = element('ul', 'earnix-plan-legend');
            for (const { id, share } of result.allocation) {
                const item = element('li');
                const dot = element('i');
                dot.style.backgroundColor = colors[id];
                item.append(dot, element('span', '', markets[id] || 'نقد، بدون تخصیص'), element('strong', '', pct(share)));
                legend.append(item);
            }
            const diagram = element('div', 'earnix-plan-allocation');
            diagram.append(donut, legend);
            allocation.append(diagram);
        } else {
            allocation.append(element('p', 'earnix-plan-intro', 'در این ارزیابی تقسیم سرمایه پیشنهاد نشده است.'));
        }

        const risk = card('ریسک‌پذیری و وضعیت مالی');
        const riskScore = result.risk_score;
        const gauge = element('div', 'earnix-plan-gauge');
        gauge.style.setProperty('--score', String(riskScore));
        gauge.setAttribute('aria-hidden', 'true');
        const level = riskScore < 35 ? 'پایین' : riskScore < 70 ? 'متوسط' : 'بالا';
        risk.append(gauge, element('strong', '', `${level} · ${number.format(riskScore)} از ۱۰۰`), element('p', '', result.financial_status));
        const next = card('هشدارها و قدم‌های بعدی');
        if (result.warnings.length) next.append(list(result.warnings));
        next.append(list(result.next_steps));
        const overview = element('div', 'earnix-plan-insights');
        overview.append(allocation, risk);
        content.replaceChildren(lead, comparison, overview, next);
        part('last').hidden = false;
        show('result');
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (busy) return;
        if (step === steps.length - 1) { void analyze(); return; }
        for (const [key, [, type]] of Object.entries(steps[step][2])) {
            if (type === 'range' && profile[key] === undefined) profile[key] = Number(form.elements.namedItem(key).value);
        }
        const missing = invalidField(step);
        if (missing) highlightField(step, missing);
        else void save(step + 1);
    });
    part('new').addEventListener('click', () => { void startNew(); });
    part('start').addEventListener('click', () => { feedback(); renderForm(); });
    part('last').addEventListener('click', () => {
        feedback();
        if (result) renderResult();
    });
    part('back').addEventListener('click', () => {
        if (busy) return;
        feedback();
        if (step === 0) show('start');
        else { step--; renderForm(); }
    });
    part('save').addEventListener('click', () => { void save(); });
    part('edit').addEventListener('click', () => { step = 0; consent = false; feedback(); renderForm(); });
    part('retry').addEventListener('click', () => { void retry?.(); });

    async function startNew() {
        if (busy) return;
        setBusy(true);
        const button = part('new');
        button.disabled = true;
        part('start').disabled = true;
        part('last').disabled = true;
        feedback();
        try {
            select(await request({ action: 'new' }, null), true);
            consent = false;
            renderForm();
        } catch (error) {
            feedback(error.message || 'ارزیابی جدید باز نشد.', startNew, true);
        } finally {
            button.disabled = false;
            part('start').disabled = false;
            part('last').disabled = false;
            setBusy(false);
        }
    }

    async function load() {
        if (openingSavedAssessment) {
            if (openEdit) {
                part('saved-title').textContent = 'در حال باز کردن فرم ارزیابی';
                part('saved-message').textContent = 'پاسخ‌های ذخیره‌شده برای ویرایش در حال دریافت‌اند.';
            }
            feedback();
            show('saved-loading', false);
        } else {
            feedback('در حال بررسی پیش‌نویس…');
        }
        try {
            select(await request(null, entry.get('assessment')));
            feedback();
            if (openEdit && assessment) {
                step = 0;
                renderForm();
            } else if (openResult && result) {
                renderResult();
            } else if (openingSavedAssessment) {
                show('start', false);
            }
        } catch (error) {
            if (openingSavedAssessment) show('start', false);
            feedback(error.message || (openingSavedAssessment ? 'ارزیابی دریافت نشد.' : 'پیش‌نویس دریافت نشد.'), load, true);
        } finally {
            part('new').disabled = false;
        }
    }
    void load();
})();
