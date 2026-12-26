(() => {
    const format = new Intl.NumberFormat('fa-IR');
    const dateTime = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const textKey = (value) => String(value ?? '').normalize('NFKC').toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim();

    function create(root, limit, requestOptions, onFilter, onUpdate) {
        const endpoint = root.dataset.coverageEndpoint;
        const search = root.querySelector('[data-map-coverage-search]');
        const direction = root.querySelector('[data-map-coverage-direction]');
        const order = root.querySelector('[data-map-coverage-order]');
        const note = root.querySelector('[data-map-coverage-status]');
        const entries = new Map();
        let coverage = '';
        let cursor = 0;
        let catalog = null;
        let timer = 0;
        let running = false;
        let available = true;
        let failed = false;

        const active = () => limit.value === 'all' || Number(limit.value) > 250
            || Boolean(textKey(search.value)) || direction.value !== 'all' || order.value !== 'cap';

        function schedule(delay) {
            clearTimeout(timer);
            if (available && active() && !document.hidden) timer = setTimeout(load, delay);
        }

        async function load() {
            if (running || !available || !active() || document.hidden) return;
            running = true;
            let delay = 15000;
            try {
                const url = new URL(endpoint, location.href);
                url.searchParams.set('generation', coverage);
                url.searchParams.set('after', cursor);
                const reply = await fetch(url, requestOptions);
                if (reply.status === 401 || reply.status === 403) {
                    available = false;
                    return;
                }
                if (!reply.ok) throw new Error('Coverage request failed');
                const result = await reply.json();
                if (result.generation !== coverage) {
                    entries.clear();
                    coverage = result.generation;
                }
                for (const row of result.rows) entries.set(row.id, row);
                cursor = result.cursor;
                catalog = result;
                failed = false;
                delay = cursor < result.available_pages ? 300
                    : result.complete ? 2 * 60 * 1000 : result.retry_after * 1000;
            } catch {
                failed = true;
                delay = 60000;
            } finally {
                running = false;
                onUpdate();
                schedule(delay);
            }
        }

        function changed() {
            onFilter();
            schedule(0);
        }

        search.addEventListener('input', changed);
        direction.addEventListener('change', changed);
        order.addEventListener('change', changed);
        document.addEventListener('visibilitychange', () => schedule(0));

        function filter(base) {
            const query = textKey(search.value);
            let result = base;
            if (active() && entries.size) {
                const merged = new Map(entries);
                for (const row of base) merged.set(row.id, row);
                result = [...merged.values()];
            }
            if (query || direction.value !== 'all') {
                result = result.filter(row => {
                    const movement = Math.abs(row.change) < 0.005 ? 'flat' : row.change > 0 ? 'gain' : 'loss';
                    const searchable = textKey([row.name, row.symbol, row.id].join(' '));
                    return (!query || searchable.includes(query)) && (direction.value === 'all' || movement === direction.value);
                });
            }
            if (active()) {
                result = [...result].sort((a, b) => {
                    if (order.value === 'gain') return b.change - a.change || b.weight - a.weight;
                    if (order.value === 'loss') return a.change - b.change || b.weight - a.weight;
                    return b.weight - a.weight;
                });
            }
            return result;
        }

        function showStatus(total, displayed, visible) {
            note.hidden = !visible;
            if (!visible) return;
            const count = `${format.format(displayed)} از ${format.format(total)} نماد منطبق روی نقشه`;
            if (!catalog?.complete) {
                note.textContent = `${count} · ${failed ? 'دریافت بخش بعدی فعلاً ممکن نیست؛ تلاش دوباره انجام می‌شود.' : 'فیلتر روی داده‌های دریافت‌شده اعمال شده و نمادهای بیشتری بارگیری می‌شوند.'}`;
                return;
            }
            const captured = catalog.fetched ? ` · بارگیری فهرست بازار: ${dateTime.format(catalog.fetched * 1000)}` : '';
            const loading = cursor < catalog.available_pages ? ' · در حال دریافت بقیهٔ نمادها' : '';
            note.textContent = count + captured + loading;
        }

        return { filter, refresh: () => schedule(0), showStatus, active };
    }

    function canvasMap(rows, width, height, selected, onSelect) {
        const canvas = document.createElement('canvas');
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        canvas.className = 'live-map-coverage-canvas';
        canvas.width = Math.max(1, Math.round(width * ratio));
        canvas.height = Math.max(1, Math.round(height * ratio));
        canvas.setAttribute('role', 'group');
        canvas.setAttribute('aria-label', 'نقشهٔ حرارتی گسترده. برای انتخاب نماد از کلیدهای جهت یا جست‌وجو استفاده کنید.');
        canvas.tabIndex = 0;
        const context = canvas.getContext('2d');
        if (!context || rows.length === 0) return canvas;
        context.scale(ratio, ratio);
        const sums = [0];
        for (const row of rows) sums.push(sums.at(-1) + Math.pow(row.weight, .35));
        const colors = { gain: '#12684d', loss: '#952e49', flat: '#465877' };

        function split(from, to, x, y, w, h) {
            if (to - from === 1) return { index: from, x, y, w, h };
            const total = sums[to] - sums[from];
            const midpoint = sums[from] + total / 2;
            let low = from + 1;
            let high = to - 1;
            while (low < high) {
                const mid = (low + high) >>> 1;
                if (sums[mid] < midpoint) low = mid + 1;
                else high = mid;
            }
            if (low > from + 1 && midpoint - sums[low - 1] < sums[low] - midpoint) low--;
            const share = (sums[low] - sums[from]) / total;
            if (w >= h) {
                const leftWidth = w * share;
                return { axis: 'x', cut: x + leftWidth, first: split(from, low, x, y, leftWidth, h),
                    second: split(low, to, x + leftWidth, y, w - leftWidth, h) };
            }
            const topHeight = h * share;
            return { axis: 'y', cut: y + topHeight, first: split(from, low, x, y, w, topHeight),
                second: split(low, to, x, y + topHeight, w, h - topHeight) };
        }

        const tree = split(0, rows.length, 0, 0, width, height);
        let index = Math.max(0, rows.findIndex(row => row.link === selected));
        const cells = [];
        function paint(node) {
            if (node.index === undefined) {
                paint(node.first);
                paint(node.second);
                return;
            }
            const { x, y, w, h } = node;
            cells[node.index] = node;
            const row = rows[node.index];
            context.fillStyle = colors[Math.abs(row.change) < .005 ? 'flat' : row.change > 0 ? 'gain' : 'loss'];
            context.fillRect(x, y, w, h);
            if (w >= 8 && h >= 8) {
                context.strokeStyle = '#ffffff30';
                context.lineWidth = 0.55;
                context.strokeRect(x + .25, y + .25, w - .5, h - .5);
            }
            if (w >= 24 && h >= 14) {
                context.fillStyle = '#fff';
                context.font = w >= 45 && h >= 20 ? '700 12px sans-serif' : '9px sans-serif';
                context.textAlign = 'center';
                context.textBaseline = 'middle';
                context.fillText(row.symbol.slice(0, 16), x + w / 2, y + h / 2, w - 4);
            }
        }
        function render() {
            paint(tree);
            const { x, y, w, h } = cells[index];
            context.strokeStyle = '#fff';
            context.lineWidth = 1.5;
            context.strokeRect(x, y, w, h);
        }
        function choose(next) {
            index = next;
            onSelect(rows[index]);
            render();
        }
        function hit(event) {
            const rect = canvas.getBoundingClientRect();
            const x = (event.clientX - rect.left) * width / rect.width;
            const y = (event.clientY - rect.top) * height / rect.height;
            let leaf = tree;
            while (leaf.index === undefined) leaf = (leaf.axis === 'x' ? x : y) < leaf.cut ? leaf.first : leaf.second;
            return leaf.index;
        }
        canvas.addEventListener('click', event => choose(hit(event)));
        canvas.addEventListener('pointermove', event => {
            const row = rows[hit(event)];
            canvas.title = `${row.name} · ${row.symbol}`;
        });
        canvas.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Enter', ' '].includes(event.key)) return;
            event.preventDefault();
            const delta = ['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1
                : ['ArrowRight', 'ArrowDown'].includes(event.key) ? 1 : 0;
            choose(Math.max(0, Math.min(rows.length - 1, index + delta)));
        });
        render();
        return canvas;
    }

    window.EarnixCryptoCoverage = { create, canvasMap };
})();
