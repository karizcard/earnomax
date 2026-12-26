(() => {
    const root = document.querySelector('[data-forex-map]');
    if (!root) return;
    const find = (key) => root.querySelector(`[data-forex-${key}]`);
    const heading = document.querySelector('.forex-map-heading');
    const tileGrid = find('tiles');
    const table = find('rows');
    const directoryScroll = table.closest('.live-table-wrap');
    const group = find('group');
    const limit = find('limit');
    const chart = root.querySelector('.forex-map-chart svg');
    const slider = root.querySelector('#forex-chart-cursor');
    const detail = find('detail');
    const reload = find('reload');
    const status = find('status');
    const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 5 });
    const count = new Intl.NumberFormat('fa-IR');
    const percent = new Intl.NumberFormat('fa-IR', { style: 'percent', maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const date = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const short = new Intl.DateTimeFormat('fa-IR', { day: 'numeric', month: 'short', timeZone: 'UTC' });
    const stamp = (value) => Date.parse(`${value}T00:00:00Z`);
    const move = (value) => percent.format(Math.abs(value) < .005 ? 0 : value / 100);
    const tone = (value) => Math.abs(value) < .005 ? 'flat' : value > 0 ? 'gain' : 'loss';
    const searchKey = (value) => value.toLowerCase().replace(/[\s\u200c/-]/g, '').replace(/ي/g, 'ی').replace(/ك/g, 'ک');
    let snapshot;
    let selected = 'EUR/USD';
    let period = 30;
    let chartPoints = [];
    let loading = false;
    let analysisVisible = false;
    let analysisDay = '';
    let analysisAttempts = 0;
    let analysisTimer;
    const analysis = find('analysis');
    const tehranDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit' });
    let page = 1;
    const pageSize = 30;
    const majors = new Set(['EUR', 'GBP', 'AUD', 'NZD', 'USD', 'CAD', 'CHF', 'JPY']);

    function element(tag, value) {
        const node = document.createElement(tag);
        if (value !== undefined) node.textContent = value;
        return node;
    }
    const rowsForGroup = () => snapshot.rows.filter((row) => group.value === 'all' || row.group === group.value);
    const pairName = (row) => `${snapshot.names[row.base]} / ${snapshot.names[row.quote]}`;
    const isMajorCross = ({ base, quote }) => majors.has(base) && majors.has(quote);

    function renderTiles() {
        const available = rowsForGroup().sort((a, b) => Number(isMajorCross(b)) - Number(isMajorCross(a)) || Math.abs(b.change) - Math.abs(a.change));
        const rows = limit.value === 'all' ? available : available.slice(0, Number(limit.value));
        const pair = available.find((row) => row.symbol === selected);
        if (pair && rows.length < available.length && !rows.includes(pair)) rows[rows.length - 1] = pair;
        const peak = Math.max(.005, ...snapshot.rows.map((row) => Math.abs(row.change)));
        tileGrid.replaceChildren(...rows.map((row) => {
            const button = element('button');
            button.type = 'button';
            button.className = 'forex-map-tile';
            button.dataset.pair = row.symbol;
            button.dataset.tone = tone(row.change);
            button.setAttribute('aria-pressed', String(row.symbol === selected));
            button.style.setProperty('--fx-level', `${54 + 46 * Math.abs(row.change) / peak}%`);
            button.title = pairName(row);
            const change = element('bdi', move(row.change));
            change.dataset.forexMove = '';
            button.append(element('strong', row.symbol), change);
            return button;
        }));
        find('visible').textContent = `نمایش ${count.format(rows.length)} از ${count.format(available.length)} جفت‌ارز در نقشه`;
    }

    function fitDirectory() {
        const nextRow = table.rows[10];
        if (!nextRow) {
            directoryScroll.style.maxBlockSize = '';
            return;
        }
        const rowStart = nextRow.getBoundingClientRect().top - directoryScroll.getBoundingClientRect().top + directoryScroll.scrollTop;
        const horizontalScrollbar = directoryScroll.offsetHeight - directoryScroll.clientHeight;
        directoryScroll.style.maxBlockSize = `${Math.ceil(rowStart + horizontalScrollbar)}px`;
    }

    const directoryResize = new ResizeObserver(fitDirectory);
    directoryResize.observe(table.closest('table'));
    directoryResize.observe(directoryScroll);

    function renderDirectory() {
        const term = searchKey(find('search').value);
        const rows = rowsForGroup().filter((row) => searchKey(`${row.symbol} ${pairName(row)}`).includes(term));
        const sort = find('sort').value;
        const sorters = {
            absolute: (a, b) => Math.abs(b.change) - Math.abs(a.change), gain: (a, b) => b.change - a.change,
            loss: (a, b) => a.change - b.change, symbol: (a, b) => a.symbol.localeCompare(b.symbol),
        };
        rows.sort(sorters[sort]);
        const pages = Math.ceil(rows.length / pageSize);
        page = Math.max(1, Math.min(page, pages));
        const visible = rows.slice((page - 1) * pageSize, page * pageSize);
        table.replaceChildren(...visible.map((row) => {
            const tr = element('tr');
            const label = element('th');
            label.scope = 'row';
            const button = element('button', row.symbol);
            button.type = 'button';
            button.dataset.pair = row.symbol;
            label.append(button);
            const cell = element('td');
            const change = element('bdi', move(row.change));
            change.dataset.tone = tone(row.change);
            cell.append(change);
            const value = (price) => { const td = element('td'); td.append(element('bdi', number.format(price))); return td; };
            tr.append(label, element('td', pairName(row)), value(row.price), value(row.previous), cell);
            return tr;
        }));
        find('results').textContent = rows.length ? `${count.format(rows.length)} جفت‌ارز` : 'جفت‌ارزی پیدا نشد.';
        find('pages').hidden = pages <= 1;
        find('page-prev').disabled = page <= 1;
        find('page-next').disabled = page >= pages;
        find('page-number').textContent = `صفحهٔ ${count.format(page)} از ${count.format(pages)}`;
        directoryScroll.scrollTop = 0;
        fitDirectory();
    }

    function chartPick(index) {
        const point = chartPoints[index];
        if (!point) return;
        slider.value = index;
        find('cursor').setAttribute('x1', point.x);
        find('cursor').setAttribute('x2', point.x);
        const text = `${date.format(point.time)} · ${number.format(point.value)}`;
        slider.setAttribute('aria-valuetext', text);
        find('reading').value = text;
    }

    function renderChart(pair) {
        const series = snapshot.rates.flatMap((rates, i) => rates[pair.base] && rates[pair.quote]
            ? [{ value: rates[pair.quote] / rates[pair.base], time: stamp(snapshot.dates[i]) }] : []).slice(-period);
        const values = series.map(({ value }) => value);
        const dates = series.map(({ time }) => time);
        const first = dates[0];
        const span = dates.at(-1) - first;
        const floor = Math.min(...values);
        const ceiling = Math.max(...values);
        const pad = (ceiling - floor || ceiling * .003) * .14;
        const low = floor - pad;
        const high = ceiling + pad;
        chartPoints = values.map((value, i) => ({ value, time: dates[i], x: 640 * (dates[i] - first) / span }));
        const path = chartPoints.map(({ x, value }, i) => `${i ? 'L' : 'M'}${x.toFixed(2)},${(175 * (high - value) / (high - low)).toFixed(2)}`).join(' ');
        find('line').setAttribute('d', path);
        find('area').setAttribute('d', `${path} L640,175 H0 Z`);
        find('scale').replaceChildren(...Array.from({ length: 5 }, (_, i) => element('bdi', number.format(high - i * (high - low) / 4))));
        find('chart-dates').replaceChildren(...[first, first + span / 2, dates.at(-1)].map((value) => element('bdi', short.format(value))));
        slider.max = values.length - 1;
        chartPick(values.length - 1);
    }

    function select(symbol) {
        const pair = snapshot.rows.find((row) => row.symbol === symbol);
        if (!pair) return;
        selected = symbol;
        for (const tile of tileGrid.children) tile.setAttribute('aria-pressed', String(tile.dataset.pair === symbol));
        find('symbol').textContent = pair.symbol;
        find('pair-name').textContent = pairName(pair);
        find('price').textContent = `${number.format(pair.price)} ${pair.quote}`;
        find('previous').textContent = `${number.format(pair.previous)} ${pair.quote}`;
        find('change').textContent = move(pair.change);
        find('change').dataset.tone = tone(pair.change);
        const link = find('symbol-link');
        link.hidden = !pair.detail_url;
        if (pair.detail_url) link.href = pair.detail_url;
        renderChart(pair);
    }

    function renderSummary() {
        const rows = snapshot.rows.slice().sort((a, b) => b.change - a.change);
        const gain = rows.filter((row) => tone(row.change) === 'gain').length;
        const loss = rows.filter((row) => tone(row.change) === 'loss').length;
        const flat = rows.length - gain - loss;
        for (const [key, value] of Object.entries({ total: rows.length, gain, loss })) {
            heading.querySelector(`[data-forex-count="${key}"]`).textContent = count.format(value);
        }
        find('summary-text').textContent = `در مقایسه با انتشار قبلی، ${count.format(gain)} جفت افزایش، ${count.format(loss)} جفت کاهش و ${count.format(flat)} جفت تغییر ناچیز داشتند.`;
        const stat = (title, row) => {
            const box = element('div');
            const value = element('bdi', row ? `${row.symbol || row.code} · ${move(row.change)}` : '—');
            if (row) value.dataset.tone = tone(row.change);
            const definition = element('dd');
            definition.append(value);
            box.append(element('dt', title), definition);
            return box;
        };
        find('movers').replaceChildren(stat('بیشترین افزایش', gain ? rows[0] : null), stat('بیشترین کاهش', loss ? rows.at(-1) : null), stat('بالاترین قدرت نسبی', snapshot.strength[0]));
        const peak = Math.max(.005, ...snapshot.strength.map((item) => Math.abs(item.change)));
        find('strength').replaceChildren(...snapshot.strength.map((item) => {
            const li = element('li');
            li.dataset.tone = tone(item.change);
            const meter = element('meter');
            meter.min = 0;
            meter.max = peak;
            meter.value = Math.abs(item.change);
            meter.setAttribute('aria-hidden', 'true');
            const value = element('bdi', move(item.change));
            value.dataset.tone = tone(item.change);
            li.append(element('strong', `${item.code} · ${item.name}`), meter, value);
            return li;
        }));
    }

    function render() {
        const rows = rowsForGroup();
        if (!rows.some((row) => row.symbol === selected)) selected = rows[0]?.symbol;
        renderTiles();
        renderDirectory();
        select(selected);
    }

    async function loadAnalysis() {
        if (!snapshot) return;
        const published = snapshot.date;
        const today = tehranDay.format(new Date());
        const key = `${today}:${published}`;
        if (analysisDay === key) return;
        analysisDay = key;
        clearTimeout(analysisTimer);
        const note = find('analysis-status');
        const meta = find('analysis-meta');
        const lines = find('analysis-lines');
        find('analysis-title').textContent = 'تحلیل هوش مصنوعی بازار امروز';
        lines.hidden = meta.hidden = true;
        if (published !== today) {
            note.textContent = 'برای امروز هنوز نرخ مرجع تازه‌ای منتشر نشده است.';
            return;
        }
        note.textContent = 'در حال بررسی نرخ مرجع امروز…';
        try {
            const response = await fetch(analysis.dataset.endpoint, { headers: { 'X-WP-Nonce': root.dataset.nonce }, cache: 'no-store', signal: AbortSignal.timeout(75000) });
            if (!response.ok) throw new Error('Analysis unavailable');
            const brief = await response.json();
            if (snapshot?.date !== published || analysisDay !== key || tehranDay.format(new Date()) !== today) return;
            if (brief.status === 'no_data') {
                note.textContent = 'برای امروز هنوز نرخ مرجع تازه‌ای منتشر نشده است.';
            } else if (brief.status === 'pending') {
                note.textContent = 'تحلیل بازار در حال آماده‌شدن است…';
            } else if (brief.rate_date === published && ['model', 'data'].includes(brief.kind) && Array.isArray(brief.lines) && brief.lines.length) {
                find('analysis-title').textContent = brief.kind === 'model' ? 'تحلیل هوش مصنوعی بازار امروز' : 'جمع‌بندی داده‌های بازار امروز';
                meta.textContent = `انتشار ${date.format(stamp(brief.rate_date))} · مقایسه با ${date.format(stamp(brief.previous_date))}`;
                lines.replaceChildren(...brief.lines.map((line) => element('li', line)));
                lines.hidden = meta.hidden = false;
                note.textContent = '';
                analysisAttempts = 0;
                if (brief.kind === 'model') return;
            } else {
                note.textContent = 'تحلیل بازار امروز فعلاً در دسترس نیست.';
            }
            if (brief.status === 'pending' && analysisAttempts++ < 6) {
                analysisTimer = setTimeout(() => { analysisDay = ''; loadAnalysis(); }, 8000);
            }
        } catch {
            if (snapshot?.date === published && analysisDay === key) note.textContent = 'تحلیل بازار امروز فعلاً در دسترس نیست.';
        }
    }

    async function load(manual = false) {
        if (loading) return;
        loading = true;
        reload.disabled = true;
        status.textContent = 'در حال دریافت نرخ‌های مرجع…';
        try {
            const response = await fetch(root.dataset.endpoint, { headers: { 'X-WP-Nonce': root.dataset.nonce }, cache: 'no-store', signal: AbortSignal.timeout(12000) });
            if (response.status === 401 || response.status === 403) {
                snapshot = null;
                analysisDay = '';
                clearTimeout(analysisTimer);
                analysis.hidden = true;
                chartPoints = [];
                tileGrid.replaceChildren();
                table.replaceChildren();
                for (const key of ['controls', 'tiles', 'visible', 'detail', 'summary', 'directory']) find(key).hidden = true;
                for (const metric of heading.querySelectorAll('[data-forex-count]')) metric.textContent = '—';
                status.textContent = 'نشست ورود منقضی شده. صفحه را دوباره باز کنید.';
                return;
            }
            if (!response.ok) throw new Error('Forex feed unavailable');
            const data = await response.json();
            if (!data.rows.length || data.dates.length < 2) throw new Error('Empty forex feed');
            if (data.date !== snapshot?.date || manual) {
                analysisAttempts = 0;
                analysisDay = '';
            }
            snapshot = data;
            analysis.hidden = false;
            for (const key of ['controls', 'tiles', 'visible', 'detail', 'summary', 'directory']) find(key).hidden = false;
            render();
            renderSummary();
            if (analysisVisible) loadAnalysis();
            status.textContent = `انتشار ${date.format(stamp(data.date))} · مقایسه با ${date.format(stamp(data.previous_date))}${data.stale ? ' · آخرین دادهٔ موجود' : ''}`;
        } catch {
            status.textContent = snapshot ? 'به‌روزرسانی انجام نشد. آخرین دادهٔ موجود نمایش داده می‌شود.' : 'نرخ مرجع فارکس فعلاً در دسترس نیست. دوباره تلاش کنید.';
        } finally {
            reload.disabled = false;
            loading = false;
        }
    }

    tileGrid.addEventListener('click', (event) => select(event.target.closest('button[data-pair]')?.dataset.pair));
    table.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-pair]');
        if (!button) return;
        select(button.dataset.pair);
        if (![...tileGrid.children].some((tile) => tile.dataset.pair === selected)) renderTiles();
        slider.focus({ preventScroll: true });
        detail.scrollIntoView({ block: 'center' });
    });
    root.querySelector('.forex-map-periods').addEventListener('click', (event) => {
        const button = event.target.closest('button[data-forex-period]');
        if (!button) return;
        period = Number(button.dataset.forexPeriod);
        for (const option of root.querySelectorAll('button[data-forex-period]')) option.setAttribute('aria-pressed', String(option === button));
        select(selected);
    });
    slider.addEventListener('input', () => chartPick(Number(slider.value)));
    function point(event) {
        const rect = chart.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width * 640;
        const i = chartPoints.reduce((best, value, index) => Math.abs(value.x - x) < Math.abs(chartPoints[best].x - x) ? index : best, 0);
        if (i !== Number(slider.value)) chartPick(i);
    }
    chart.addEventListener('pointermove', (event) => { if (event.pointerType === 'mouse') point(event); });
    chart.addEventListener('pointerdown', point);
    group.addEventListener('change', () => { page = 1; render(); });
    limit.addEventListener('change', renderTiles);
    find('search').addEventListener('input', () => { page = 1; renderDirectory(); });
    find('sort').addEventListener('change', () => { page = 1; renderDirectory(); });
    find('page-prev').addEventListener('click', () => { page -= 1; renderDirectory(); });
    find('page-next').addEventListener('click', () => { page += 1; renderDirectory(); });
    reload.addEventListener('click', () => load(true));
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();
            analysisVisible = true;
            loadAnalysis();
        }, { rootMargin: '220px' });
        observer.observe(analysis);
    } else analysisVisible = true;
    document.addEventListener('visibilitychange', () => { if (!document.hidden && analysisVisible) loadAnalysis(); });
    setInterval(() => { if (!document.hidden) load(); }, 30 * 60 * 1000);
    load();
})();
