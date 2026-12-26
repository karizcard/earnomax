(() => {
    const config = window.earnixNotifications;
    const roots = [...document.querySelectorAll('[data-earnix-notifications]')];
    if (!config || !roots.length) return;

    const number = new Intl.NumberFormat('fa-IR');
    const date = new Intl.DateTimeFormat('fa-IR', { month: 'short', day: 'numeric' });
    const kinds = { review: 'دیدگاه', reply: 'پاسخ', like: 'پسندیدن', support: 'پشتیبانی', account: 'حساب کاربری' };
    const states = [];
    let requestVersion = 0;
    let lastSummary = 0;

    async function request(endpoint, { query, body } = {}) {
        const url = new URL(endpoint, location.href);
        for (const [key, value] of Object.entries(query || {})) url.searchParams.set(key, value);
        const headers = { 'X-WP-Nonce': config.nonce };
        if (body) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            method: body ? 'POST' : 'GET',
            headers,
            body: body ? JSON.stringify(body) : undefined,
            signal: AbortSignal.timeout(8000)
        });
        if (!response.ok) throw new Error('notification_request');
        return response.json();
    }

    function paintBadge(value, version) {
        if (version !== requestVersion) return;
        const label = number.format(Math.min(value, 99)) + (value > 99 ? '+' : '');
        for (const { button, badge, mark } of states) {
            badge.hidden = !value;
            badge.textContent = value ? label : '';
            button.setAttribute('aria-label', value ? `اعلان‌ها، ${label} خوانده‌نشده` : 'اعلان‌ها');
            mark.hidden = !value;
        }
    }

    function summary() {
        if (document.hidden || Date.now() - lastSummary < 15000) return;
        lastSummary = Date.now();
        const version = ++requestVersion;
        request(config.inbox, { query: { summary: 1 } }).then(data => paintBadge(data.unread, version), () => {});
    }

    function el(tag, className, text = '') {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;
        return node;
    }

    function connect(root) {
        const button = root.querySelector('.earnix-notifications-trigger');
        const badge = root.querySelector('[data-inbox-badge]');
        const panel = root.querySelector('.earnix-notifications-panel');
        const list = root.querySelector('[data-inbox-list]');
        const status = root.querySelector('[data-inbox-status]');
        const more = root.querySelector('[data-inbox-more]');
        const mark = root.querySelector('[data-inbox-mark-all]');
        let before = null;
        let newest = 0;
        let loading = false;
        let marking = false;

        function showStatus(text) {
            status.textContent = text;
            status.hidden = !text;
        }

        function position() {
            const target = button.getBoundingClientRect();
            const width = document.documentElement.clientWidth;
            const panelWidth = Math.min(355, width - 20);
            const left = Math.min(width - panelWidth - 10, Math.max(10, target.right - panelWidth));
            const top = Math.max(10, target.bottom + 8);
            panel.style.setProperty('--earnix-inbox-left', `${left}px`);
            panel.style.setProperty('--earnix-inbox-top', `${top}px`);
            panel.style.setProperty('--earnix-inbox-height', `${Math.max(100, innerHeight - top - 10)}px`);
        }

        function render(item) {
            const row = el('li', `earnix-notifications-row${item.is_read ? '' : ' is-unread'}`);
            row.dataset.id = item.id;
            const action = el(item.url ? 'a' : 'button', 'earnix-notifications-item');
            if (item.url) action.href = item.url;
            else action.type = 'button';
            const timestamp = new Date(item.created_at);
            const time = el('time', '', Number.isNaN(timestamp.getTime()) ? '' : date.format(timestamp));
            if (time.textContent) time.dateTime = item.created_at;
            const description = [kinds[item.kind], item.body].filter(Boolean).join(' · ');
            action.append(el('strong', '', item.title), time, el('small', '', description));
            if (!item.is_read) {
                const state = el('span', 'earnix-notifications-sr', 'خوانده‌نشده');
                action.append(state);
            }
            row.append(action);
            return row;
        }

        function markRow(row) {
            row.classList.remove('is-unread');
            row.querySelector('.earnix-notifications-sr')?.remove();
        }

        async function load(append = false) {
            if (loading || marking) return;
            loading = true;
            more.disabled = true;
            mark.disabled = true;
            const version = ++requestVersion;
            if (!append && !list.children.length) showStatus('در حال دریافت اعلان‌ها…');
            try {
                const data = await request(config.inbox, { query: append && before ? { before } : {} });
                paintBadge(data.unread, version);
                if (!append) {
                    list.replaceChildren();
                    newest = data.items[0]?.id || 0;
                }
                list.append(...data.items.map(render));
                before = data.next;
                more.textContent = 'نمایش اعلان‌های قدیمی‌تر';
                more.hidden = !before;
                showStatus(list.children.length ? '' : 'هنوز اعلانی برای شما وجود ندارد.');
            } catch {
                showStatus('دریافت اعلان‌ها ممکن نشد. دوباره تلاش کنید.');
                if (!append && !list.children.length) {
                    more.textContent = 'تلاش دوباره';
                    more.hidden = false;
                }
            } finally {
                loading = false;
                more.disabled = false;
                mark.disabled = false;
            }
        }

        async function read(body) {
            const data = await request(config.read, { body });
            paintBadge(data.unread, ++requestVersion);
        }

        list.addEventListener('click', async event => {
            const action = event.target.closest('.earnix-notifications-item');
            const row = action?.closest('.is-unread');
            if (!row || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (row.dataset.busy) return;
            row.dataset.busy = 'true';
            try {
                await read({ id: Number(row.dataset.id) });
                markRow(row);
            } catch {
                if (!action.href) showStatus('وضعیت اعلان ذخیره نشد. دوباره تلاش کنید.');
            } finally {
                delete row.dataset.busy;
                if (action.href) location.assign(action.href);
            }
        });

        mark.addEventListener('click', async () => {
            if (!newest || marking || loading) return;
            marking = mark.disabled = true;
            try {
                await read({ through: newest });
                for (const row of list.children) markRow(row);
            } catch {
                showStatus('وضعیت اعلان‌ها ذخیره نشد. دوباره تلاش کنید.');
            } finally {
                marking = mark.disabled = false;
            }
        });

        more.addEventListener('click', () => {
            more.textContent = 'نمایش اعلان‌های قدیمی‌تر';
            load(Boolean(before));
        });
        panel.addEventListener('beforetoggle', event => {
            if (event.newState === 'open') position();
        });
        panel.addEventListener('toggle', event => {
            if (event.newState === 'open') load();
        });
        return { button, badge, mark, panel, position, load };
    }

    states.push(...roots.map(connect));
    let frame = 0;
    function reposition() {
        if (frame) return;
        frame = requestAnimationFrame(() => {
            frame = 0;
            for (const state of states) if (state.panel.matches(':popover-open')) state.position();
        });
    }

    summary();
    document.addEventListener('visibilitychange', summary);
    window.addEventListener('focus', summary);
    window.addEventListener('resize', reposition);
    window.addEventListener('scroll', reposition, { passive: true });
    window.setInterval(() => {
        if (document.hidden) return;
        const active = states.find(state => state.panel.matches(':popover-open'));
        if (active && !active.panel.querySelector(':focus') && active.panel.querySelector('.earnix-notifications-scroll').scrollTop === 0) {
            active.load();
        } else {
            summary();
        }
    }, 90000);
})();
