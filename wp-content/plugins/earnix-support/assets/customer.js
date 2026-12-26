(() => {
    const ui = window.earnixSupportUi;
    if (!ui) return;
    let session = null;
    let bootstrap;
    let original = [];
    const siteKey = document.querySelector('[data-chatics-welcome]')?.dataset.chaticsWelcome || '/';
    try {
        const old = JSON.parse(sessionStorage.getItem('earnix-chat-history:' + siteKey));
        if (Array.isArray(old?.messages)) {
            original = old.messages.slice(-100).map(entry => ({
                text: typeof entry?.text === 'string' ? entry.text.slice(0, 2000) : '',
                visitor: entry?.visitor === true
            }));
        }
    } catch {}

    async function boot() {
        if (!session) {
            bootstrap ??= ui.request('customer', {op: 'boot'}).then(result => session = result)
                .finally(() => { bootstrap = null; });
            await bootstrap;
        }
        return session;
    }

    async function call(op, fields = {}, files = []) {
        const current = await boot();
        return ui.request('customer', {op, nonce: current.nonce, ...fields}, files);
    }

    const labels = ui.config.statuses;
    const type = ticket => ticket.channel === 'live' ? 'گفتگوی زنده' : 'تیکت';
    function tracking(ticket) {
        return [ticket.number, type(ticket), ticket.topic, labels[ticket.status]].filter(Boolean).join(' · ');
    }

    function field(form, name) {
        return form.elements.namedItem(name);
    }

    function renderList(target, tickets, onSelect) {
        target.replaceChildren();
        if (!tickets.length) target.append(ui.node('li', 'هنوز گفتگویی برای پیگیری وجود ندارد.'));
        for (const ticket of tickets) {
            const row = ui.node('li');
            const open = ui.button(ticket.subject || 'گفتگوی پشتیبانی');
            open.append(ui.node('small', tracking(ticket)));
            open.addEventListener('click', () => onSelect(ticket.id));
            row.append(open);
            target.append(row);
        }
    }

    function makeBridge(content, form) {
        const toolbar = ui.node('div', undefined, 'es-bridge es-toolbar');
        const start = ui.button('گفتگو با پشتیبان', {class: 'es-primary'});
        const listButton = ui.button('گفتگوهای من');
        const fresh = ui.button('گفتگوی تازه', {hidden: ''});
        const older = ui.button('پیام‌های قدیمی‌تر', {hidden: ''});
        const number = ui.node('b', undefined, 'es-ticket-number');
        toolbar.append(start, listButton, fresh, older, number);
        content.prepend(toolbar);
        const listPanel = ui.node('section', undefined, 'es-customer-list es-bridge');
        listPanel.hidden = true;
        const list = ui.node('ul');
        const pagination = ui.node('div', undefined, 'es-toolbar');
        const previous = ui.button('قبلی');
        const next = ui.button('بعدی');
        const pageLabel = ui.node('span');
        pagination.hidden = true;
        pagination.append(previous, pageLabel, next);
        listPanel.append(list, pagination);
        toolbar.after(listPanel);
        const template = document.querySelector('[data-es-widget] [data-profile]');
        const profile = template.cloneNode(true);
        profile.classList.add('es-bridge');
        form.after(profile);
        const login = document.querySelector('[data-es-widget] [data-login]').cloneNode(true);
        login.classList.add('es-bridge');
        toolbar.after(login);
        const feedback = ui.button('مشکلم حل نشد', {class: 'es-feedback', hidden: ''});
        form.before(feedback);
        const hosted = form.querySelector('[data-chatics-hosted]');
        if (hosted) hosted.hidden = true;
        return {host: content.closest('#chatics-frame-wrapper'), start, listButton, fresh, older, number, feedback,
            listPanel, list, pagination, previous, next, pageLabel, profile, form, login,
            messages: content.querySelector('[data-chatics-messages]'), status: form.querySelector('[data-chatics-status]'),
            native: true, live: () => !content.hidden && !content.closest('#chatics-frame-wrapper')?.inert};
    }

    function standalone(panel) {
        const get = selector => panel.querySelector(selector);
        const fresh = ui.button('گفتگوی تازه', {hidden: ''});
        get('[data-start]').after(fresh);
        return {host: panel, start: get('[data-start]'), listButton: get('[data-list-button]'), fresh,
            number: get('[data-number]'), older: get('[data-older]'), profile: get('[data-profile]'), login: get('[data-login]'),
            messages: get('[data-messages]'), form: get('[data-compose]'), thread: get('[data-thread]'),
            list: get('[data-list]'), listPanel: get('[data-list-panel]'), status: get('[data-status]'),
            pagination: get('[data-list-pages]'), previous: get('[data-prev]'), next: get('[data-next]'), pageLabel: get('[data-page]'),
            live: () => panel.closest('dialog')?.open ?? true};
    }

    function attach(parts) {
        const {native, messages, form, profile, login, status, start, list, listPanel} = parts;
        const input = field(form, 'message');
        const upload = field(form, 'files') || form.querySelector('[data-chatics-files]');
        const existing = ui.button('مشاهدهٔ تیکت موجود');
        const conflictActions = ui.node('div', undefined, 'es-conflict-actions' + (native ? ' es-bridge' : ''));
        conflictActions.hidden = true;
        conflictActions.append(existing);
        profile.before(conflictActions);
        let ticket, entries = [], before, revision = -1, lastAnswer, page = 1, busy = false, opened = false, turn = 0;
        let latestPoll = 0, member = false;
        form.hidden = start.hidden = true;
        if (parts.listButton) parts.listButton.hidden = true;

        const visibleStatus = (message, error, loading = false) => {
            conflictActions.hidden = true;
            status.toggleAttribute('data-loading', loading);
            ui.status(status, message, error);
            if (parts.externalStatus) {
                const showOutsideForm = form.hidden && !!message;
                parts.externalStatus.toggleAttribute('data-loading', showOutsideForm && loading);
                ui.status(parts.externalStatus, showOutsideForm ? message : '', error);
            }
        };

        function applyProfileAvatar(current) {
            if (!native) return;
            messages.removeAttribute('data-es-profile-avatar');
            messages.style.removeProperty('--es-profile-avatar');
            if (!current?.avatarUrl) return;

            const image = new Image();
            image.addEventListener('load', () => {
                if (session !== current) return;
                messages.style.setProperty('--es-profile-avatar', `url(${JSON.stringify(image.src)})`);
                messages.setAttribute('data-es-profile-avatar', '');
            }, {once: true});
            image.src = current.avatarUrl;
        }

        function download(entry) {
            boot().then(current => ui.download('customer', {
                op: 'file', nonce: current.nonce, ticket: ticket.id, message: entry.id
            }, entry.file)).catch(error => visibleStatus(error.message, true));
        }

        function paint(options = {}) {
            if (!ticket) return;
            const {keepPosition = false} = options;
            const atEnd = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 55;
            const oldHeight = messages.scrollHeight;
            messages.replaceChildren(...entries.map(entry => ui.message(entry, download, native)));
            if (keepPosition) messages.scrollTop += messages.scrollHeight - oldHeight;
            else if (atEnd || options.force) messages.scrollTop = messages.scrollHeight;
            if (parts.thread) parts.thread.hidden = false;
            parts.number.textContent = ticket.number ? tracking(ticket) : '';
            parts.number.dir = 'auto';
            start.hidden = !member || ticket.status !== 'ai' || ticket.waitingForHandoff;
            parts.fresh.hidden = !member || ticket.status === 'ai';
            parts.older.hidden = !before;
            profile.hidden = !member || !ticket.waitingForHandoff;
            form.hidden = !member || ticket.waitingForHandoff || ticket.status === 'closed' || (!native && ticket.status === 'ai');
            if (parts.feedback) {
                lastAnswer = [...entries].reverse().find(entry => entry.sender === 'ai' && !entry.unsuccessful);
                const lastAi = [...entries].reverse().find(entry => entry.sender === 'ai');
                parts.feedback.hidden = !member || ticket.status !== 'ai' || ticket.waitingForHandoff || lastAnswer?.id !== lastAi?.id || !lastAnswer;
            }
        }

        function accept(data, options = {}) {
            if (!data?.ticket) return;
            if (ticket?.id === data.ticket.id && !options.older && data.revision < revision) return;
            if (options.older) {
                const added = new Map([...data.messages, ...entries].map(entry => [entry.id, entry]));
                entries = [...added.values()];
                before = data.before;
            } else {
                if (ticket?.id === data.ticket.id && !options.force && data.revision === revision) return;
                const latest = new Map(data.messages.map(entry => [entry.id, entry]));
                if (ticket?.id === data.ticket.id && entries.length && data.messages.length) {
                    const earliest = data.messages[0].id;
                    for (const old of entries) if (old.id < earliest) latest.set(old.id, old);
                }
                entries = [...latest.values()].sort((a, b) => a.id - b.id);
                before = entries.length > data.messages.length ? before : data.before;
                ticket = data.ticket;
                revision = data.revision;
            }
            paint({keepPosition: options.older, force: options.force});
        }

        async function listPage(value = 1) {
            try {
                const data = await call('list', {page: value});
                page = data.page;
                renderList(list, data.tickets, id => select(id));
                listPanel.hidden = false;
                parts.pagination.hidden = page === 1 && !data.more;
                parts.previous.disabled = page <= 1;
                parts.next.disabled = !data.more;
                parts.pageLabel.textContent = ui.number.format(page);
            } catch (error) { visibleStatus(error.message, true); }
        }

        async function select(id) {
            const run = ++turn;
            busy = false;
            visibleStatus('در حال دریافت گفتگو…', false, true);
            try {
                const data = await call('thread', {ticket: id});
                if (run !== turn) return;
                if (native) listPanel.hidden = true;
                accept(data, {force: true});
                visibleStatus('');
            } catch (error) { if (run === turn) visibleStatus(error.message, true); }
        }

        async function ensureOpen() {
            if (opened) return;
            opened = true;
            visibleStatus('در حال بررسی حساب…', false, true);
            try {
                const current = await boot();
                member = current.member === true;
                applyProfileAvatar(current);
                login.hidden = member;
                start.hidden = !member;
                form.hidden = !member || !native;
                if (parts.listButton) parts.listButton.hidden = !current.history;
                visibleStatus('');
                if (!ticket && !busy && current.active
                        && (native || current.active.ticket.status !== 'ai' || current.active.ticket.waitingForHandoff)) {
                    accept(current.active, {force: true});
                }
                if (current.history && !native && parts.host.closest('[data-es-account]')) {
                    const requested = Number(new URLSearchParams(location.search).get('ticket'));
                    if (Number.isSafeInteger(requested) && requested > 0) await select(requested);
                    else await listPage();
                }
            } catch (error) {
                opened = false;
                login.hidden = false;
                visibleStatus(error.message, true);
            }
        }

        async function write(op, fields = {}, files = [], interrupt = false) {
            if (!member || (busy && !interrupt)) return false;
            const run = ++turn;
            busy = true;
            const origin = ticket?.id || 0;
            if (!opened) opened = true;
            const withHistory = native && !origin && original.length ? {history: original} : {};
            let message = 'در حال ثبت درخواست…';
            if (op === 'send') {
                const waitingForReply = native && (!ticket || ticket.status === 'ai');
                message = waitingForReply ? 'در حال ارسال پیام و دریافت پاسخ…' : 'در حال ارسال پیام…';
            }
            visibleStatus(message, false, true);
            try {
                const data = await call(op, {ticket: origin, ...withHistory, ...fields}, files);
                if (run !== turn) return false;
                if (data?.ticket) original = [];
                accept(data, {force: true});
                visibleStatus('');
                return true;
            } catch (error) {
                if (run === turn) {
                    if (error.status === 404 && origin) unavailable(origin);
                    else if (error.status === 401) await refreshAccess();
                    else {
                        visibleStatus(error.message, true);
                        if (error.existingTicket) {
                            existing.dataset.ticket = error.existingTicket;
                            conflictActions.hidden = false;
                        }
                    }
                }
                return false;
            } finally {
                if (run === turn) busy = false;
            }
        }

        async function submit(event) {
            event.preventDefault();
            if (native) event.stopImmediatePropagation();
            if (!member || busy) return;
            const text = input.value.trim();
            const files = Array.from(upload?.files || []);
            if (!text && !files.length) return;
            if (await write('send', {message: text, key: ui.key()}, files)) {
                if (input.value.trim() === text) input.value = '';
                if (upload) upload.value = '';
                if (native) {
                    input.dispatchEvent(new Event('input', {bubbles: true}));
                    upload?.dispatchEvent(new Event('change', {bubbles: true}));
                }
            }
        }

        if (native) document.addEventListener('submit', event => {
            if (event.target === form) submit(event);
        }, true);
        else form.addEventListener('submit', submit);
        start.addEventListener('click', () => write('handoff', {}, [], true));
        existing.addEventListener('click', () => select(Number(existing.dataset.ticket)));
        profile.addEventListener('submit', async event => {
            event.preventDefault();
            const formData = Object.fromEntries(new FormData(profile));
            if (await write('handoff', {...formData, complete: true})) {
                profile.reset();
                if (!native) listPage(page);
            }
        });

        function resetThread() {
            turn++;
            busy = false;
            ticket = null;
            before = null;
            revision = -1;
            entries = [];
            messages.replaceChildren();
            parts.number.textContent = '';
            form.hidden = !member || !native;
            if (parts.thread) parts.thread.hidden = true;
            profile.hidden = true;
            profile.reset();
            start.hidden = !member;
            parts.fresh.hidden = true;
            parts.older.hidden = true;
            if (parts.feedback) parts.feedback.hidden = true;
            visibleStatus('');
        }

        async function refreshAccess() {
            member = false;
            session = null;
            applyProfileAvatar(null);
            opened = false;
            listPanel.hidden = true;
            if (parts.listButton) parts.listButton.hidden = true;
            resetThread();
            await ensureOpen();
        }

        function unavailable(id) {
            if (ticket?.id !== id) return;
            resetThread();
            visibleStatus('این گفتگو دیگر در دسترس نیست.', true);
            if (!listPanel.hidden) listPage(page);
        }

        parts.fresh.addEventListener('click', () => {
            resetThread();
            if (native) input.focus();
        });

        parts.older.addEventListener('click', async () => {
            const id = ticket?.id;
            if (!id || !before) return;
            try {
                const older = await call('thread', {ticket: id, before});
                if (ticket?.id === id) accept(older, {older: true});
            } catch (error) { visibleStatus(error.message, true); }
        });

        parts.listButton?.addEventListener('click', () => listPanel.hidden ? listPage() : listPanel.hidden = true);
        parts.previous.addEventListener('click', () => listPage(page - 1));
        parts.next.addEventListener('click', () => listPage(page + 1));
        parts.feedback?.addEventListener('click', () => {
            if (lastAnswer) write('feedback', {message: lastAnswer.id});
        });

        const timer = setInterval(async () => {
            if (document.hidden || !parts.live() || busy || !ticket || ticket.status === 'closed') return;
            if (ticket.status !== 'ai' && ticket.channel === 'ticket' && Date.now() - latestPoll < 11000) return;
            latestPoll = Date.now();
            const id = ticket.id;
            const run = turn;
            try {
                const result = await call('thread', {ticket: id});
                if (run === turn && ticket?.id === id) accept(result);
            } catch (error) {
                if (run === turn && error.status === 404) unavailable(id);
                if (run === turn && (error.status === 401 || error.status === 403)) await refreshAccess();
            }
        }, 4000);
        window.addEventListener('pagehide', event => { if (!event.persisted) clearInterval(timer); }, {once: true});
        return ensureOpen;
    }

    const widget = document.querySelector('[data-es-widget]');
    const launcher = document.querySelector('[data-es-launch]');
    const content = document.querySelector('#chatics-widget [data-chatics-content]');
    const nativeForm = content?.querySelector('[data-chatics-form]');
    if (nativeForm && widget && content.querySelector('[data-chatics-messages]')) {
        const parts = makeBridge(content, nativeForm);
        parts.externalStatus = ui.node('p', undefined, 'es-status es-bridge');
        parts.externalStatus.setAttribute('role', 'status');
        parts.externalStatus.hidden = true;
        parts.profile.before(parts.externalStatus);
        const open = attach(parts);
        const syncPanel = () => {
            if (parts.live()) open();
        };
        // Chatics also restores the open panel from session storage without a click.
        const observer = new MutationObserver(syncPanel);
        observer.observe(parts.host, {attributes: true, attributeFilter: ['inert']});
        syncPanel();
    } else if (widget && launcher) {
        const open = attach(standalone(widget));
        launcher.hidden = false;
        launcher.addEventListener('click', () => { widget.showModal(); open(); });
        widget.querySelector('[data-es-close]').addEventListener('click', () => widget.close());
    }

    const account = document.querySelector('[data-es-account]');
    if (account) attach(standalone(account))();
})();
