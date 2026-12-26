(() => {
    const detail = document.querySelector('[data-symbol-detail]');
    const chart = detail?.querySelector('[data-symbol-chart]');
    if (!chart) return;

    const quote = detail.querySelector('[data-symbol-quote]');
    const calculator = detail.querySelector('[data-symbol-calculator]');
    const valueFormat = new Intl.NumberFormat('fa-IR', { maximumSignificantDigits: 10 });
    const compactFormat = new Intl.NumberFormat('fa-IR', { notation: 'compact', maximumSignificantDigits: 4 });
    const percent = new Intl.NumberFormat('fa-IR', { style: 'percent', maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const longDate = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const shortDate = new Intl.DateTimeFormat('fa-IR', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    const unit = chart.dataset.symbolUnit;
    const find = (name) => chart.querySelector(`[data-symbol-${name}]`);

    if (calculator) {
        const quantity = calculator.querySelector('input');
        const output = calculator.querySelector('output');
        const updateEstimate = () => {
            const price = Number(quote.dataset.symbolPrice);
            const total = quantity.valueAsNumber * price;
            output.value = price > 0 && quantity.value !== '' && quantity.validity.valid && Number.isFinite(total)
                ? `${valueFormat.format(total)} ${unit}` : '—';
        };
        calculator.hidden = false;
        calculator.addEventListener('input', updateEstimate);
        quote.addEventListener('earnix:symbol-quote', updateEstimate);
        updateEstimate();
    }

    const status = find('status');
    const periods = find('periods');
    const drawing = find('drawing');
    const figure = find('figure');
    const marker = find('point');
    const picker = chart.querySelector('input[type="range"]');
    const reading = find('reading');
    const retry = find('retry');
    const table = find('table');
    const oneDay = 86400000;
    let rows = [];
    let points = [];
    let days = 30;
    let stale = false;

    function selectPoint(index) {
        const point = points[index];
        if (!point) return;
        picker.value = index;
        marker.style.left = `${point.x * 100}%`;
        marker.style.top = `${point.y * 100}%`;
        const text = `${longDate.format(point.time)} · ${valueFormat.format(point.price)} ${unit}`;
        reading.value = text;
        picker.setAttribute('aria-valuetext', text);
    }

    function labels(parent, values, format) {
        parent.replaceChildren(...values.map((value) => {
            const item = document.createElement('span');
            item.textContent = format.format(value);
            return item;
        }));
    }

    function render() {
        const latest = rows.at(-1);
        const window = rows.filter(({ time }) => time >= latest.time - (days - 1) * oneDay);
        const first = window[0];
        const prices = window.map(({ price }) => price);
        const low = Math.min(...prices);
        const high = Math.max(...prices);
        const padding = (high - low || high * .04) * .1;
        const min = Math.max(0, low - padding);
        const max = high + padding;
        const span = latest.time - first.time;
        points = window.map((row) => ({
            ...row, x: span ? (row.time - first.time) / span : .5,
            y: (max - row.price) / (max - min),
        }));
        const line = points.map(({ x, y }, i) => `${i ? 'L' : 'M'}${(x * 640).toFixed(2)},${(y * 220).toFixed(2)}`).join(' ');
        find('line').setAttribute('d', line);
        find('area').setAttribute('d', points.length > 1 ? `${line} L640,220 H0 Z` : '');
        labels(find('y'), Array.from({ length: 5 }, (_, i) => max - i * (max - min) / 4), compactFormat);
        labels(find('dates'), span ? [first.time, first.time + span / 2, latest.time] : [latest.time], shortDate);

        picker.max = points.length - 1;
        picker.disabled = points.length < 2;
        const change = latest.price / first.price - 1;
        find('min').textContent = valueFormat.format(low);
        find('max').textContent = valueFormat.format(high);
        const performance = find('performance');
        performance.textContent = points.length > 1 ? percent.format(change) : '—';
        performance.dataset.direction = String(Math.sign(change));
        table.querySelector('tbody').replaceChildren(...points.slice(-7).reverse().map(({ time, price }) => {
            const row = document.createElement('tr');
            row.insertCell().textContent = longDate.format(time);
            row.insertCell().textContent = valueFormat.format(price);
            return row;
        }));
        status.textContent = `${longDate.format(first.time)}${span ? ` تا ${longDate.format(latest.time)}` : ' · یک مشاهده در بازه'}${stale ? ' · آخرین دادهٔ موجود' : ''}`;
        for (const section of [drawing, periods, table, find('selection'), find('metrics')]) section.hidden = false;
        selectPoint(points.length - 1);
    }

    async function load() {
        retry.hidden = true;
        status.textContent = 'در حال دریافت تاریخچه…';
        try {
            const response = await fetch(chart.dataset.symbolChart, { signal: AbortSignal.timeout(12000) });
            if (!response.ok) throw new Error('History unavailable');
            const data = await response.json();
            rows = data.points.map(([day, price]) => ({ day, price, time: Date.parse(`${day}T00:00:00Z`) }))
                .filter(({ time, price }) => Number.isFinite(time) && Number.isFinite(price) && price > 0);
            if (rows.length < 2) throw new Error('History unavailable');
            stale = data.stale;
            if (quote.hasAttribute('data-symbol-quote-from-history')) {
                const last = rows.at(-1);
                quote.querySelector('[data-live-price]').textContent = valueFormat.format(last.price);
                const time = quote.querySelector('time');
                time.textContent = longDate.format(last.time);
                time.dateTime = last.day;
                quote.querySelector('[data-live-stale]').hidden = !stale;
            }
            render();
        } catch {
            status.textContent = 'تاریخچهٔ این نماد فعلاً در دسترس نیست.';
            retry.hidden = false;
        }
    }

    periods.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-days]');
        if (!button || !rows.length) return;
        days = Number(button.dataset.days);
        for (const option of periods.querySelectorAll('button')) option.setAttribute('aria-pressed', String(option === button));
        render();
    });
    picker.addEventListener('input', () => selectPoint(Number(picker.value)));
    function pickByPosition(event) {
        if (!points.length) return;
        const bounds = figure.getBoundingClientRect();
        const x = (event.clientX - bounds.left) / bounds.width;
        const next = points.findIndex((point) => point.x >= x);
        const index = next === -1 ? points.length - 1
            : next > 0 && x - points[next - 1].x < points[next].x - x ? next - 1 : next;
        if (index !== Number(picker.value)) selectPoint(index);
    }
    figure.addEventListener('pointermove', (event) => { if (event.pointerType === 'mouse') pickByPosition(event); });
    figure.addEventListener('pointerdown', pickByPosition);
    retry.addEventListener('click', load);
    load();
})();
