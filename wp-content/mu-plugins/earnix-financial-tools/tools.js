(() => {
    const root = document.querySelector('.earnix-tools');
    if (!root) return;

    const tehranTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const newYorkTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/New_York' });
    const dateOnly = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const number = (value, digits = 2) => value.toLocaleString('fa-IR', { maximumFractionDigits: digits });
    const amount = (value) => value.toLocaleString('fa-IR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const signed = (value) => value.toLocaleString('fa-IR', { maximumFractionDigits: 2, signDisplay: 'exceptZero' });

    async function fetchJson(url) {
        const response = await fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(14000) });
        if (!response.ok) throw new Error('Feed unavailable');
        return response.json();
    }

    function readNumber(raw) {
        const normalized = String(raw).trim().replace(/[۰-۹٠-٩]/g, (digit) => String(digit.charCodeAt(0) & 15))
            .replace(/٫/g, '.').replace(/−/g, '-').replace(/٬/g, ',');
        if (!/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/.test(normalized) && !/^[+-]?\.\d+$/.test(normalized)) return NaN;
        const value = Number(normalized.replace(/,/g, ''));
        return Number.isFinite(value) && Math.abs(value) <= 1e15 ? value : NaN;
    }

    function required(form, name, min = 0, max = 1e15) {
        const control = form.elements.namedItem(name);
        const value = readNumber(control.value);
        const label = control.closest('label').querySelector('span').textContent.trim();
        if (!Number.isFinite(value) || value < min || value > max) {
            throw new Error(`مقدار معتبر برای «${label}» وارد کنید.`);
        }
        return value;
    }

    const positive = (form, name) => required(form, name, 1e-12);
    const choice = (form, name) => form.elements.namedItem(name).value;
    const units = (form) => required(form, 'lots', 0) * positive(form, 'contract');
    const pipSize = (form) => choice(form, 'pip') === 'custom' ? positive(form, 'customPip') : positive(form, 'pip');
    const percent = (form, name) => required(form, name, 0, 100);

    function crossRate(feeds, from, to) {
        if (from === to) return { rate: 1, sources: 'ارز مبدأ و مقصد یکسان‌اند.' };
        const usesToman = from === 'IRT' || to === 'IRT';
        const usesEcb = !usesToman || (from !== 'USD' && to !== 'USD');
        const reference = feeds?.ecb?.rates;
        const local = feeds?.toman;
        const usdValue = (currency) => {
            if (currency === 'USD') return 1;
            if (currency === 'IRT') return 1 / local?.price;
            return reference?.USD / reference?.[currency];
        };
        const rate = to === 'IRT' ? usdValue(from) * local?.price
            : from === 'IRT' ? 1 / (local?.price * usdValue(to)) : usdValue(from) / usdValue(to);
        if (!(Number.isFinite(rate) && rate > 0)) throw new Error('نرخ مرجع این تبدیل در دسترس نیست. نرخ دستی را وارد کنید.');

        const sources = [];
        if (usesEcb && feeds.ecb.date) sources.push(`نرخ مرجع، ${dateOnly.format(new Date(`${feeds.ecb.date}T00:00:00Z`))}`);
        if (usesToman && Number.isFinite(local.timestamp)) {
            sources.push(`دلار آزاد، ${tehranTime.format(local.timestamp * 1000)}${local.stale ? ' (آخرین نرخ موجود)' : ''}`);
        }
        return { rate, sources: sources.join(' | ') };
    }

    const calculators = {
        spread(form) {
            const difference = positive(form, 'ask') - positive(form, 'bid');
            if (difference < 0) throw new Error('قیمت Ask باید برابر یا بیشتر از Bid باشد.');
            const cost = difference * units(form) * positive(form, 'conversion');
            return { total: amount(cost + required(form, 'commission')), pips: number(difference / pipSize(form), 3), cost: amount(cost), difference: number(difference, 12) };
        },
        leverage(form) {
            const exposure = units(form) * positive(form, 'price') * positive(form, 'conversion');
            const margin = exposure / required(form, 'ratio', 1);
            const share = margin / positive(form, 'capital') * 100;
            return {
                margin: amount(margin), exposure: amount(exposure), usage: `${number(share)}٪`, loss: amount(exposure * percent(form, 'move') / 100),
                context: share > 100 ? 'مارجین برآوردی از وجه آزاد واردشده بیشتر است.' : '',
            };
        },
        position(form) {
            const budget = positive(form, 'equity') * percent(form, 'risk') / 100;
            const lossPerLot = positive(form, 'pipValue') * positive(form, 'stop');
            const step = positive(form, 'lotStep');
            const steps = budget / lossPerLot / step;
            const size = Math.floor(steps + Math.min(1e-7, Number.EPSILON * steps * 4)) * step;
            return { size: `${number(size, 10)} لات`, budget: amount(budget), planned: amount(size * lossPerLot),
                context: size === 0 ? 'بودجهٔ ریسک برای یک گام حجم کافی نیست.' : '' };
        },
        pip(form) {
            const totalUnits = units(form);
            return { value: number(totalUnits * pipSize(form) * positive(form, 'conversion'), 8), units: number(totalUnits, 6) };
        },
        pnl(form) {
            const direction = choice(form, 'side') === 'long' ? 1 : -1;
            const gross = direction * (positive(form, 'exit') - positive(form, 'entry')) * units(form) * positive(form, 'conversion');
            const fee = required(form, 'fee');
            return { net: amount(gross - fee), gross: amount(gross), cost: amount(fee) };
        },
        convert(form, feeds) {
            const from = choice(form, 'from');
            const to = choice(form, 'to');
            const same = from === to;
            const manual = choice(form, 'mode') === 'manual' && !same;
            const { rate, sources } = manual ? { rate: positive(form, 'manualRate'), sources: 'نرخ واردشده توسط شما' } : crossRate(feeds, from, to);
            const result = required(form, 'amount') * rate;
            const decimals = to === 'IRT' ? 2 : 6;
            return { converted: `${number(result, decimals)} ${to}`, rate: `${number(rate, 12)} ${to}`, reverse: `${number(1 / rate, 12)} ${from}`, context: sources };
        },
        exchange(form) {
            const quantity = positive(form, 'amount');
            const sell = choice(form, 'side') === 'sell';
            const direction = sell ? -1 : 1;
            const calculate = (letter) => {
                const raw = quantity * positive(form, `price${letter}`);
                return Math.round((raw + direction * (raw * percent(form, `percent${letter}`) / 100 + required(form, `fixed${letter}`))) * 100) / 100;
            };
            const a = calculate('A');
            const b = calculate('B');
            const winner = (sell ? a > b : a < b) ? 'اول' : 'دوم';
            return {
                netA: `${number(a)} تومان`, netB: `${number(b)} تومان`, difference: `${number(Math.abs(a - b))} تومان`,
                context: a === b ? 'مبلغ نهایی در دو پیشنهاد برابر است.' : `برای ورودی‌های شما، ${sell ? 'دریافتی بیشتر' : 'پرداخت کمتر'} در صرافی ${winner} است.`,
            };
        },
        basis(form) {
            const change = required(form, 'next', -100, 100) - required(form, 'previous', -100, 100);
            return { bps: `${signed(change * 100)} bps`, points: signed(change) };
        },
        calendar(form) {
            const raw = choice(form, 'utc');
            if (!raw) return { tehran: '—', newYork: '—' };
            const value = window.earnixSolarUtc(raw);
            if (!Number.isFinite(value.getTime())) throw new Error('تاریخ شمسی و ساعت UTC معتبر وارد کنید.');
            return { tehran: tehranTime.format(value), newYork: newYorkTime.format(value) };
        },
    };

    for (const section of root.querySelectorAll('[data-calc]')) {
        const key = section.dataset.calc;
        const form = section.querySelector('[data-calc-form]');
        const error = section.querySelector('[data-calc-error]');
        const outputs = section.querySelectorAll('[data-calc-result]');
        const context = section.querySelector('[data-calc-context]');
        const manual = section.querySelector('[data-manual-rate]');
        const customPip = form.elements.namedItem('customPip');
        let feeds = null;
        let rateLoading = key === 'convert';

        function calculate() {
            if (customPip) customPip.closest('label').hidden = choice(form, 'pip') !== 'custom';
            if (manual) manual.hidden = choice(form, 'mode') !== 'manual' || choice(form, 'from') === choice(form, 'to');
            const pending = rateLoading && choice(form, 'mode') === 'market' && choice(form, 'from') !== choice(form, 'to');
            try {
                const data = pending ? { context: 'در حال دریافت نرخ‌های مرجع' } : calculators[key](form, feeds);
                for (const result of outputs) result.value = data[result.dataset.calcResult] ?? '—';
                context.hidden = !data.context;
                context.textContent = data.context || '';
                error.hidden = true;
                error.textContent = '';
            } catch (reason) {
                for (const result of outputs) result.value = '—';
                context.hidden = true;
                error.textContent = reason.message;
                error.hidden = false;
            }
        }

        for (const control of form.elements) control.disabled = false;
        form.addEventListener('submit', (event) => { event.preventDefault(); calculate(); });
        form.addEventListener('change', calculate);
        form.addEventListener('reset', () => window.setTimeout(calculate, 0));
        const swap = section.querySelector('[data-calc-swap]');
        if (swap) {
            swap.addEventListener('click', () => {
                const from = form.elements.namedItem('from');
                const to = form.elements.namedItem('to');
                if (from.value !== to.value && choice(form, 'mode') === 'manual') {
                    const input = form.elements.namedItem('manualRate');
                    const rate = readNumber(input.value);
                    if (rate > 0) input.value = (1 / rate).toLocaleString('en-US', { useGrouping: false, maximumFractionDigits: 15 });
                }
                [from.value, to.value] = [to.value, from.value];
                calculate();
            });
            fetchJson(section.dataset.rateUrl).then((result) => { feeds = result; }).catch(() => {}).finally(() => {
                rateLoading = false;
                calculate();
            });
        }
        calculate();
    }

    const quotes = root.querySelector('[data-tool-quotes]');
    if (quotes) {
        const rows = quotes.querySelectorAll('[data-quote-row]');
        const status = quotes.querySelector('[data-quote-status]');
        const refresh = quotes.querySelector('[data-quote-refresh]');
        let available = 0;
        async function updateQuotes() {
            if (refresh.disabled) return;
            refresh.disabled = true;
            quotes.toggleAttribute('data-quotes-pending', !available);
            status.textContent = 'در حال دریافت نرخ‌ها';
            const data = await fetchJson(quotes.dataset.toolQuotes).catch(() => null);
            quotes.removeAttribute('data-quotes-pending');
            available = 0;
            let fresh = 0;
            for (const row of rows) {
                const quote = data?.rows?.[row.dataset.quoteRow];
                const time = row.querySelector('[data-quote-time]');
                const stale = row.querySelector('[data-quote-stale]');
                if (!Number.isFinite(quote?.price) || !Number.isFinite(quote.timestamp)) {
                    if (time.dateTime) { stale.hidden = false; available += 1; }
                    continue;
                }
                available += 1;
                if (!quote.stale) fresh += 1;
                row.querySelector('[data-quote-value]').textContent = number(quote.price, Number(row.dataset.digits));
                row.querySelector('[data-quote-change]').textContent = Number.isFinite(quote.change) ? `${signed(quote.change)}٪` : '—';
                time.dateTime = new Date(quote.timestamp * 1000).toISOString();
                time.textContent = tehranTime.format(quote.timestamp * 1000);
                stale.hidden = !quote.stale;
            }
            status.textContent = fresh === rows.length ? 'آخرین نرخ‌های دریافتی' : available ? 'زمان ثبت هر نرخ را ببینید' : 'نرخ‌ها فعلاً در دسترس نیستند';
            refresh.disabled = false;
        }
        refresh.hidden = false;
        refresh.addEventListener('click', updateQuotes);
        updateQuotes();
    }

    function drawHistory(canvas, points) {
        const context = canvas.getContext('2d');
        if (!context) return;
        const width = canvas.width;
        const height = canvas.height;
        context.clearRect(0, 0, width, height);
        if (points.length === 0) return;
        const values = points.map((point) => point[1]);
        const low = Math.min(...values);
        const high = Math.max(...values);
        const left = 18;
        const right = width - 18;
        const bottom = height - 24;
        const x = (index) => points.length === 1 ? width / 2 : left + index * (right - left) / (points.length - 1);
        const y = (value) => high === low ? height / 2 : bottom - (value - low) * (bottom - 20) / (high - low);
        context.strokeStyle = '#a0c2d940';
        context.lineWidth = 1;
        for (let step = 1; step <= 4; step += 1) {
            const gridY = step * height / 5;
            context.beginPath(); context.moveTo(left, gridY); context.lineTo(right, gridY); context.stroke();
        }
        context.beginPath();
        context.moveTo(x(0), y(values[0]));
        values.forEach((value, index) => context.lineTo(x(index), y(value)));
        context.lineWidth = 3;
        context.lineJoin = 'round';
        context.strokeStyle = '#64e6d0';
        context.stroke();
        context.lineTo(x(values.length - 1), bottom);
        context.lineTo(x(0), bottom);
        context.closePath();
        const glow = context.createLinearGradient(0, 0, 0, bottom);
        glow.addColorStop(0, '#64e6d062');
        glow.addColorStop(1, '#64e6d000');
        context.fillStyle = glow;
        context.fill();
        context.beginPath();
        context.arc(x(values.length - 1), y(values[values.length - 1]), 6, 0, Math.PI * 2);
        context.fillStyle = '#a1f7e9';
        context.fill();
    }

    const chart = root.querySelector('[data-history]');
    if (chart) {
        const status = chart.querySelector('[data-history-status]');
        const market = chart.querySelector('[data-history-market]');
        const range = chart.querySelector('[data-history-range]');
        const canvas = chart.querySelector('[data-history-canvas]');
        const summary = chart.querySelector('[data-history-summary]');
        const cache = new Map();
        let revision = 0;
        async function updateHistory() {
            const version = ++revision;
            const option = market.selectedOptions[0];
            const url = new URL(chart.dataset.history, window.location.href);
            url.searchParams.set('market', option.value);
            const resultKey = option.value;
            summary.hidden = true;
            drawHistory(canvas, []);
            canvas.setAttribute('data-chart-pending', '');
            status.textContent = 'در حال دریافت تاریخچه';
            if (!cache.has(resultKey)) {
                cache.set(resultKey, fetchJson(url).catch(() => { cache.delete(resultKey); return null; }));
            }
            const data = await cache.get(resultKey);
            if (version !== revision) return;
            canvas.removeAttribute('data-chart-pending');
            const series = data?.periods?.[range.value];
            const points = Array.isArray(series) ? series.filter(([date, price]) => typeof date === 'string' && Number.isFinite(price) && price > 0) : [];
            if (!points.length) { status.textContent = 'تاریخچهٔ این بازه در دسترس نیست'; return; }
            const [date, latest] = points[points.length - 1];
            drawHistory(canvas, points);
            status.textContent = `${option.dataset.title} · ${dateOnly.format(new Date(`${date}T00:00:00Z`))}${data.stale ? ' · آخرین تاریخچهٔ موجود' : ''}`;
            chart.querySelector('[data-history-latest]').textContent = number(latest, Number(option.dataset.decimals));
            chart.querySelector('[data-history-change]').textContent = points.length > 1 ? `${signed((latest / points[0][1] - 1) * 100)}٪` : '—';
            chart.querySelector('[data-history-unit]').textContent = option.dataset.unit;
            summary.hidden = false;
        }
        chart.querySelector('[data-history-controls]').hidden = false;
        market.addEventListener('change', updateHistory);
        range.addEventListener('change', updateHistory);
        updateHistory();
    }

    const checklist = root.querySelector('[data-bonus-checklist]');
    if (checklist) {
        const items = Array.from(checklist.querySelectorAll('input'));
        const meter = checklist.querySelector('progress');
        const count = checklist.querySelector('[data-bonus-count]');
        function updateChecklist() {
            const checked = items.filter((item) => item.checked).length;
            meter.value = checked;
            count.textContent = `${number(checked)} از ${number(items.length)} مورد بررسی شده`;
        }
        for (const item of items) item.disabled = false;
        checklist.querySelector('[data-bonus-progress]').hidden = false;
        checklist.addEventListener('change', updateChecklist);
        updateChecklist();
    }
})();
