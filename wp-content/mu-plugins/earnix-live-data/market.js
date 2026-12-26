(() => {
    const root = document.querySelector('.earnix-live');
    if (!root) return;

    const money = (value, scale = 2) => value.toLocaleString('fa-IR', { maximumFractionDigits: scale });
    const signed = (value) => value.toLocaleString('fa-IR', { maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const date = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const tehran = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const timeIn = (zone) => new Intl.DateTimeFormat('fa-IR', { hour: '2-digit', minute: '2-digit', timeZone: zone });

    function readNumber(value) {
        const text = String(value).trim().replace(/[۰-۹٠-٩]/g, (digit) => String(digit.charCodeAt(0) & 15))
            .replace(/٫/g, '.').replace(/٬/g, ',').replace(/−/g, '-');
        if (!/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/.test(text) && !/^[+-]?\.\d+$/.test(text)) return NaN;
        const result = Number(text.replace(/,/g, ''));
        return Number.isFinite(result) && Math.abs(result) <= 1e12 ? result : NaN;
    }

    const searchKey = (text) => text.toLowerCase().replace(/[\s‌/\-]/g, '').replace(/ي/g, 'ی').replace(/ك/g, 'ک');
    const price = (value) => money(value, value >= 1000 ? 2 : value >= 10 ? 4 : 7);
    const rates = new Map();
    const order = root.querySelector('[data-spread-rows]');
    const orderRows = order ? Array.from(order.children) : [];
    const sorted = root.querySelector('[data-spread-sort]');

    async function fetchJson(url) {
        const response = await fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(14000) });
        if (!response.ok) throw new Error('Feed unavailable');
        return response.json();
    }

    function spreadBps(bid, ask) {
        return 10000 * (ask - bid) / ((ask + bid) / 2);
    }

    const receipt = root.querySelector('[data-receipt]');
    const receiptInputs = receipt ? Array.from(receipt.querySelectorAll('input[data-input]')) : [];
    function updateReceipt() {
        if (!receipt) return;
        const values = Object.fromEntries(receiptInputs.map((item) => [item.dataset.input, readNumber(item.value)]));
        const put = (name, text) => { receipt.querySelector(`[data-out="${name}"]`).textContent = text; };
        const inputValid = Object.values(values).every(Number.isFinite);
        const kind = receipt.dataset.receipt;
        if (kind === 'gold') {
            const quote = rates.get('local:gold-18k');
            const valid = inputValid && values.weight >= 0;
            put('result', valid && quote ? `${money(values.weight * quote.price, 0)} تومان` : '—');
            put('note', !valid ? 'وزن معتبر و نامنفی وارد کنید.' : !quote ? 'در انتظار نرخ هر گرم طلای ۱۸ عیار.' : `${quote.stale ? 'بر پایهٔ آخرین نرخ موجود. ' : ''}اجرت، مالیات و کارمزد در این برآورد جدا هستند.`);
        } else if (kind === 'bps') {
            const valid = inputValid && Math.abs(values.previous) <= 100 && Math.abs(values.next) <= 100;
            put('result', valid ? `${signed((values.next - values.previous) * 100)} bps` : '—');
            put('note', valid ? `${signed(values.next - values.previous)} واحد درصد` : 'برای هر دو نرخ، درصد معتبر وارد کنید.');
        } else {
            const valid = inputValid && values.lots >= 0 && Number.isInteger(values.nights) && values.nights >= 0 && values.fee >= 0;
            const fee = values.lots * values.fee * 2;
            const swap = values.lots * values.swap * values.nights;
            const net = fee - swap;
            put('fee', valid ? money(fee) : '—');
            put('swap', valid ? signed(swap) : '—');
            put('result', valid ? signed(net) : '—');
            put('note', !valid ? 'حجم و کمیسیون نامنفی و تعداد شب به‌صورت عدد صحیح وارد شود.' : net < 0 ? 'اعتبار سوآپ از کمیسیون بیشتر است. اسپرد جداگانه محاسبه می‌شود.' : 'اسپرد و لغزش قیمت جداگانه محاسبه می‌شوند.');
        }
    }
    if (receipt) {
        for (const input of receiptInputs) input.disabled = false;
        receipt.addEventListener('input', updateReceipt);
        updateReceipt();
    }

    function sortSpreads() {
        if (!sorted) return;
        const mode = sorted.querySelector('select').value;
        const rows = orderRows.slice();
        if (mode !== 'original') rows.sort((a, b) => {
            const left = Number(a.dataset.spread ?? NaN);
            const right = Number(b.dataset.spread ?? NaN);
            if (!Number.isFinite(left)) return Number.isFinite(right) ? 1 : 0;
            if (!Number.isFinite(right)) return -1;
            return mode === 'narrow' ? left - right : right - left;
        });
        order.append(...rows);
    }
    if (sorted) {
        sorted.hidden = false;
        sorted.addEventListener('change', sortSpreads);
    }

    function marketHistoryUrl(base, market) {
        const url = new URL(base, window.location.href);
        url.searchParams.set('market', market);
        return url;
    }

    async function loadFeed(name) {
        if (name === 'reference') {
            const data = await fetchJson(root.dataset.reference);
            const latest = data.ecb?.rates;
            if (!latest?.USD || !data.ecb.date) return {};
            const quotes = { eurusd: latest.USD, gbpusd: latest.USD / latest.GBP, usdjpy: latest.JPY / latest.USD };
            return Object.fromEntries(Object.entries(quotes).map(([key, value]) => [key, { price: value, date: data.ecb.date }]));
        }
        if (name === 'history') {
            const data = await fetchJson(marketHistoryUrl(root.dataset.history, 'stocks'));
            const point = data.periods?.month?.at(-1);
            return point ? { sp500: { price: point[1], date: point[0], stale: data.stale } } : {};
        }
        return (await fetchJson(root.dataset[name])).rows;
    }

    function drawQuote(row, quote) {
        const value = (name, text) => {
            const node = row.querySelector(`[data-live-${name}]`);
            if (node) node.textContent = text;
            return node;
        };
        value('price', price(quote.price));
        const change = value('change', Number.isFinite(quote.change) ? `${signed(quote.change)}٪` : '—');
        if (change && Number.isFinite(quote.change)) change.dataset.direction = String(Math.sign(quote.change));
        if (Number.isFinite(quote.bid) && Number.isFinite(quote.ask)) {
            value('bid', price(quote.bid));
            value('ask', price(quote.ask));
            const gap = spreadBps(quote.bid, quote.ask);
            value('gap', money(quote.ask - quote.bid, 8));
            value('bps', money(gap, 3));
            row.dataset.spread = String(gap);
            const meter = row.querySelector('[data-spread-meter]');
            if (meter) { meter.value = Math.min(meter.max, gap); meter.hidden = false; }
        }
        const time = value('time', quote.date ? date.format(new Date(`${quote.date}T00:00:00Z`)) : tehran.format(quote.timestamp * 1000));
        if (time) time.dateTime = quote.date || new Date(quote.timestamp * 1000).toISOString();
        const stale = row.querySelector('[data-live-stale]');
        if (stale) stale.hidden = !quote.stale;
        if (row.hasAttribute('data-symbol-quote')) {
            row.dataset.symbolPrice = String(quote.price);
            row.dataset.symbolStats = JSON.stringify({ change: quote.change, low_24h: quote.low_24h, high_24h: quote.high_24h, stale: quote.stale });
            row.dispatchEvent(new CustomEvent('earnix:symbol-quote', { detail: quote }));
        }
    }

    const rows = Array.from(root.querySelectorAll('[data-live-row]')).filter((row) => row.dataset.feed !== 'official');
    const feeds = [...new Set(rows.map((row) => row.dataset.feed))];
    const status = root.querySelector('[data-live-status]');
    const refresh = root.querySelector('[data-live-refresh]');
    let fetching = false;
    async function updateQuotes() {
        if (fetching) return;
        fetching = true;
        if (refresh) refresh.disabled = true;
        root.toggleAttribute('data-quotes-pending', !rates.size);
        if (status) status.textContent = 'در حال دریافت دادهٔ بازار';
        const results = await Promise.all(feeds.map(async (feed) => [feed, await loadFeed(feed).catch(() => null)]));
        root.removeAttribute('data-quotes-pending');
        const incoming = Object.fromEntries(results);
        let available = 0;
        let fresh = 0;
        let latest = 0;
        for (const row of rows) {
            const feed = row.dataset.feed;
            const id = row.dataset.liveRow;
            const key = `${feed}:${id}`;
            let quote = incoming[feed]?.[id];
            if (!Number.isFinite(quote?.price) || quote.price <= 0) {
                const previous = rates.get(key);
                quote = previous ? { ...previous, stale: true } : null;
            }
            if (!quote) continue;
            rates.set(key, quote);
            available += 1;
            if (!quote.stale) fresh += 1;
            latest = Math.max(latest, quote.timestamp || 0);
            drawQuote(row, quote);
        }
        if (status) status.textContent = fresh === rows.length ? 'زمان نرخ را کنار هر عدد ببینید' : available ? 'بخشی از نرخ‌ها با آخرین دادهٔ موجود نمایش داده می‌شوند' : 'نرخ‌ها فعلاً در دسترس نیستند';
        const quoteTime = root.querySelector('[data-spread-time]');
        if (quoteTime && latest) { quoteTime.textContent = tehran.format(latest * 1000); quoteTime.dateTime = new Date(latest * 1000).toISOString(); }
        fetching = false;
        if (refresh) refresh.disabled = false;
        sortSpreads();
        updateReceipt();
    }
    if (rows.length) {
        if (refresh) { refresh.hidden = false; refresh.addEventListener('click', updateQuotes); }
        updateQuotes();
        if (refresh) window.setInterval(() => { if (!document.hidden) updateQuotes(); }, 60000);
    }

    const watchSearch = root.querySelector('[data-live-search]');
    if (watchSearch) {
        watchSearch.hidden = false;
        const input = watchSearch.querySelector('input');
        input.addEventListener('input', () => {
            const term = searchKey(input.value);
            const items = Array.from(root.querySelectorAll('[data-search-row]'));
            for (const row of items) row.hidden = !searchKey(row.querySelector('th').textContent).includes(term);
            root.querySelector('[data-live-empty]').hidden = items.some((row) => !row.hidden);
        });
    }

    const symbols = root.querySelector('[data-symbol-index]');
    if (symbols) {
        const filters = symbols.querySelector('[data-symbol-filters]');
        const input = filters.querySelector('input');
        const select = filters.querySelector('select');
        const items = Array.from(symbols.querySelectorAll('[data-symbol-item]'));
        const count = filters.querySelector('[data-symbol-count]');
        function filterSymbols() {
            const key = searchKey(input.value);
            for (const item of items) {
                item.hidden = !(select.value === 'all' || item.dataset.symbolItem === select.value) || !searchKey(item.textContent).includes(key);
            }
            const visible = items.filter((item) => !item.hidden).length;
            count.textContent = visible ? `${money(visible, 0)} نماد` : 'نمادی پیدا نشد.';
        }
        filters.hidden = false;
        input.addEventListener('input', filterSymbols);
        select.addEventListener('change', filterSymbols);
        filterSymbols();
    }

    function drawChart(canvas, points) {
        const ctx = canvas.getContext('2d');
        if (!ctx) return;
        const { width, height } = canvas;
        ctx.clearRect(0, 0, width, height);
        if (!points.length) return;
        const values = points.map((point) => point[1]);
        const low = Math.min(...values);
        const high = Math.max(...values);
        const top = 20;
        const bottom = height - 18;
        const left = 20;
        const right = width - 20;
        const x = (index) => values.length === 1 ? width / 2 : left + index * (right - left) / (values.length - 1);
        const y = (value) => high === low ? height / 2 : bottom - (value - low) * (bottom - top) / (high - low);
        ctx.lineWidth = 1;
        ctx.strokeStyle = '#90c6db3a';
        for (let step = 0; step < 5; step += 1) {
            const lineY = top + step * (bottom - top) / 4;
            ctx.beginPath(); ctx.moveTo(left, lineY); ctx.lineTo(right, lineY); ctx.stroke();
        }
        ctx.beginPath();
        ctx.moveTo(x(0), y(values[0]));
        values.slice(1).forEach((value, index) => ctx.lineTo(x(index + 1), y(value)));
        ctx.lineWidth = 3;
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#74e8d0';
        ctx.stroke();
        ctx.lineTo(x(values.length - 1), bottom);
        ctx.lineTo(x(0), bottom);
        ctx.closePath();
        const fill = ctx.createLinearGradient(0, top, 0, bottom);
        fill.addColorStop(0, '#74e8d061');
        fill.addColorStop(1, '#74e8d000');
        ctx.fillStyle = fill;
        ctx.fill();
        ctx.beginPath();
        ctx.arc(x(values.length - 1), y(values.at(-1)), 6, 0, 2 * Math.PI);
        ctx.fillStyle = '#b9ffed';
        ctx.fill();
    }

    const chart = root.querySelector('[data-live-chart]');
    if (chart) {
        const market = chart.querySelector('[data-chart-market]');
        const range = chart.querySelector('[data-chart-range]');
        const chartStatus = chart.querySelector('[data-chart-status]');
        const metrics = chart.querySelector('[data-chart-metrics]');
        const canvas = chart.querySelector('canvas');
        const history = new Map();
        let revision = 0;
        async function updateChart() {
            const version = ++revision;
            const option = market.selectedOptions[0];
            metrics.hidden = true;
            drawChart(canvas, []);
            canvas.setAttribute('data-chart-pending', '');
            chartStatus.textContent = 'در حال دریافت تاریخچه';
            if (!history.has(option.value)) {
                history.set(option.value, fetchJson(marketHistoryUrl(chart.dataset.liveChart, option.value)).catch(() => { history.delete(option.value); return null; }));
            }
            const data = await history.get(option.value);
            if (version !== revision) return;
            canvas.removeAttribute('data-chart-pending');
            const points = data?.periods?.[range.value] || [];
            if (!points.length) { chartStatus.textContent = 'تاریخچهٔ این بازه در دسترس نیست.'; return; }
            const first = points[0][1];
            const [observed, last] = points.at(-1);
            const digits = Number(option.dataset.decimals);
            drawChart(canvas, points);
            chartStatus.textContent = `${option.dataset.title} · ${date.format(new Date(`${observed}T00:00:00Z`))}${data.stale ? ' · آخرین دادهٔ موجود' : ''}`;
            chart.querySelector('[data-chart-start]').textContent = money(first, digits);
            chart.querySelector('[data-chart-last]').textContent = money(last, digits);
            chart.querySelector('[data-chart-change]').textContent = points.length > 1 ? `${signed((last / first - 1) * 100)}٪` : '—';
            chart.querySelector('[data-chart-unit]').textContent = option.dataset.unit;
            metrics.hidden = false;
        }
        chart.querySelector('[data-chart-controls]').hidden = false;
        market.addEventListener('change', updateChart);
        range.addEventListener('change', updateChart);
        updateChart();
    }

    function icsLine(line) {
        const encoder = new TextEncoder();
        let lineBytes = 0;
        let result = '';
        for (const char of line) {
            const bytes = encoder.encode(char).length;
            if (lineBytes + bytes > 75) { result += '\r\n '; lineBytes = 1; }
            result += char;
            lineBytes += bytes;
        }
        return result;
    }

    function eventFile(id, timestamp, title, link) {
        const text = title.replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n');
        const compact = (value) => value.replace(/[-:]/g, '').replace(/\.\d{3}Z$/, 'Z');
        const start = timestamp.includes('T') ? `DTSTART:${compact(timestamp)}` : `DTSTART;VALUE=DATE:${compact(timestamp)}`;
        const lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Earnomax//Market Calendar//FA', 'BEGIN:VEVENT', `UID:${id}@earnix`, `DTSTAMP:${compact(new Date().toISOString())}`, start, `SUMMARY:${text}`, `URL:${link}`, 'END:VEVENT', 'END:VCALENDAR'];
        return `${lines.map(icsLine).join('\r\n')}\r\n`;
    }

    const calendar = root.querySelector('[data-calendar]');
    if (calendar) {
        const topic = calendar.querySelector('[data-calendar-topic]');
        const zone = calendar.querySelector('[data-calendar-zone]');
        const events = Array.from(calendar.querySelectorAll('[data-calendar-event]'));
        const clock = calendar.querySelector('[data-clock]');
        function updateCalendar() {
            const localDate = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { dateStyle: 'long', timeZone: zone.value });
            const localTime = timeIn(zone.value);
            let visible = 0;
            for (const event of events) {
                event.hidden = topic.value !== 'all' && topic.value !== event.dataset.calendarEvent;
                if (!event.hidden) visible += 1;
                const label = event.querySelector('[data-event-time]');
                if (label) {
                    const when = new Date(event.querySelector('time').dateTime);
                    event.querySelector('[data-event-date]').textContent = localDate.format(when);
                    label.textContent = localTime.format(when);
                }
            }
            calendar.querySelector('[data-calendar-count]').textContent = visible ? `${money(visible, 0)} رویداد منتخب` : 'رویدادی برای این فیلتر پیدا نشد.';
        }
        for (const event of events) {
            const button = event.querySelector('[data-event-download]');
            button.hidden = false;
            button.addEventListener('click', () => {
                const id = event.dataset.calendarId;
                const file = eventFile(id, event.querySelector('time').dateTime, event.querySelector('[data-event-title]').textContent, event.querySelector('[data-event-source]').href);
                const href = URL.createObjectURL(new Blob([file], { type: 'text/calendar;charset=utf-8' }));
                const anchor = document.createElement('a');
                anchor.href = href;
                anchor.download = `${id}.ics`;
                anchor.click();
                window.setTimeout(() => URL.revokeObjectURL(href), 30000);
            });
        }
        calendar.querySelector('[data-calendar-filters]').hidden = false;
        calendar.querySelector('[data-clock-label]').hidden = false;
        topic.addEventListener('change', updateCalendar);
        zone.addEventListener('change', updateCalendar);
        clock.addEventListener('change', () => {
            const time = window.earnixSolarUtc(clock.value);
            calendar.querySelector('[data-clock-result]').textContent = Number.isFinite(time.getTime())
                ? `${date.format(time)} · تهران ${timeIn('Asia/Tehran').format(time)} · نیویورک ${timeIn('America/New_York').format(time)}` : 'تاریخ شمسی و ساعت UTC معتبر وارد کنید.';
        });
        updateCalendar();
    }
})();
