(() => {
    const root = document.querySelector('[data-market-map]');
    if (!root) return;
    const groupIndustries = root.hasAttribute('data-market-sectors');
    const heroCounts = document.querySelectorAll('[data-map-hero-count]');
    const stockArt = document.querySelector('[data-map-stock-art]');
    const tehranIndex = document.querySelector('[data-map-tehran-index]');

    const find = (key) => root.querySelector(`[data-map-${key}]`);
    const grid = find('grid');
    const status = find('status');
    const loadingView = find('loading');
    const summary = find('summary');
    const capRanking = find('cap-ranking');
    const analysis = find('analysis');
    const analysisSkeleton = find('analysis-skeleton');
    let analysisRequested = false;
    let analysisPending = false;
    let analysisNext = 0;
    let analysisAttempts = 0;
    let analysisDay = '';
    let analysisTimer;
    let summaryRequested = false;
    let summaryPending = false;
    let summaryRefreshAt = 0;
    let capSnapshot;
    const reload = find('reload');
    const limit = find('limit');
    const limitControl = find('limit-control');
    const countLabel = find('count');
    const directory = find('directory');
    const directoryStatus = find('directory-status');
    const directoryCount = find('directory-count');
    const showPage = find('show-page');
    const previous = find('previous');
    const next = find('next');
    let pageRows = [];
    let page = 1;
    let query = '';
    let displayedQuery = '';
    let directoryRequest;
    let pageMap = null;
    const number = new Intl.NumberFormat('fa-IR', { maximumSignificantDigits: 9 });
    const stockNumber = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
    const percent = new Intl.NumberFormat('fa-IR', { style: 'percent', maximumFractionDigits: 2, signDisplay: 'exceptZero' });
    const dateTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    let rows = [];
    let selected;
    let activeTile;
    let renderedWidth = 0;
    let loading = false;
    let refreshAt = 0;
    let refreshTimer;
    let authorized = true;
    const source = find('source');

    const changeLabel = (change) => Number.isFinite(change) ? percent.format(change / 100) : '—';
    const tone = (change) => !Number.isFinite(change) || Math.abs(change) < 0.005 ? 'flat' : change > 0 ? 'gain' : 'loss';
    const mapPrice = (row) => groupIndustries ? (row.last_trade ?? row.table?.last) : row.price;
    const mapChange = (row) => groupIndustries ? (row.last_trade_change ?? row.table?.last_change) : row.change;
    const amount = (value) => value == null ? '—' : `${number.format(value)} ${root.dataset.unit}`;
    const requestOptions = { credentials: 'same-origin', headers: { 'X-WP-Nonce': root.dataset.nonce }, cache: 'no-store' };
    const coverage = !groupIndustries && root.dataset.coverageEndpoint && window.EarnixCryptoCoverage
        ? window.EarnixCryptoCoverage.create(root, limit, requestOptions,
            () => { pageMap = null; render(); }, () => { if (!pageMap && authorized) render(); })
        : null;
    const plottable = (entries) => entries.filter((row) => row.weight > 0
        && (groupIndustries ? mapPrice(row) > 0 : Number.isFinite(row.change)));
    const showCoinIcons = directory.hasAttribute('data-coin-icons');
    const tableWrap = find('table');
    const directoryRows = find('directory-rows');
    const stockSourceHeaders = tableWrap.querySelectorAll('th[data-stock-source]');
    const watchlistKey = directory.dataset.watchlistKey;
    const watched = new Set();
    if (showCoinIcons) {
        try {
            const saved = JSON.parse(localStorage.getItem(watchlistKey) || '[]');
            if (Array.isArray(saved)) saved.forEach((id) => watched.add(id));
        } catch { /* The watchlist still works for the open page if storage is disabled. */ }
    }
    const usdPrice = new Intl.NumberFormat('fa-IR', { style: 'currency', currency: 'USD', maximumSignificantDigits: 8 });
    const usdCompact = new Intl.NumberFormat('fa-IR', { style: 'currency', currency: 'USD', notation: 'compact', maximumSignificantDigits: 4 });
    const usdCap = new Intl.NumberFormat('fa-IR', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });
    const dominancePercent = new Intl.NumberFormat('fa-IR', { style: 'percent', maximumFractionDigits: 1 });
    const tomanCompact = new Intl.NumberFormat('fa-IR', { notation: 'compact', maximumSignificantDigits: 4 });
    const arzDigitalIds = new Map([
        ['bitcoin', 1], ['ethereum', 1013], ['tether', 812], ['solana', 5249],
        ['ripple', 50], ['cardano', 1983], ['dogecoin', 72], ['shiba-inu', 5791],
    ]);

    function stockHref(row) {
        const tag = /^https:\/\/bourseeye\.com\/stocks\/([0-9]+)\//.exec(row.link)?.[1];
        if (!tag) return row.link;
        const url = new URL(root.dataset.stockBoardEndpoint, window.location.href);
        url.searchParams.set('action', 'earnix_stock_board');
        url.searchParams.set('tag', tag);
        url.searchParams.set('symbol', row.symbol);
        return url.href;
    }

    function select(row, item) {
        const selectedAttribute = groupIndustries ? 'data-selected' : 'aria-pressed';
        activeTile?.setAttribute(selectedAttribute, 'false');
        item?.setAttribute(selectedAttribute, 'true');
        activeTile = item;
        selected = row.link;
        find('symbol').textContent = row.symbol;
        const quoteTime = coverage?.active() && row.quoted_at ? `آخرین ثبت: ${dateTime.format(row.quoted_at * 1000)}` : '';
        find('name').textContent = [row.name, row.market, row.sector, quoteTime].filter(Boolean).join(' · ');
        find('price').textContent = amount(mapPrice(row));
        find('weight').textContent = amount(row.weight);
        const change = mapChange(row);
        find('change').textContent = changeLabel(change);
        find('change').dataset.tone = tone(change);
        find('link').href = groupIndustries ? stockHref(row) : row.link;
        find('detail').hidden = false;
    }

    function tile(row) {
        const item = document.createElement(groupIndustries ? 'a' : 'button');
        const symbol = document.createElement('bdi');
        const movement = document.createElement('bdi');
        const change = mapChange(row);
        if (groupIndustries) {
            item.href = stockHref(row);
            const price = mapPrice(row);
            const quoteLabel = `قیمت آخرین معامله: ${amount(price)}، تغییر: ${changeLabel(change)}`;
            item.setAttribute('aria-label', `تابلوی ${row.symbol}، ${quoteLabel}`);
            item.title = [row.symbol, row.sector, quoteLabel].filter(Boolean).join(' · ');
            const quote = document.createElement('bdi');
            quote.className = 'live-map-tile-quote';
            quote.textContent = price > 0 ? stockNumber.format(price) : '—';
            movement.className = 'live-map-tile-quote-change';
            item.append(symbol, quote, movement);
        } else {
            item.type = 'button';
            item.setAttribute('aria-pressed', 'false');
            item.setAttribute('aria-label', `${row.symbol}، ${changeLabel(change)}`);
            if (row.sector) item.title = `${row.symbol} · ${row.sector}`;
            item.append(symbol, movement);
        }
        item.className = 'live-map-tile';
        item.dataset.tone = tone(change);
        symbol.textContent = row.symbol;
        movement.textContent = changeLabel(change);
        item.addEventListener('click', () => select(row, item));
        if (row.link === selected) select(row, item);
        return item;
    }

    function partition(items, total, aspect, renderLeaf = (item) => tile(item.row)) {
        if (items.length === 1) return renderLeaf(items[0], aspect);

        let count = 1;
        let weight = items[0].weight;
        while (count < items.length - 1 && weight + items[count].weight / 2 < total / 2) {
            weight += items[count].weight;
            count += 1;
        }
        const fraction = weight / total;
        const horizontal = aspect >= 1;
        const group = document.createElement('div');
        group.className = 'live-map-split';
        group.dataset.axis = horizontal ? 'horizontal' : 'vertical';
        group.style.setProperty('--map-share', String(fraction * 100) + '%');
        group.append(
            partition(items.slice(0, count), weight, horizontal ? aspect * fraction : aspect / fraction, renderLeaf),
            partition(items.slice(count), total - weight, horizontal ? aspect * (1 - fraction) : aspect / (1 - fraction), renderLeaf),
        );
        return group;
    }

    function compactTiles(displayed) {
        const list = document.createElement('div');
        list.className = 'live-map-compact';
        list.append(...displayed.map(tile));
        return list;
    }

    function industryGroups(weights) {
        const groups = new Map();
        for (const item of weights) {
            const name = item.row.sector || 'سایر نمادها';
            if (!groups.has(name)) groups.set(name, { name, items: [], weight: 0 });
            const group = groups.get(name);
            group.items.push(item);
            group.weight += item.weight;
        }
        return [...groups.values()].sort((first, second) => second.weight - first.weight);
    }

    function industryFrame(group, content) {
        const frame = document.createElement('section');
        frame.className = 'live-map-sector';
        frame.setAttribute('aria-label', group.name);
        const heading = document.createElement('h2');
        heading.className = 'live-map-sector-heading';
        heading.textContent = group.name;
        heading.title = group.name;
        const body = document.createElement('div');
        body.className = 'live-map-sector-body';
        body.append(content);
        frame.append(heading, body);
        return frame;
    }

    function render() {
        const filtered = !pageMap && coverage ? coverage.filter(rows) : rows;
        const displayed = pageMap?.rows ?? (limit.value === 'all' ? filtered : filtered.slice(0, Number(limit.value)));
        coverage?.showStatus(filtered.length, displayed.length, !pageMap && coverage.active());
        renderHeroCounts(displayed);
        grid.hidden = !displayed.length;
        countLabel.hidden = !displayed.length;
        limitControl.hidden = pageMap !== null || (!coverage && rows.length <= 50);
        if (!displayed.length) {
            grid.replaceChildren();
            find('detail').hidden = true;
            return;
        }
        countLabel.textContent = `${number.format(displayed.length)} نماد · `;
        grid.classList.toggle('is-dense', displayed.length > 250);
        const useCanvas = coverage && displayed.length > 500;
        if (useCanvas && grid.firstElementChild?.classList.contains('live-map-compact')) grid.replaceChildren();
        const bounds = grid.getBoundingClientRect();
        renderedWidth = Math.round(bounds.width);
        selected = displayed.some((row) => row.link === selected) ? selected : displayed[0].link;
        if (useCanvas) {
            const focused = grid.contains(document.activeElement);
            const canvas = window.EarnixCryptoCoverage.canvasMap(displayed, bounds.width, Math.max(430, bounds.height), selected, select);
            grid.replaceChildren(canvas);
            select(displayed.find(row => row.link === selected) ?? displayed[0]);
            if (focused) canvas.focus({ preventScroll: true });
            return;
        }
        const compact = bounds.width < 600;
        if (compact && !groupIndustries) {
            grid.replaceChildren(compactTiles(displayed));
            return;
        }
        const weights = displayed.map((row) => ({ row, weight: Math.pow(row.weight, .35) }));
        const total = weights.reduce((sum, item) => sum + item.weight, 0);
        const aspect = bounds.width / Math.max(360, bounds.height);
        if (!groupIndustries) {
            grid.replaceChildren(partition(weights, total, aspect));
            return;
        }

        const groups = industryGroups(weights);
        if (compact) {
            const list = document.createElement('div');
            list.className = 'live-map-sectors-compact';
            list.append(...groups.map((group) => industryFrame(group, compactTiles(group.items.map((item) => item.row)))));
            grid.replaceChildren(list);
            return;
        }
        const renderIndustry = (group, frameAspect) => industryFrame(group, partition(group.items, group.weight, frameAspect));
        grid.replaceChildren(partition(groups, total, aspect, renderIndustry));
    }

    function renderHeroCounts(displayed) {
        const counts = { total: displayed.length, gain: 0, loss: 0 };
        for (const row of displayed) {
            const direction = tone(mapChange(row));
            if (direction !== 'flat') counts[direction] += 1;
        }
        for (const metric of heroCounts) {
            metric.textContent = displayed.length ? number.format(counts[metric.dataset.mapHeroCount]) : '—';
        }
    }

    function renderStockHero(index) {
        if (!stockArt || !tehranIndex) return;
        let balance = 0;
        for (const row of rows) {
            const direction = tone(mapChange(row));
            if (direction === 'gain') balance += 1;
            if (direction === 'loss') balance -= 1;
        }
        stockArt.dataset.tone = balance > 0 ? 'gain' : balance < 0 ? 'loss' : 'flat';
        tehranIndex.textContent = Number.isFinite(index) ? stockNumber.format(index) : '—';
    }

    function scheduleRefresh() {
        clearTimeout(refreshTimer);
        if (authorized && !document.hidden) {
            refreshTimer = setTimeout(load, Math.max(0, refreshAt - Date.now()));
        }
    }

    function directoryUrl(requestedPage, search) {
        const url = new URL(directory.dataset.endpoint, window.location.href);
        url.searchParams.set('page', requestedPage);
        url.searchParams.set('search', search);
        return url;
    }

    async function load(manual = false) {
        if (!authorized || loading) return;
        loading = true;
        clearTimeout(refreshTimer);
        let nextDelay = 60;
        if (manual) { pageMap = null; coverage?.refresh(); }
        reload.disabled = true;
        if (manual || !rows.length) {
            status.textContent = '';
            if (loadingView) loadingView.hidden = false;
            grid.setAttribute('aria-busy', 'true');
        }
        if (summaryRequested && (manual || Date.now() >= summaryRefreshAt)) loadSummary();
        try {
            const response = await fetch(root.dataset.endpoint, requestOptions);
            if (response.status === 401 || response.status === 403) {
                authorized = false;
                rows = [];
                pageMap = null;
                renderHeroCounts([]);
                renderStockHero(null);
                grid.replaceChildren();
                grid.hidden = true;
                find('detail').hidden = true;
                limitControl.hidden = true;
                countLabel.hidden = true;
                directory.hidden = true;
                if (analysis) analysis.hidden = true;
                status.textContent = 'نشست ورود منقضی شده است. صفحه را دوباره باز کنید.';
                return;
            }
            if (!response.ok) throw new Error();
            const snapshot = await response.json();
            nextDelay = Number(snapshot.refresh_after) || nextDelay;
            rows = groupIndustries ? plottable(snapshot.rows) : snapshot.rows;
            renderStockHero(snapshot.tehran_index);
            if (summaryRequested) {
                renderMovers();
                if (capRanking) renderCapRanking(snapshot);
            } else if (capRanking) {
                capSnapshot = {
                    capitalization_leaders: snapshot.capitalization_leaders,
                    quoted_at: snapshot.quoted_at,
                    fetched: snapshot.fetched,
                    stale: snapshot.stale,
                };
            }
            if (source) source.hidden = snapshot.source === 'bourseeye';
            if (pageMap) {
                const displayed = pageMap;
                const pageResponse = await fetch(directoryUrl(displayed.page, displayed.query), requestOptions);
                if (!pageResponse.ok) throw new Error();
                const result = await pageResponse.json();
                if (pageMap === displayed) {
                    pageMap = { ...displayed, rows: plottable(result.rows), quotedAt: result.quoted_at };
                    if (page === displayed.page && displayedQuery === displayed.query && !directoryRequest) {
                        renderDirectory(result, displayed.query);
                    }
                }
            }
            render();
            if (!(pageMap?.rows ?? rows).length) {
                status.textContent = 'دادهٔ کافی برای رسم نقشه موجود نیست. فهرست نمادها در پایین صفحه در دسترس است.';
                return;
            }
            const received = dateTime.format(snapshot.fetched * 1000);
            const quotedAt = pageMap ? pageMap.quotedAt : snapshot.quoted_at;
            const mode = pageMap ? 'نقشهٔ صفحهٔ انتخاب‌شده · ' : '';
            const sourceTime = quotedAt ? `آخرین ثبت منبع، ${dateTime.format(quotedAt * 1000)} به وقت تهران` : `دریافت از منبع، ${received} به وقت تهران`;
            status.textContent = mode + (snapshot.stale ? 'آخرین دادهٔ موجود · ' : '') + sourceTime;
        } catch {
            render();
            status.textContent = rows.length ? 'به‌روزرسانی ناموفق بود. آخرین دادهٔ موجود نمایش داده می‌شود.' : 'دادهٔ نقشه فعلاً از منبع دریافت نمی‌شود. کمی بعد دوباره تلاش کنید.';
        } finally {
            if (loadingView) loadingView.hidden = true;
            grid.removeAttribute('aria-busy');
            reload.disabled = false;
            loading = false;
            refreshAt = Date.now() + (nextDelay + 1) * 1000;
            scheduleRefresh();
            if (analysisRequested && authorized && (manual || Date.now() >= analysisNext)) {
                if (manual) analysisAttempts = 0;
                loadMarketAnalysis();
            }
        }
    }

    async function loadMarketAnalysis() {
        if (!authorized || analysisPending) return;
        clearTimeout(analysisTimer);
        analysisPending = true;
        analysisNext = Date.now() + 5 * 60 * 1000;
        const note = find('analysis-status');
        const list = find('analysis-lines');
        const facts = find('analysis-facts');
        const meta = find('analysis-meta');
        const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tehran', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
        if (analysisDay && analysisDay !== today) list.hidden = facts.hidden = meta.hidden = true;
        analysis.classList.toggle('is-ready', !list.hidden);
        if (analysisSkeleton) analysisSkeleton.hidden = !list.hidden;
        let keepLoading = false;
        try {
            const response = await fetch(analysis.dataset.endpoint, requestOptions);
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.status === 'pending') {
                note.hidden = !list.hidden;
                note.textContent = analysisAttempts < 8 ? 'تحلیل بازار در حال آماده‌شدن است…' : 'تحلیل امروز هنوز آماده نشده است.';
                if (analysisAttempts < 8) {
                    keepLoading = list.hidden;
                    analysisAttempts += 1;
                    analysisTimer = setTimeout(loadMarketAnalysis, 7000);
                }
                return;
            }
            analysisAttempts = 0;
            if (!Array.isArray(result.lines) || result.day !== today) {
                list.hidden = facts.hidden = meta.hidden = true;
                note.hidden = false;
                note.textContent = result.status === 'no_data'
                    ? 'هنوز دادهٔ قابل‌تأییدی برای تحلیل امروز در دسترس نیست.'
                    : 'تحلیل امروز فعلاً در دسترس نیست.';
                if (!groupIndustries && result.status === 'no_data') {
                    analysisNext = Date.now() + 60000;
                    analysisTimer = setTimeout(loadMarketAnalysis, 60000);
                }
                return;
            }
            analysisDay = result.day;
            find('analysis-title').textContent = result.kind === 'data' ? 'جمع‌بندی داده‌های بازار امروز' : 'تحلیل هوش مصنوعی بازار امروز';
            if (result.kind === 'data') analysisTimer = setTimeout(loadMarketAnalysis, 5 * 60 * 1000);
            const { total, gain, loss, weighted_change: weighted } = result.metrics;
            const unit = groupIndustries ? 'ارزش معاملات' : 'ارزش بازار';
            meta.textContent = `${dateTime.format(result.source_at * 1000)} به وقت تهران`;
            facts.textContent = `در ${number.format(total)} نماد، ${number.format(gain)} افزایشی و ${number.format(loss)} کاهشی · تغییر میانگین وزنی بر اساس ${unit} ${changeLabel(weighted)}`;
            list.replaceChildren(...result.lines.map((line) => {
                const item = document.createElement('li');
                item.textContent = line;
                return item;
            }));
            note.hidden = true;
            list.hidden = facts.hidden = meta.hidden = false;
        } catch {
            if (list.hidden) {
                note.hidden = false;
                note.textContent = 'تحلیل امروز فعلاً در دسترس نیست.';
            }
        } finally {
            analysisPending = false;
            if (analysisSkeleton) analysisSkeleton.hidden = !keepLoading;
            analysis.classList.toggle('is-ready', !list.hidden);
        }
    }

    function renderMovers() {
        let gain;
        let loss;
        for (const row of rows) {
            if (row.change > (gain?.change ?? 0)) gain = row;
            if (row.change < (loss?.change ?? 0)) loss = row;
        }
        for (const [key, row] of [['top-gain', gain], ['top-loss', loss]]) {
            const value = find(key);
            value.textContent = row ? `${row.name || row.symbol} · ${changeLabel(row.change)}` : '—';
        }
    }

    function renderCapRanking(snapshot) {
        const leaders = (snapshot.capitalization_leaders ?? []).filter((row) => Number.isFinite(row.weight) && row.weight > 0);
        capRanking.hidden = !leaders.length;
        if (!leaders.length) return;

        const peak = leaders[0].weight;
        const magnitude = 10 ** Math.floor(Math.log10(peak));
        const upper = magnitude * Math.ceil(peak / magnitude);
        const span = Math.max(2, 1 + Math.ceil(Math.log2(upper / leaders.at(-1).weight)));
        const step = Math.ceil(span / 5);
        const intervals = Math.ceil(span / step);
        const lower = upper / 2 ** (intervals * step);
        const scale = (value) => 100 * Math.log2(value / lower) / (intervals * step);
        capRanking.style.setProperty('--cap-step', `${100 / intervals}%`);

        const ticks = Array.from({ length: intervals + 1 }, (_, index) => {
            const tick = document.createElement('span');
            tick.textContent = usdCompact.format(lower * 2 ** (index * step));
            tick.style.left = `${100 * index / intervals}%`;
            return tick;
        });
        find('cap-axis').replaceChildren(...ticks);
        find('cap-rows').replaceChildren(...leaders.map((row) => {
            const item = document.createElement('li');
            item.className = 'live-cap-row';
            const link = document.createElement('a');
            link.className = 'live-cap-asset';
            link.href = row.link;
            const identity = document.createElement('span');
            const name = document.createElement('bdi');
            name.textContent = row.name || row.symbol;
            const price = document.createElement('small');
            price.textContent = row.price == null ? '—' : usdPrice.format(row.price);
            identity.append(name, price);
            link.append(coinIcon(row), identity);
            const track = document.createElement('span');
            track.className = 'live-cap-track';
            track.setAttribute('aria-hidden', 'true');
            const bar = document.createElement('span');
            bar.style.width = `${scale(row.weight)}%`;
            track.append(bar);
            const value = document.createElement('bdi');
            value.className = 'live-cap-value';
            value.textContent = usdCap.format(row.weight);
            item.append(link, track, value);
            return item;
        }));
        const timestamp = snapshot.quoted_at || snapshot.fetched;
        const date = find('cap-date');
        date.hidden = !timestamp;
        if (timestamp) {
            const received = new Date(timestamp * 1000);
            date.dateTime = received.toISOString();
            date.textContent = `${snapshot.stale ? 'آخرین دادهٔ موجود · ' : ''}${dateTime.format(received)}`;
        }
    }

    async function loadSummary() {
        if (!summary || summaryPending) return;
        summaryRequested = true;
        summaryPending = true;
        try {
            const response = await fetch(summary.dataset.endpoint, requestOptions);
            if (!response.ok) return;
            const result = await response.json();
            const global = result.global;
            const tether = result.tether;
            find('coin-count').textContent = global.coins == null ? '—' : number.format(global.coins);
            find('exchange-count').textContent = global.exchanges == null ? '—' : number.format(global.exchanges);
            find('global-cap').textContent = global.cap == null ? '—' : usdCompact.format(global.cap);
            if (capRanking) {
                const dominance = find('cap-dominance');
                dominance.hidden = global.btc_dominance == null;
                if (!dominance.hidden) dominance.firstElementChild.textContent = dominancePercent.format(global.btc_dominance / 100);
            }
            const capChange = find('global-change');
            capChange.replaceChildren();
            if (global.change != null) capChange.append(movementBadge(global.change), ' در ۲۴ ساعت');
            const meter = find('alt-meter');
            meter.hidden = result.alt_score == null;
            find('alt-value').textContent = meter.hidden ? '—' : `${number.format(result.alt_score)} از ۱۰۰`;
            if (!meter.hidden) meter.value = result.alt_score;
            find('tether-rate').textContent = tether.price == null ? '—' : `${number.format(tether.price)} تومان`;
            find('tether-time').textContent = tether.timestamp ? `${tether.stale ? 'آخرین نرخ موجود · ' : ''}${dateTime.format(tether.timestamp * 1000)}` : '';
            const theme = getComputedStyle(root);
            for (const [key, data, label] of [
                ['cap-trend', result.cap_trend, 'روند ثبت‌شدهٔ ارزش بازار'],
                ['tether-trend', result.tether_trend, 'روند ثبت‌شدهٔ نرخ تتر'],
            ]) {
                const values = data.map(([, value]) => value);
                const times = data.map(([timestamp]) => timestamp);
                const chart = trendChart(values, label, theme, times);
                find(key).replaceChildren(...(chart ? [chart] : []));
            }
        } catch { /* Leave the last successful summary visible if the source is unavailable. */ }
        finally {
            summaryPending = false;
            summaryRefreshAt = Date.now() + 10 * 60 * 1000;
        }
    }

    function coinIcon(row) {
        const icon = document.createElement('span');
        icon.className = 'live-map-coin-icon';
        icon.setAttribute('aria-hidden', 'true');

        const arzId = arzDigitalIds.get(row.id);
        const url = arzId ? `https://cdn.arz.digital/cr-odin/img/id/assets/${arzId}/64x64.webp` : row.image;
        const initials = Array.from(row.symbol || row.name || '').slice(0, 2).join('');
        if (url) {
            const image = document.createElement('img');
            image.alt = '';
            image.width = 32;
            image.height = 32;
            image.loading = 'lazy';
            image.decoding = 'async';
            image.referrerPolicy = 'no-referrer';
            let fallback = arzId ? row.image : null;
            image.addEventListener('error', () => {
                if (fallback) {
                    image.src = fallback;
                    fallback = null;
                } else {
                    icon.textContent = initials;
                }
            });
            image.src = url;
            icon.append(image);
        } else {
            icon.textContent = initials;
        }
        return icon;
    }

    function coinSymbol(row, symbol) {
        const label = document.createElement('span');
        label.className = 'live-map-coin';
        label.append(coinIcon(row), symbol);
        return label;
    }

    function watchButton(row) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'live-map-watch';
        button.setAttribute('aria-label', `تحت نظر گرفتن ${row.name || row.symbol}`);
        function update() {
            const active = watched.has(row.id);
            button.setAttribute('aria-pressed', String(active));
            button.textContent = active ? '★' : '☆';
        }
        button.addEventListener('click', () => {
            if (watched.has(row.id)) watched.delete(row.id);
            else watched.add(row.id);
            update();
            try { localStorage.setItem(watchlistKey, JSON.stringify([...watched])); }
            catch { /* Keep the current selection even if storage is unavailable. */ }
        });
        update();
        return button;
    }

    function movementBadge(change) {
        const movement = document.createElement('bdi');
        movement.className = 'live-map-movement';
        movement.dataset.tone = change == null ? 'flat' : tone(change);
        movement.textContent = change == null ? '—' : changeLabel(change);
        return movement;
    }

    function cryptoMoney(value, tomanPerDollar, compact = false) {
        if (!Number.isFinite(value)) return '—';
        const amounts = document.createElement('span');
        amounts.className = 'live-map-coin-amount';
        const dollars = document.createElement('bdi');
        dollars.textContent = (compact ? usdCompact : usdPrice).format(value);
        amounts.append(dollars);
        const tomans = value * tomanPerDollar;
        if (tomanPerDollar > 0 && Number.isFinite(tomans)) {
            const equivalent = document.createElement('small');
            equivalent.textContent = `≈ ${(compact ? tomanCompact : number).format(tomans)} تومان`;
            amounts.append(equivalent);
        }
        return amounts;
    }

    function trendChart(points, label, theme, times) {
        if (!points || points.length < 2 || !points.every((value) => Number.isFinite(value) && value > 0)) return null;
        const chart = document.createElement('canvas');
        chart.className = 'live-map-coin-chart';
        chart.width = 168;
        chart.height = 56;
        chart.setAttribute('role', 'img');
        chart.setAttribute('aria-label', label);
        const context = chart.getContext('2d');
        if (!context) return null;

        const min = Math.min(...points);
        const range = Math.max(...points) - min;
        const trend = tone(100 * (points.at(-1) / points[0] - 1));
        context.strokeStyle = theme.getPropertyValue({ gain: '--live-rise', loss: '--live-fall', flat: '--live-muted' }[trend]).trim() || '#64748b';
        context.lineWidth = 3;
        context.lineJoin = 'round';
        context.lineCap = 'round';
        context.beginPath();
        const timeSpan = times ? times.at(-1) - times[0] : 0;
        points.forEach((price, index) => {
            const progress = timeSpan > 0 ? (times[index] - times[0]) / timeSpan : index / (points.length - 1);
            const x = 3 + 162 * progress;
            const y = range ? 53 - 50 * (price - min) / range : 28;
            if (index === 0) context.moveTo(x, y);
            else context.lineTo(x, y);
        });
        context.stroke();
        return chart;
    }

    function cryptoCells(row, symbol, title, tomanPerDollar, theme) {
        const { rank, volume, weekly, monthly, series } = row.table ?? {};
        const identity = document.createElement('div');
        identity.className = 'live-map-coin-name';
        const name = document.createElement('small');
        name.append(title);
        symbol.append(name);
        const exchanges = document.createElement('a');
        exchanges.className = 'live-map-coin-exchanges';
        exchanges.href = directory.dataset.exchangesUrl;
        exchanges.textContent = 'صرافی‌ها';
        identity.append(coinSymbol(row, symbol), exchanges);
        const details = document.createElement('a');
        details.href = row.link;
        details.textContent = 'جزئیات';
        details.setAttribute('aria-label', `جزئیات ${row.name || row.symbol}`);
        return [
            watchButton(row), rank == null ? '—' : number.format(rank), identity,
            cryptoMoney(row.price, tomanPerDollar), movementBadge(row.change),
            cryptoMoney(volume, tomanPerDollar, true), cryptoMoney(row.weight, tomanPerDollar, true),
            movementBadge(weekly), movementBadge(monthly), trendChart(series, `نمودار قیمت هفت‌روزهٔ ${row.name || row.symbol}`, theme) ?? '—', details,
        ];
    }

    function stockIdentity(row, title) {
        const identity = document.createElement('div');
        identity.className = 'live-map-identity';
        identity.append(title);
        if (row.market) {
            const market = document.createElement('small');
            market.textContent = row.market;
            identity.append(market);
        }
        return identity;
    }

    function stockCells(row, symbol, title) {
        const { last, last_change, previous, open, low, high, volume, trades, market_cap, net_inflow } = row.table ?? {};
        const lastTrade = document.createElement('span');
        lastTrade.className = 'live-map-stock-quote';
        lastTrade.append(amount(last));
        if (last_change != null) lastTrade.append(movementBadge(last_change));
        const range = low != null && high != null && low <= high
            ? `${stockNumber.format(low)} تا ${stockNumber.format(high)} ${root.dataset.unit}`
            : '—';
        return [
            symbol, stockIdentity(row, title), lastTrade, amount(row.price), movementBadge(row.change),
            amount(previous), amount(open), range, volume == null ? '—' : stockNumber.format(volume),
            trades == null ? '—' : stockNumber.format(trades), amount(row.weight),
            market_cap == null ? '—' : `${stockNumber.format(market_cap)} ${root.dataset.unit}`,
            net_inflow == null ? '—' : `${stockNumber.format(net_inflow)} ${root.dataset.unit}`,
        ];
    }

    function sizeDirectoryTable() {
        if (tableWrap.hidden || directoryRows.rows.length <= 10) {
            tableWrap.style.maxHeight = '';
            return;
        }
        const rowEnd = directoryRows.rows[9].getBoundingClientRect().bottom;
        const tableStart = directoryRows.closest('table').getBoundingClientRect().top;
        const scrollbarHeight = tableWrap.offsetHeight - tableWrap.clientHeight;
        tableWrap.style.maxHeight = `${Math.ceil(rowEnd - tableStart + scrollbarHeight)}px`;
    }

    function renderDirectory(result, search) {
        const directoryPageChanged = page !== result.page || displayedQuery !== search;
        page = result.page;
        displayedQuery = search;
        pageRows = result.rows;
        const theme = showCoinIcons ? getComputedStyle(root) : null;
        const hiddenColumns = new Set();
        for (const header of stockSourceHeaders) {
            header.hidden = header.dataset.stockSource !== (result.source ?? 'tsetmc');
            if (header.hidden) hiddenColumns.add(header.cellIndex);
        }
        const records = pageRows.map((row) => {
            const tr = document.createElement('tr');
            const symbol = document.createElement('a');
            symbol.className = 'live-map-symbol';
            const ticker = document.createElement('bdi');
            ticker.textContent = row.symbol;
            symbol.append(ticker);
            symbol.href = groupIndustries ? stockHref(row) : row.link;
            const title = document.createElement('bdi');
            title.textContent = row.name || row.symbol;
            const values = showCoinIcons
                ? cryptoCells(row, symbol, title, result.toman_per_dollar, theme)
                : stockCells(row, symbol, title);
            for (const [index, value] of values.entries()) {
                const td = tr.insertCell();
                if (hiddenColumns.has(index)) td.hidden = true;
                td.append(value);
            }
            if (row.change != null) {
                tr.dataset.tone = tone(row.change);
            }
            return tr;
        });
        directoryRows.replaceChildren(...records);
        tableWrap.hidden = !records.length;
        if (directoryPageChanged) tableWrap.scrollTop = 0;
        sizeDirectoryTable();
        showPage.hidden = !plottable(pageRows).length;
        previous.disabled = page <= 1;
        next.disabled = page >= result.pages;
        find('pagination').hidden = result.pages <= 1;
        find('page-label').textContent = `صفحهٔ ${number.format(page)} از ${number.format(result.pages)}`;
        directoryCount.textContent = `${number.format(result.total)} نماد`;
        directoryCount.hidden = !result.total;
        const notes = [];
        if (!result.total) notes.push('نمادی پیدا نشد');
        if (!result.complete) notes.push('بخشی از فهرست در دسترس است');
        if (result.quoted_at) notes.push(`ثبت بازار ${dateTime.format(result.quoted_at * 1000)}`);
        else if (result.stale) notes.push('آخرین دادهٔ موجود');
        if (result.missing_prices) notes.push(`قیمت ${number.format(result.missing_prices)} نماد از منبع در دسترس نیست`);
        directoryStatus.textContent = notes.join(' · ');
    }

    async function loadDirectory(requestedPage) {
        directoryRequest?.abort();
        const controller = new AbortController();
        directoryRequest = controller;
        const search = query;
        directoryStatus.textContent = 'در حال دریافت فهرست نمادها…';
        try {
            const response = await fetch(directoryUrl(requestedPage, search), { ...requestOptions, signal: controller.signal });
            if (response.status === 401 || response.status === 403) {
                directory.hidden = true;
                return;
            }
            if (!response.ok) throw new Error();
            renderDirectory(await response.json(), search);
        } catch (error) {
            if (error.name !== 'AbortError') directoryStatus.textContent = 'فهرست نمادها فعلاً در دسترس نیست.';
        } finally {
            if (directoryRequest === controller) directoryRequest = null;
        }
    }

    const tableResize = new ResizeObserver(sizeDirectoryTable);
    tableResize.observe(tableWrap);
    tableResize.observe(directoryRows);
    new ResizeObserver(([entry]) => {
        const next = Math.round(entry.contentRect.width);
        if (next && next !== renderedWidth && (rows.length || pageMap)) render();
    }).observe(grid);
    reload.addEventListener('click', () => load(true));
    limit.addEventListener('change', () => { render(); coverage?.refresh(); });
    find('search').addEventListener('submit', (event) => {
        event.preventDefault();
        query = find('query').value.trim();
        loadDirectory(1);
    });
    previous.addEventListener('click', () => loadDirectory(page - 1));
    next.addEventListener('click', () => loadDirectory(page + 1));
    showPage.addEventListener('click', () => {
        pageMap = { page, query: displayedQuery, rows: plottable(pageRows) };
        render();
        status.textContent = 'نقشهٔ نمادهای صفحهٔ انتخاب‌شده. برای بازگشت به نمای کلی، به‌روزرسانی را بزنید.';
        reload.scrollIntoView({ block: 'center' });
        reload.focus({ preventScroll: true });
    });
    document.addEventListener('visibilitychange', scheduleRefresh);
    scheduleRefresh();
    coverage?.refresh();
    const sections = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            sections.unobserve(entry.target);
            if (entry.target === analysis) {
                analysisRequested = true;
                if (!loading) loadMarketAnalysis();
                continue;
            }
            if (summary) {
                renderMovers();
                if (capSnapshot) renderCapRanking(capSnapshot);
                capSnapshot = undefined;
                loadSummary();
            }
            if (!directoryRequest && !pageRows.length) loadDirectory(1);
        }
    }, { rootMargin: '220px' });
    sections.observe(directory);
    if (analysis) sections.observe(analysis);
})();
