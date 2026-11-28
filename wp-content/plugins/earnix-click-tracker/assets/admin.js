(() => {
    const config = window.earnixClickAdmin;
    const root = document.getElementById('earnix-click-admin');
    if (!root || !config) return;

    const by = selector => root.querySelector(selector);
    const filters = by('[data-filters]');
    const categoryFilter = filters.elements.namedItem('category');
    const itemFilter = filters.elements.namedItem('item');
    const status = by('[data-status]');
    const report = by('[data-report]');
    const drawer = by('[data-drawer]');
    const settings = by('[data-settings]');
    const exportButton = by('[data-export]');
    const more = by('[data-more]');
    const formatter = new Intl.NumberFormat('fa-IR', {maximumFractionDigits: 1});
    const number = value => formatter.format(Number(value));
    const digits = value => String(value).replace(/[0-9]/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);
    const percent = (count, total) => number(total ? count / total * 100 : 0) + '٪';

    let allItems = [];
    let activeFilters = {};
    let request;
    let timelineRequest;
    let page = 1;
    let data;
    let actor = '';
    let before = null;
    const charts = new Map();

    function showStatus(target, message, isError = false) {
        target.textContent = message;
        target.hidden = !message;
        target.toggleAttribute('data-error', isError);
    }

    function make(tag, value, className) {
        const element = document.createElement(tag);
        if (value !== undefined) element.textContent = value;
        if (className) element.className = className;
        return element;
    }

    async function post(action, fields, signal) {
        const body = new URLSearchParams({...fields, action, nonce: config.nonce});
        const response = await fetch(config.ajax, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', body, signal
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || 'ارتباط با گزارش برقرار نشد.');
        return result.data;
    }

    function setItems() {
        const category = categoryFilter.value;
        const selection = itemFilter.value;
        const options = [new Option('همه مؤسسات', '')];
        for (const item of allItems) {
            if (category && item.category !== category) continue;
            const label = category ? item.name : item.name + ' · ' + config.categories[item.category];
            options.push(new Option(label, item.category + '/' + item.item_key));
        }
        itemFilter.replaceChildren(...options);
        if (options.some(option => option.value === selection)) itemFilter.value = selection;
    }

    function addLine(container, label, text, className) {
        const li = make('li', undefined, className);
        li.append(make('span', label), make('strong', text));
        container.append(li);
    }

    function renderSummary(summary, top) {
        const {total, kinds, categories} = summary;
        const nonmembers = kinds.guest.clicks + kinds.anonymous.clicks;
        by('[data-total]').textContent = number(total);
        const audience = by('[data-audience]');
        audience.replaceChildren();
        const clicks = value => number(value) + ' · ' + percent(value, total);
        addLine(audience, 'اعضا · ' + number(kinds.member.people) + ' یکتا', clicks(kinds.member.clicks), 'ect-member-key');
        addLine(audience, 'غیراعضا · حدود ' + number(summary.nonmember_people) + ' یکتا', clicks(nonmembers), 'ect-nonmember-key');
        addLine(audience, 'مهمان ثبت‌شده · ' + number(kinds.guest.people) + ' یکتا', clicks(kinds.guest.clicks), 'ect-subgroup');
        addLine(audience, 'ناشناس · حدود ' + number(kinds.anonymous.people) + ' یکتا', clicks(kinds.anonymous.clicks), 'ect-subgroup');

        const categoryList = by('[data-categories]');
        categoryList.replaceChildren();
        for (const [key, label] of Object.entries(config.categories)) {
            addLine(categoryList, label, clicks(categories[key]));
        }
        const rank = by('[data-top]');
        rank.replaceChildren();
        for (const item of top) addLine(rank, item.name + ' · ' + config.categories[item.category], number(item.clicks));
        if (!top.length) rank.append(make('li', 'برای این فیلترها کلیکی ثبت نشده است.'));
    }

    function renderCharts() {
        for (const chart of charts.values()) chart.destroy();
        charts.clear();
        const {trend, summary} = data;
        const hasTrend = trend.some(bucket => Number(bucket.clicks));
        by('[data-trend-caption]').textContent = activeFilters.from || activeFilters.to ? 'بر پایهٔ فیلتر تاریخ' : '۳۰ روز منتهی به امروز';
        by('[data-trend-empty]').hidden = hasTrend;
        by('.ect-line').hidden = !hasTrend;
        if (typeof window.Chart !== 'function') return;

        const colors = getComputedStyle(root);
        const read = name => colors.getPropertyValue(name).trim();
        const color = read('--muted');
        const grid = read('--line');
        const accent = read('--accent-fill');
        const categoryColors = Object.keys(config.categories).map((_, index) => read('--category-' + (index + 1)));
        const font = {family: 'EarnixVazirmatn, Tahoma, sans-serif', size: 11};
        const options = {
            responsive: true, maintainAspectRatio: false,
            plugins: {legend: {display: false}, tooltip: {rtl: true, textDirection: 'rtl', bodyFont: font, titleFont: font}},
        };
        const axis = {grid: {color: grid}, ticks: {color, font}};
        const numeric = {beginAtZero: true, grid: {color: grid}, ticks: {color, font, precision: 0, callback: value => number(value)}};
        const chart = (name, settings) => charts.set(name, new window.Chart(by('[data-chart="' + name + '"]'), settings));

        if (hasTrend) {
            chart('trend', {
                type: 'line',
                data: {
                    labels: trend.map(bucket => digits(bucket.label)),
                    datasets: [{label: 'کلیک', data: trend.map(bucket => Number(bucket.clicks)), borderColor: accent,
                        backgroundColor: read('--trend-fill'), fill: true, tension: .26, pointRadius: 2, borderWidth: 2.5}]
                },
                options: {...options, scales: {x: {...axis, reverse: true, ticks: {...axis.ticks, maxTicksLimit: 7}}, y: {...numeric, position: 'right'}}}
            });
        }

        const members = summary.kinds.member.clicks;
        const other = summary.total - members;
        chart('audience', {
            type: 'doughnut',
            data: {labels: summary.total ? ['اعضا', 'غیراعضا'] : ['بدون داده'],
                datasets: [{data: summary.total ? [members, other] : [1], borderWidth: 0,
                    backgroundColor: summary.total ? [accent, read('--chart-alt')] : [grid]}]},
            options: {...options, cutout: '70%', plugins: {...options.plugins, tooltip: {...options.plugins.tooltip, enabled: !!summary.total}}}
        });
        chart('categories', {
            type: 'bar',
            data: {
                labels: Object.values(config.categories),
                datasets: [{label: 'کلیک', data: Object.keys(config.categories).map(key => summary.categories[key]),
                    backgroundColor: categoryColors, borderRadius: 6, maxBarThickness: 22}]
            },
            options: {...options, indexAxis: 'y', scales: {x: {...numeric, reverse: true}, y: {...axis, position: 'right'}}}
        });
    }

    function renderLog(log) {
        const body = by('[data-log]');
        body.replaceChildren();
        for (const row of log.rows) {
            const tr = make('tr');
            const values = [row.name || '—', row.mobile || '—', row.kind, row.category, row.item,
                digits(row.date), digits(row.time), number(row.clicks)];
            values.forEach((value, index) => {
                const cell = make('td');
                const text = make('bdi', value);
                if ([1, 5, 6].includes(index)) text.dir = 'ltr';
                if (index === 2) {
                    text.className = 'ect-user-type';
                    text.dataset.kind = row.kind;
                }
                if (index === 7) text.className = 'ect-click-count';
                cell.append(text);
                tr.append(cell);
            });
            const cell = make('td');
            const details = make('button', 'جزئیات');
            details.type = 'button';
            details.className = 'ect-details-button';
            details.addEventListener('click', () => openDetails(row));
            cell.append(details);
            tr.append(cell);
            body.append(tr);
        }
        page = log.page;
        const logTable = by('[data-log-table]');
        logTable.hidden = log.count === 0;
        logTable.scrollTop = 0;
        by('[data-pager]').hidden = log.count === 0;
        by('[data-page-label]').textContent = 'صفحهٔ ' + number(page) + ' از ' + number(log.pages) + ' · ' + number(log.count) + ' ردیف';
        by('[data-next-page="-1"]').disabled = page <= 1;
        by('[data-next-page="1"]').disabled = page >= log.pages;
        const hasFilters = Object.values(activeFilters).some(value => value.trim() !== '');
        showStatus(by('[data-log-status]'), log.count ? '' : (
            hasFilters ? 'کلیکی با این فیلترها یافت نشد.' : 'هنوز کلیکی ثبت نشده است. با اولین بازدید ثبت‌شده از سایت یک مؤسسه، لاگ اینجا نمایش داده می‌شود.'
        ));
    }

    async function load(nextPage = 1, onlyLog = false) {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        const payload = onlyLog ? activeFilters : Object.fromEntries(new FormData(filters));
        const message = onlyLog ? by('[data-log-status]') : status;
        showStatus(message, onlyLog ? 'در حال بارگذاری صفحه…' : 'در حال بارگذاری گزارش…');
        if (!onlyLog) exportButton.disabled = true;
        try {
            const result = await post('earnix_click_report', {
                ...payload, page: String(nextPage), section: onlyLog ? 'log' : ''
            }, controller.signal);
            if (controller.signal.aborted) return;
            showStatus(message, '');
            if (!onlyLog) {
                data = result;
                activeFilters = payload;
                allItems = data.items;
                setItems();
                report.hidden = false;
                for (const [key, period] of Object.entries(data.cards)) {
                    by('[data-count="' + key + '"]').textContent = number(period.count);
                    const change = by('[data-change="' + key + '"]');
                    change.textContent = period.change === null ? '—' : (period.change > 0 ? '+' : '') + number(period.change) + '٪';
                    change.toggleAttribute('data-unavailable', period.change === null);
                    change.toggleAttribute('data-decrease', period.change < 0);
                }
                renderSummary(data.summary, data.top);
                renderCharts();
            }
            renderLog(result.log);
        } catch (error) {
            if (!controller.signal.aborted) showStatus(message, error.message, true);
        } finally {
            if (!controller.signal.aborted && !onlyLog) exportButton.disabled = !data;
        }
    }

    function appendTimeline(row) {
        const li = make('li');
        li.append(make('strong', row.item + ' · ' + row.category));
        const facts = make('p', digits(row.date) + ' · ' + digits(row.time) + ' · ' + row.device, 'ect-muted');
        const links = make('div', undefined, 'ect-timeline-links');
        for (const [href, label] of [[row.source, 'صفحهٔ مبدأ'], [row.destination, 'لینک مقصد']]) {
            const url = new URL(href, location.origin);
            if (!['http:', 'https:'].includes(url.protocol)) continue;
            const link = make('a', label);
            link.href = url.href;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            links.append(link);
        }
        li.append(facts, links);
        by('[data-timeline]').append(li);
    }

    async function loadTimeline() {
        timelineRequest?.abort();
        const controller = new AbortController();
        timelineRequest = controller;
        const info = by('[data-timeline-status]');
        showStatus(info, 'در حال بارگذاری خط زمانی…');
        more.disabled = true;
        try {
            const result = await post('earnix_click_timeline', {...activeFilters, actor, before: before ? String(before) : ''}, controller.signal);
            if (!drawer.open || controller.signal.aborted) return;
            for (const row of result.rows) appendTimeline(row);
            before = result.next;
            more.hidden = !before;
            showStatus(info, result.rows.length ? '' : 'کلیکی در این بازه یافت نشد.');
        } catch (error) {
            if (!controller.signal.aborted) showStatus(info, error.message, true);
        } finally {
            if (!controller.signal.aborted) more.disabled = false;
        }
    }

    function openDetails(row) {
        actor = row.actor;
        before = null;
        by('[data-person]').textContent = [row.name, row.mobile, row.kind].filter(Boolean).join(' · ');
        by('[data-timeline]').replaceChildren();
        more.hidden = true;
        drawer.showModal();
        loadTimeline();
    }

    function exportReport(person = '') {
        const form = make('form');
        form.method = 'POST';
        form.action = config.post;
        form.hidden = true;
        for (const [key, value] of Object.entries({...activeFilters, action: 'earnix_click_export', nonce: config.nonce, actor: person})) {
            const input = make('input');
            input.type = 'hidden';
            input.name = key;
            input.value = value;
            form.append(input);
        }
        document.body.append(form);
        form.submit();
        form.remove();
    }

    function theme(dark) {
        root.dataset.theme = dark ? 'dark' : 'light';
        const button = by('[data-theme-toggle]');
        button.setAttribute('aria-pressed', String(dark));
        by('[data-theme-label]').textContent = dark ? 'حالت روشن' : 'حالت تاریک';
        button.firstElementChild.className = dark ? 'ect-theme-icon dashicons dashicons-lightbulb' : 'ect-theme-icon';
        if (data) renderCharts();
    }

    by('[data-theme-toggle]').addEventListener('click', () => {
        const dark = root.dataset.theme !== 'dark';
        theme(dark);
        try { localStorage.setItem('earnix-click-admin-theme', dark ? 'dark' : 'light'); } catch {}
    });
    by('[data-open-settings]').addEventListener('click', () => settings.showModal());
    root.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
    drawer.addEventListener('close', () => { timelineRequest?.abort(); });
    categoryFilter.addEventListener('change', setItems);
    filters.addEventListener('submit', event => { event.preventDefault(); load(); });
    filters.addEventListener('reset', () => setTimeout(() => { setItems(); load(); }, 0));
    root.querySelectorAll('[data-next-page]').forEach(button =>
        button.addEventListener('click', () => load(page + Number(button.dataset.nextPage), true)));
    more.addEventListener('click', loadTimeline);
    exportButton.addEventListener('click', () => exportReport());
    by('[data-export-person]').addEventListener('click', () => exportReport(actor));
    try { theme(localStorage.getItem('earnix-click-admin-theme') === 'dark'); } catch {}
    load();
})();
