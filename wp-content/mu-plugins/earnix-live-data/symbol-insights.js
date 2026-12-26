(() => {
    const root = document.querySelector('[data-symbol-insights]');
    if (!root) return;
    const detail = root.closest('[data-symbol-detail]');
    const quote = detail.querySelector('[data-symbol-quote]');
    const find = (name) => detail.querySelector(`[data-insight-${name}]`);
    const many = (selector) => [...root.querySelectorAll(selector)];
    const asset = root.dataset.label;
    const unit = root.dataset.unit;
    const day = 86400000;
    const percent = new Intl.NumberFormat('fa-IR', { style: 'percent', maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const money = new Intl.NumberFormat('fa-IR', { maximumSignificantDigits: 9 });
    const compact = new Intl.NumberFormat('fa-IR', { notation: 'compact', maximumSignificantDigits: 4 });
    const date = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const smallDate = new Intl.DateTimeFormat('fa-IR', { month: 'short', day: 'numeric', timeZone: 'UTC' });
    const time = (value) => Date.parse(`${value}T00:00:00Z`);
    const W = 640;
    const H = 208;
    let response;
    let pending = false;
    let period = 30;
    let comparisonReturn;

    function setReturn(key, value) {
        const node = root.querySelector(`[data-symbol-return="${key}"]`);
        if (!node) return;
        node.textContent = Number.isFinite(value) ? percent.format(value) : '—';
        node.dataset.direction = Number.isFinite(value) ? Math.sign(value) : 0;
    }

    function setQuote(current = {}) {
        const price = Number(quote.dataset.symbolPrice);
        const quoteText = find('quote');
        const updated = quote.querySelector('time');
        if (quoteText && price > 0) {
            quoteText.textContent = `${money.format(price)} ${unit}${updated?.dateTime ? ` · ثبت ${updated.textContent}` : ''}`;
        }
        const change = !current.stale && Number.isFinite(current.change) ? current.change / 100 : null;
        setReturn('day', change);
        if (find('day') && change !== null) find('day').textContent = `تغییر ثبت‌شده در ۲۴ ساعت گذشته ${percent.format(change)} بوده است.`;
        if (find('day-range') && !current.stale && Number.isFinite(current.low_24h) && Number.isFinite(current.high_24h)) {
            find('day-range').textContent = `کمترین ${money.format(current.low_24h)} و بیشترین ${money.format(current.high_24h)} ${unit} بوده است.`;
        }
    }
    quote.addEventListener('earnix:symbol-quote', (event) => setQuote(event.detail));
    setQuote(JSON.parse(quote.dataset.symbolStats || '{}'));

    function node(tag, name, value) {
        const element = document.createElement(tag);
        if (name) element.className = name;
        if (value) element.textContent = value;
        return element;
    }

    function svg(tag, attributes = {}) {
        const element = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [key, value] of Object.entries(attributes)) element.setAttribute(key, value);
        return element;
    }

    function plot(container, dates, lines, format, candles = []) {
        const times = dates.map(time);
        const first = times[0];
        const last = times.at(-1);
        const valid = lines.flatMap(({ values }) => values.filter(Number.isFinite));
        for (const candle of candles) valid.push(candle[2], candle[3]);
        if (times.length < 2 || !valid.length) return;
        const low = Math.min(...valid);
        const high = Math.max(...valid);
        const span = (high - low || Math.abs(high) || 1) * .075;
        const min = low - span;
        const max = high + span;
        const x = (t) => (t - first) / (last - first) * W;
        const y = (v) => (max - v) / (max - min) * H;
        const grid = node('div', 'symbol-insights__grid');
        const axis = node('div', 'symbol-insights__axis');
        const figure = node('div', 'symbol-insights__figure');
        const labels = node('div', 'symbol-insights__dates');
        const graphic = svg('svg', { viewBox: `0 0 ${W} ${H}`, preserveAspectRatio: 'none', 'aria-hidden': 'true' });
        for (let i = 0; i <= 4; i++) {
            axis.append(node('span', '', format.format(max - i * (max - min) / 4)));
        }
        for (const d of [first, first + (last - first) / 2, last]) labels.append(node('span', '', smallDate.format(d)));
        const candleMap = new Map(candles.map((candle) => [candle[0], candle]));
        const width = Math.min(7, W / times.length * .65);
        const candlesByDirection = { up: '', down: '' };
        for (const [date, open, high, low, close] of candles) {
            const center = x(time(date));
            const top = y(Math.max(open, close));
            const body = Math.max(1, y(Math.min(open, close)) - top);
            const key = close >= open ? 'up' : 'down';
            candlesByDirection[key] += `M${center},${y(high)}V${y(low)} M${center - width / 2},${top}h${width}v${body}h${-width}Z `;
        }
        for (const [key, path] of Object.entries(candlesByDirection)) {
            if (path) graphic.append(svg('path', { d: path, class: `symbol-insights__candle--${key}`, 'vector-effect': 'non-scaling-stroke' }));
        }
        for (const { color, values } of lines) {
            let path = '';
            let connected = false;
            values.forEach((value, i) => {
                if (!Number.isFinite(value)) { connected = false; return; }
                path += `${connected ? 'L' : 'M'}${x(times[i]).toFixed(2)},${y(value).toFixed(2)} `;
                connected = true;
            });
            graphic.append(svg('path', { d: path, class: `symbol-insights__line ${color}`, 'vector-effect': 'non-scaling-stroke' }));
        }
        const cursor = svg('line', { class: 'symbol-insights__cursor', y1: 0, y2: H, 'vector-effect': 'non-scaling-stroke' });
        graphic.append(cursor);
        figure.append(graphic);
        grid.append(axis, figure, labels);
        const picker = node('input', 'symbol-insights__picker');
        picker.type = 'range';
        picker.min = '0';
        picker.max = String(times.length - 1);
        picker.dir = 'ltr';
        picker.setAttribute('aria-label', 'مرور تاریخ‌های نمودار');
        const reading = node('output', 'symbol-insights__reading');
        const controls = node('div', 'symbol-insights__reading-row');
        controls.append(reading, picker);

        function pick(index) {
            picker.value = index;
            const selected = x(times[index]);
            cursor.setAttribute('x1', selected);
            cursor.setAttribute('x2', selected);
            const parts = lines.filter(({ values }) => Number.isFinite(values[index]))
                .map(({ label, values }) => `${label} ${format.format(values[index])}`);
            const candle = candleMap.get(dates[index]);
            if (candle) parts.unshift(...['باز', 'سقف', 'کف', 'بسته'].map((label, i) => `${label} ${format.format(candle[i + 1])}`));
            const text = [date.format(times[index]), ...parts].join(' · ');
            reading.value = text;
            picker.setAttribute('aria-valuetext', text);
        }
        picker.addEventListener('input', () => pick(Number(picker.value)));
        function point(event) {
            const bounds = figure.getBoundingClientRect();
            const target = first + (event.clientX - bounds.left) / bounds.width * (last - first);
            const next = times.findIndex((value) => value >= target);
            const index = next === -1 ? times.length - 1 : next > 0 && target - times[next - 1] < times[next] - target ? next - 1 : next;
            if (index !== Number(picker.value)) pick(index);
        }
        figure.addEventListener('pointermove', (event) => { if (event.pointerType === 'mouse') point(event); });
        figure.addEventListener('pointerdown', point);
        container.replaceChildren(grid, controls);
        pick(times.length - 1);
    }

    function legend(element, lines) {
        element.replaceChildren(...lines.map(({ label, color, values }) => {
            const item = node('li', color);
            item.append(node('span', '', label), node('strong', '', percent.format(values.at(-1))));
            return item;
        }));
        element.hidden = false;
    }

    const calculator = find('calculator');
    function calculateReturn() {
        if (!calculator) return;
        const amount = calculator.querySelector('input');
        const value = amount.valueAsNumber * (1 + comparisonReturn);
        calculator.querySelector('output').value = amount.validity.valid && value > 0 && Number.isFinite(value)
            ? `${money.format(value)} تومان` : '—';
    }
    calculator?.addEventListener('input', calculateReturn);

    function renderComparison() {
        const rows = response.comparison?.rows;
        if (!find('compare')) return;
        if (!rows || rows.length < 2) {
            find('compare-note').textContent = 'نرخ‌های هم‌تاریخ کافی برای مقایسه در دسترس نیستند.';
            if (find('equivalent-note')) find('equivalent-note').textContent = 'دادهٔ کافی برای محاسبهٔ برابری در دسترس نیست.';
            return;
        }
        const final = rows.at(-1);
        const target = time(final[0]) - period * day;
        const first = rows.findLastIndex(([date]) => time(date) <= target);
        const selection = rows.slice(Math.max(0, first));
        const opening = selection[0];
        const dates = selection.map((row) => row[0]);
        if (dates.length < 2) return;
        const series = ([column, label, color]) => ({
            label, color, values: selection.map((row) => Number.isFinite(row[column]) ? row[column] / opening[column] - 1 : null),
        });
        const lineIsAvailable = ([column]) => opening[column] > 0 && final[column] > 0;
        const benchmarks = [[1, asset, 'symbol-series--asset'], [2, 'دلار آزاد', 'symbol-series--dollar'], [3, 'بیت‌کوین به تومان', 'symbol-series--bitcoin']];
        const comparisons = benchmarks.filter(lineIsAvailable).map(series);
        const range = `از ${date.format(time(opening[0]))} تا ${date.format(time(final[0]))}`;
        const incomplete = first < 0 || target - time(opening[0]) > 5 * day;
        find('compare-note').textContent = `${range}${incomplete ? ' · پوشش کامل بازه موجود نیست' : ''}${response.comparison.stale ? ' · آخرین دادهٔ موجود' : ''}`;
        find('periods').hidden = false;
        legend(find('compare-legend'), comparisons);
        plot(find('compare-plot'), dates, comparisons, percent);
        comparisonReturn = comparisons[0].values.at(-1);
        calculator.hidden = false;
        calculateReturn();
        if (find('equivalent')) {
            const conversions = [[1, `${asset} به تومان`, 'symbol-series--asset'], [4, `${asset} به دلار`, 'symbol-series--equivalent'], [2, 'نرخ دلار آزاد', 'symbol-series--dollar']]
                .filter(lineIsAvailable).map(series);
            legend(find('equivalent-legend'), conversions);
            plot(find('equivalent-plot'), dates, conversions, percent);
            const note = find('equivalent-value');
            note.textContent = `آخرین مشاهدهٔ مشترک ${money.format(final[1])} تومان · ${money.format(final[4])} دلار`;
            note.hidden = false;
        }
    }

    function movingAverage(prices, size) {
        let sum = 0;
        return prices.map((price, i) => {
            sum += price;
            if (i >= size) sum -= prices[i - size];
            return i + 1 >= size ? sum / size : null;
        });
    }

    function renderTechnical() {
        const rows = response.technical;
        if (rows.length < 2) return;
        const visible = rows.slice(-120);
        const dates = visible.map(([date]) => date);
        const candles = response.candles.filter(([date]) => date >= dates[0] && date <= dates.at(-1));
        const lines = candles.length ? [] : [{ label: asset, color: 'symbol-series--asset', values: visible.map(([, price]) => price) }];
        for (const input of many('[data-insight-ma]:checked')) {
            const count = Number(input.dataset.insightMa);
            const prices = movingAverage(rows.map(([, price]) => price), count).slice(-visible.length);
            lines.push({ label: `میانگین ${money.format(count)} مشاهده`, color: count === 7 ? 'symbol-series--dollar' : 'symbol-series--bitcoin', values: prices });
        }
        find('indicators').hidden = false;
        if (candles.length) find('technical-note').textContent = `کندل روزانه · ${unit}`;
        plot(find('technical-plot'), dates, lines, compact, candles);
        const last = visible.at(-1);
        const summary = find('technical-value');
        summary.textContent = `آخرین مشاهدهٔ روزانه ${money.format(last[1])} ${unit} · ${date.format(time(last[0]))}`;
        summary.hidden = false;
    }

    async function load() {
        if (pending || response) return;
        pending = true;
        find('retry').hidden = true;
        find('status').textContent = 'در حال دریافت داده‌های تحلیلی…';
        try {
            const result = await fetch(root.dataset.symbolInsights, { signal: AbortSignal.timeout(30000) });
            if (!result.ok) throw new Error('Insights unavailable');
            response = await result.json();
            for (const [key, value] of Object.entries(response.returns)) setReturn(key, value);
            const month = response.returns.month;
            if (Number.isFinite(month)) find('month-answer').textContent = `تا ${date.format(time(response.as_of))}، تغییر نسبت به نرخ مبنای ۳۰ روز قبل ${percent.format(month)} بوده است.`;
            find('status').textContent = `آخرین مشاهدهٔ روزانه ${date.format(time(response.as_of))}${response.stale ? ' · آخرین دادهٔ موجود' : ''}. خط تیره یعنی دادهٔ قابل‌محاسبه در دسترس نیست.`;
            renderComparison();
            renderTechnical();
        } catch {
            response = null;
            find('status').textContent = 'تاریخچهٔ تحلیلی فعلاً در دسترس نیست.';
            find('retry').hidden = false;
        } finally {
            pending = false;
        }
    }
    find('retry').addEventListener('click', load);
    find('month-question').addEventListener('toggle', (event) => { if (event.target.open) load(); });
    find('periods')?.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-period]');
        if (!button || !response) return;
        period = Number(button.dataset.period);
        for (const option of many('[data-period]')) option.setAttribute('aria-pressed', String(option === button));
        renderComparison();
    });
    find('indicators').addEventListener('change', () => { if (response) renderTechnical(); });
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();
            load();
        }, { rootMargin: '250px' });
        observer.observe(root.querySelector('#symbol-returns-title'));
    } else load();
})();
