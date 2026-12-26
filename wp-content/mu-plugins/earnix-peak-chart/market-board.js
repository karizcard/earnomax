(() => {
    const section = document.querySelector('[data-id="22c21b0a"]');
    const widget = section?.querySelector('[data-id="2685d710"]');
    const template = document.getElementById('earnix-market-board-template');
    if (!widget || !template) return;

    widget.replaceChildren(template.content.cloneNode(true));
    const board = widget.querySelector('[data-market-board]');
    const status = board.querySelector('[data-board-status]');
    const lead = section.querySelector('.ex-section-head .ex-lead p');
    const eyebrow = section.querySelector('.ex-section-head .ex-eyebrow .elementor-heading-title');
    const oldDirectory = section.querySelector('.ex-section-head .ex-btn-outline');
    if (lead) lead.textContent = 'آخرین قیمت رمزارز، ارز و طلا را همراه با تغییر و زمان ثبت ببینید.';
    if (eyebrow) eyebrow.textContent = 'رصد بازار';
    oldDirectory?.classList.add('earnix-market-board__legacy-directory');

    const formatDateTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const formatDate = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'UTC' });
    const formatChange = new Intl.NumberFormat('fa-IR', { style: 'percent', signDisplay: 'exceptZero', maximumFractionDigits: 2 });
    const groups = [
        { url: board.dataset.marketBoard, every: 300000, ids: ['btc', 'eth', 'xau', 'usd', 'coin-emami'], decode: (result) => result.rows },
        { url: board.dataset.forex, every: 900000, ids: ['forex'], decode: readForex },
    ];
    const quotes = new Map();
    const rows = [...board.querySelectorAll('[data-board-symbol]')];
    let visible = false;

    function readForex(result) {
        const previous = result.periods?.month?.at(-2);
        const latest = result.periods?.month?.at(-1);
        if (!latest) return null;
        const [date, price] = latest;
        const basePrice = previous?.[1] > 0 ? previous[1] : null;
        return { forex: {
            price,
            date,
            basePrice,
            change: basePrice !== null ? (price / basePrice - 1) * 100 : null,
            stale: result.stale,
        } };
    }

    function render() {
        const pendingIds = new Set(groups.flatMap((group) => group.pending ? group.ids : []));
        for (const row of rows) {
            const id = row.dataset.boardSymbol;
            const quote = quotes.get(id);
            row.toggleAttribute('data-quote-pending', !quote && pendingIds.has(id));
            if (!quote) continue;
            const digits = Number(row.dataset.digits);
            const formatPrice = (value) => value.toLocaleString('fa-IR', { maximumFractionDigits: digits });
            row.querySelector('[data-board-price]').textContent = formatPrice(quote.price);
            const baseCell = row.querySelector('[data-board-base]');
            const differenceCell = row.querySelector('[data-board-difference]');
            if (baseCell && differenceCell) {
                const hasChange = Number.isFinite(quote.change) && quote.change > -100;
                const base = quote.basePrice ?? (hasChange ? quote.price / ((100 + quote.change) / 100) : null);
                const hasBase = Number.isFinite(base) && base > 0;
                const prefix = quote.basePrice ? '' : '≈ ';
                baseCell.textContent = hasBase ? prefix + formatPrice(base) : '—';
                differenceCell.textContent = hasBase ? prefix + (quote.price - base).toLocaleString('fa-IR', {
                    maximumFractionDigits: digits,
                    signDisplay: 'exceptZero',
                }) : '—';
            }
            const change = row.querySelector('[data-board-change]');
            if (Number.isFinite(quote.change)) {
                const rounded = Math.round(quote.change * 100) / 100;
                change.textContent = formatChange.format(rounded / 100);
                change.dataset.direction = rounded > 0 ? 'up' : rounded < 0 ? 'down' : 'flat';
            } else {
                change.textContent = '—';
                delete change.dataset.direction;
            }
            const time = row.querySelector('[data-board-time]');
            if (quote.date) {
                time.dateTime = quote.date;
                time.textContent = formatDate.format(new Date(quote.date));
            } else {
                const observed = new Date(quote.timestamp * 1000);
                time.dateTime = observed.toISOString();
                time.textContent = formatDateTime.format(observed);
            }
            row.querySelector('[data-board-stale]').hidden = !quote.stale;
        }

        const busy = groups.some((group) => group.pending);
        const allFresh = quotes.size === rows.length && [...quotes.values()].every((quote) => !quote.stale);
        const state = allFresh ? 'ready' : busy ? 'loading' : 'limited';
        const label = allFresh ? 'جدول به‌روز است' : busy ? 'در حال دریافت نرخ‌ها'
            : quotes.size ? 'بخشی از نرخ‌ها آخرین دادهٔ موجود است' : 'نرخ‌ها فعلاً در دسترس نیستند';
        status.dataset.state = state;
        if (status.textContent !== label) status.textContent = label;
    }

    async function refresh(group) {
        group.pending = true;
        group.next = Date.now() + group.every;
        try {
            const response = await fetch(group.url, { cache: 'no-store', signal: AbortSignal.timeout(11000) });
            if (!response.ok) throw new Error('Market feed unavailable');
            const observations = group.decode(await response.json());
            if (!observations) throw new Error('Invalid market feed');
            for (const id of group.ids) {
                const quote = observations[id];
                if (quote && Number.isFinite(quote.price) && quote.price > 0
                    && (quote.date || Number.isFinite(quote.timestamp))) {
                    quotes.set(id, quote);
                } else if (quotes.has(id)) {
                    quotes.get(id).stale = true;
                }
            }
        } catch {
            group.next = Date.now() + 60000;
            for (const id of group.ids) {
                if (quotes.has(id)) quotes.get(id).stale = true;
            }
        } finally {
            group.pending = false;
            render();
        }
    }

    function checkFeeds() {
        if (!visible || document.hidden) return;
        const now = Date.now();
        for (const group of groups) {
            if (!group.pending && now >= (group.next ?? 0)) refresh(group);
        }
        render();
    }

    const observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        checkFeeds();
    }, { rootMargin: '300px 0px' });
    observer.observe(board);
    document.addEventListener('visibilitychange', checkFeeds);
    window.setInterval(checkFeeds, 60000);
})();
