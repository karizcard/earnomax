(() => {
    const ui = window.earnixSupportUi;
    const root = document.getElementById('earnix-support-admin');
    if (!ui || !root) return;
    const by = selector => root.querySelector(selector);
    const filters = by('[data-filters]');
    const ticketDialog = by('[data-ticket-dialog]');
    const templateDialog = by('[data-templates-dialog]');
    const settings = by('[data-ticket-settings]');
    const reply = by('[data-reply]');
    const templateForm = by('[data-template-form]');
    const queueNotice = by('[data-queue-status]');
    const threadNotice = by('[data-thread-status]');
    const templatesNotice = by('[data-template-status]');
    const timeline = by('[data-thread-messages]');
    const presence = by('[data-presence]');
    const config = ui.config;
    const field = (form, name) => form.elements.namedItem(name);
    const date = value => value ? ui.date.format(new Date(value)) : '—';

    let agents = [], templates = [], tickets = [], activeFilters = {}, page = 1;
    let opened, shownRevision = -1, revision = -1, historic = [], before, queueRun = 0, threadRun = 0;
    let online = false, dirty = false, threadBusy = false, queueBusy = false;
    const deleting = new Set();
    const request = (op, fields = {}, files = []) => ui.request('staff', {op, nonce: config.staffNonce, ...fields}, files);

    function refill(select, options, preferred = select.value) {
        select.replaceChildren(...options.map(([label, value]) => new Option(label, String(value))));
        if ([...select.options].some(option => option.value === String(preferred))) select.value = String(preferred);
    }

    function showBadge(badge) {
        if (!badge) return;
        ui.badge?.(badge);
        by('[data-unread]').textContent = ui.number.format(badge.unread) + ' خوانده‌نشده';
    }

    function queueRows(data) {
        tickets = data.tickets;
        by('[data-rows]').replaceChildren();
        tickets.forEach(ticket => {
            const row = ui.node('tr');
            if (ticket.unread) row.dataset.unread = 'true';
            const values = [
                ticket.number, ticket.name || '—', ticket.mobile || '—', ticket.member ? 'عضو' : 'مهمان',
                ticket.subject, config.statuses[ticket.status], config.priorities[ticket.priority],
                ticket.assigneeName || 'تعیین‌نشده', date(ticket.created), date(ticket.lastMessage)
            ];
            values.forEach((value, index) => {
                const cell = ui.node('td');
                const text = ui.node('bdi', value, [5, 6].includes(index) ? 'esa-chip' : undefined);
                if (index === 0 || index === 2) text.dir = 'ltr';
                if (index === 5) text.dataset.status = ticket.status;
                if (index === 6) text.dataset.priority = ticket.priority;
                cell.append(text);
                if (index === 4) {
                    cell.className = 'esa-subject';
                    if (ticket.topic) cell.append(ui.node('small', ticket.topic, 'esa-topic'));
                }
                row.append(cell);
            });
            const operation = ui.node('td');
            const actions = ui.node('div', undefined, 'esa-row-actions');
            const open = ui.button('مشاهده گفتگو', {'aria-label': 'مشاهده گفتگو ' + ticket.number});
            const remove = ui.button('حذف تیکت', {class: 'esa-delete', 'aria-label': 'حذف تیکت ' + ticket.number});
            open.addEventListener('click', () => openThread(ticket.id));
            remove.disabled = deleting.has(ticket.id);
            remove.addEventListener('click', () => deleteTicket(ticket, remove));
            actions.append(open, remove);
            operation.append(actions);
            row.append(operation);
            by('[data-rows]').append(row);
        });
        for (const [status, count] of Object.entries(data.counts)) {
            by('[data-count="' + status + '"]').textContent = ui.number.format(count);
        }
        const seconds = data.average;
        by('[data-average]').textContent = seconds === null ? '—' : seconds >= 3600
            ? ui.number.format(Math.round(seconds / 360) / 10) + ' ساعت'
            : seconds >= 60 ? ui.number.format(Math.round(seconds / 60)) + ' دقیقه' : ui.number.format(seconds) + ' ثانیه';
        by('[data-empty]').hidden = tickets.length > 0;
        by('[data-table]').hidden = !tickets.length;
        by('[data-pages]').hidden = !tickets.length;
        by('[data-prev]').disabled = data.page <= 1;
        by('[data-next]').disabled = data.page >= data.pages;
        by('[data-page]').textContent = 'صفحهٔ ' + ui.number.format(data.page) + ' از ' + ui.number.format(data.pages);
        agents = data.agents;
        refill(field(filters, 'assignee'), [['همه', ''], ['تعیین‌نشده', 'unassigned'], ...agents.map(agent => [agent.name, agent.id])]);
        setTemplates(data.templates);
        showBadge(data.badge);
    }

    async function loadQueue(nextPage = page, apply = false, quiet = false) {
        if (quiet && queueBusy) return;
        const run = ++queueRun;
        queueBusy = true;
        const selected = apply ? Object.fromEntries(new FormData(filters)) : activeFilters;
        if (!quiet) ui.status(queueNotice, 'در حال دریافت تیکت‌ها…');
        try {
            const data = await request('queue', {...selected, page: nextPage});
            if (run !== queueRun) return;
            activeFilters = selected;
            const resetScroll = apply || page !== data.page;
            page = data.page;
            queueRows(data);
            if (resetScroll) by('[data-table]').scrollTop = 0;
            ui.status(queueNotice);
            return true;
        } catch (error) {
            if (run === queueRun) ui.status(queueNotice, error.message, true);
        } finally { if (run === queueRun) queueBusy = false; }
    }

    async function deleteTicket(ticket, button) {
        if (deleting.has(ticket.id) || !window.confirm(
            'تیکت ' + ticket.number + ' همراه با پیام‌ها، یادداشت‌ها و پیوست‌هایش برای همیشه حذف شود؟'
        )) return;
        deleting.add(ticket.id);
        button.disabled = true;
        let failure;
        try {
            await request('deleteTicket', {ticket: ticket.id, revision: ticket.revision});
        } catch (error) {
            failure = error;
        } finally {
            deleting.delete(ticket.id);
            button.disabled = false;
        }
        if (failure) {
            if ([404, 409].includes(failure.status)) await loadQueue(page);
            ui.status(queueNotice, failure.message, true);
        } else if (await loadQueue(page)) {
            ui.status(queueNotice, 'تیکت ' + ticket.number + ' حذف شد.');
        }
    }

    function download(entry) {
        ui.download('staff', {op: 'file', nonce: config.staffNonce, ticket: opened, message: entry.id}, entry.file)
            .catch(error => ui.status(threadNotice, error.message, true));
    }

    function showThread(data, older = false) {
        if (!data?.ticket || data.ticket.id !== opened) return;
        const ticket = data.ticket;
        if (!older && ticket.revision < shownRevision) return;
        if (older) {
            const oldHeight = timeline.scrollHeight;
            historic = [...new Map([...data.messages, ...historic].map(message => [message.id, message])).values()];
            timeline.prepend(...data.messages.map(message => ui.message(message, download, false, true)));
            timeline.scrollTop += timeline.scrollHeight - oldHeight;
            before = data.before;
        } else if (shownRevision !== ticket.revision || shownRevision === -1) {
            const atEnd = timeline.scrollHeight - timeline.scrollTop - timeline.clientHeight < 60;
            const earliest = data.messages[0]?.id || 0;
            historic = [...new Map([...historic.filter(message => message.id < earliest), ...data.messages]
                .map(message => [message.id, message])).values()];
            timeline.replaceChildren(...historic.map(message => ui.message(message, download, false, true)));
            if (atEnd) timeline.scrollTop = timeline.scrollHeight;
            if (historic.length === data.messages.length) before = data.before;
            by('[data-ticket-title]').textContent = (ticket.subject || 'گفتگو') + ' · ' + ticket.number;
            by('[data-ticket-meta]').textContent = [ticket.topic, ticket.name, ticket.mobile, ticket.member ? 'عضو' : 'مهمان',
                ticket.channel === 'live' ? 'گفتگوی زنده' : 'تیکت', config.reasons[ticket.reason]].filter(Boolean).join(' · ');
            by('[data-summary]').textContent = ticket.summary;
            if (!dirty) {
                field(settings, 'status').value = ticket.status;
                field(settings, 'priority').value = ticket.priority;
                refill(field(settings, 'assignee'), [['تعیین‌نشده', 0], ...agents.map(agent => [agent.name, agent.id])], ticket.assignee);
                revision = ticket.revision;
            }
            reply.querySelector('[value="public"]').disabled = ticket.status === 'closed';
            shownRevision = ticket.revision;
        }
        by('[data-older]').hidden = !before;
        showBadge(data.badge);
    }

    async function pollThread(older = false, quiet = false) {
        if (!opened || threadBusy) return;
        const run = ++threadRun;
        try {
            const data = await request('thread', {ticket: opened, before: older ? before : 0});
            if (run !== threadRun) return;
            showThread(data, older);
            if (!quiet) ui.status(threadNotice);
        } catch (error) {
            if (run === threadRun) {
                if (error.status === 404) revision = -1;
                ui.status(threadNotice, error.message, true);
            }
        }
    }

    function openThread(id) {
        opened = id;
        shownRevision = -1;
        revision = -1;
        historic = [];
        before = null;
        dirty = false;
        threadBusy = false;
        timeline.replaceChildren();
        reply.reset();
        by('[data-ticket-title]').textContent = 'گفتگو';
        by('[data-ticket-meta]').textContent = '';
        by('[data-summary]').textContent = '';
        by('[data-older]').hidden = true;
        ui.status(threadNotice, 'در حال بارگذاری گفتگو…');
        ticketDialog.showModal();
        pollThread();
    }

    async function writeThread(op, fields, files = []) {
        if (threadBusy || revision < 0) return false;
        threadBusy = true;
        const run = ++threadRun;
        try {
            const result = await request(op, {ticket: opened, ...fields}, files);
            if (run !== threadRun) return false;
            if (op === 'update') dirty = false;
            showThread(result);
            ui.status(threadNotice);
            loadQueue(page, false, true);
            return true;
        } catch (error) {
            if (run === threadRun) {
                ui.status(threadNotice, error.message, true);
                if (error.status === 409 && op === 'update') {
                    dirty = false;
                    shownRevision = -1;
                    threadBusy = false;
                    pollThread(false, true);
                }
            }
            return false;
        } finally { if (run === threadRun) threadBusy = false; }
    }

    function setTemplates(collection) {
        templates = collection;
        refill(by('[data-insert-template]'), [['انتخاب کنید', ''], ...templates.map(template => [template.title, template.id])]);
        const list = by('[data-templates]');
        list.replaceChildren();
        if (!templates.length) list.append(ui.node('li', 'هنوز پاسخ آماده‌ای ثبت نشده است.'));
        templates.forEach(template => {
            const item = ui.node('li');
            const edit = ui.button(template.title);
            const remove = ui.button('حذف', {'aria-label': 'حذف ' + template.title});
            edit.addEventListener('click', () => {
                field(templateForm, 'template').value = template.id;
                field(templateForm, 'title').value = template.title;
                field(templateForm, 'message').value = template.body;
                field(templateForm, 'title').focus();
            });
            remove.addEventListener('click', async () => {
                if (!window.confirm('این پاسخ آماده حذف شود؟')) return;
                try {
                    setTemplates((await request('deleteTemplate', {template: template.id})).templates);
                    templateForm.reset();
                    ui.status(templatesNotice);
                } catch (error) { ui.status(templatesNotice, error.message, true); }
            });
            item.append(edit, remove);
            list.append(item);
        });
    }

    function theme(dark) {
        root.dataset.theme = dark ? 'dark' : 'light';
        by('[data-theme]').setAttribute('aria-pressed', String(dark));
        by('[data-theme]').textContent = dark ? 'حالت روشن' : 'حالت تاریک';
    }

    async function heartbeat(next = online) {
        const data = await request('presence', {online: next});
        online = data.online;
        presence.textContent = online ? 'آنلاین · آفلاین شوید' : 'آفلاین · آنلاین شوید';
        presence.setAttribute('aria-pressed', String(online));
    }

    filters.addEventListener('submit', event => { event.preventDefault(); loadQueue(1, true); });
    filters.addEventListener('reset', () => setTimeout(() => loadQueue(1, true), 0));
    by('[data-prev]').addEventListener('click', () => loadQueue(page - 1));
    by('[data-next]').addEventListener('click', () => loadQueue(page + 1));
    root.querySelectorAll('[data-close]').forEach(button =>
        button.addEventListener('click', () => button.closest('dialog').close()));
    ticketDialog.addEventListener('close', () => { opened = 0; threadRun++; threadBusy = false; loadQueue(page, false, true); });

    settings.addEventListener('change', () => { dirty = true; });
    settings.addEventListener('submit', event => {
        event.preventDefault();
        writeThread('update', {...Object.fromEntries(new FormData(settings)), revision});
    });
    reply.addEventListener('submit', async event => {
        event.preventDefault();
        const input = field(reply, 'message');
        const upload = field(reply, 'files');
        const message = input.value.trim();
        const files = Array.from(upload.files);
        if (!message && !files.length) return;
        if (await writeThread('reply', {message, key: ui.key(), internal: event.submitter?.value === 'internal'}, files)) reply.reset();
    });
    by('[data-older]').addEventListener('click', () => pollThread(true));
    by('[data-templates-open]').addEventListener('click', () => templateDialog.showModal());
    by('[data-insert-template]').addEventListener('change', event => {
        const template = templates.find(entry => String(entry.id) === event.target.value);
        const text = field(reply, 'message');
        if (template) {
            text.value = text.value ? text.value + '\n' + template.body : template.body;
            text.focus();
        }
        event.target.value = '';
    });
    templateForm.addEventListener('submit', async event => {
        event.preventDefault();
        try {
            setTemplates((await request('saveTemplate', Object.fromEntries(new FormData(templateForm)))).templates);
            templateForm.reset();
            ui.status(templatesNotice);
        } catch (error) { ui.status(templatesNotice, error.message, true); }
    });
    by('[data-theme]').addEventListener('click', () => {
        const dark = root.dataset.theme !== 'dark';
        theme(dark);
        try { localStorage.setItem('earnix-support-theme', dark ? 'dark' : 'light'); } catch {}
    });
    presence.addEventListener('click', () => {
        presence.disabled = true;
        heartbeat(!online).catch(error => ui.status(queueNotice, error.message, true))
            .finally(() => { presence.disabled = false; });
    });
    try { theme((localStorage.getItem('earnix-support-theme') || localStorage.getItem('earnix-click-admin-theme')) === 'dark'); } catch {}
    loadQueue(1, true);
    setInterval(() => { if (!document.hidden && !ticketDialog.open) loadQueue(page, false, true); }, 12000);
    setInterval(() => { if (!document.hidden && ticketDialog.open) pollThread(false, true); }, 4500);
    setInterval(() => {
        if (online && !presence.disabled && !document.hidden) heartbeat().catch(() => {});
    }, 20000);
})();
