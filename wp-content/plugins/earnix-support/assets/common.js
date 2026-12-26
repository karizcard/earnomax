(() => {
    const config = window.earnixSupport;
    if (!config) return;
    const number = new Intl.NumberFormat('fa-IR');
    const date = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        timeZone: 'Asia/Tehran', dateStyle: 'short', timeStyle: 'short'
    });

    function node(tag, label, className) {
        const element = document.createElement(tag);
        if (label !== undefined) element.textContent = label;
        if (className) element.className = className;
        return element;
    }

    function button(label, attrs = {}) {
        const element = node('button', label);
        element.type = 'button';
        Object.entries(attrs).forEach(([key, value]) => element.setAttribute(key, value));
        return element;
    }

    function status(element, message = '', error = false) {
        if (!element) return;
        element.textContent = message;
        element.hidden = !message;
        element.toggleAttribute('data-error', error);
    }

    function key() {
        return Array.from(crypto.getRandomValues(new Uint8Array(16)), digit =>
            digit.toString(16).padStart(2, '0')).join('');
    }

    async function request(scope, data, files = [], binary = false) {
        const body = new FormData();
        body.set('action', 'earnix_support_' + scope);
        body.set('payload', JSON.stringify(data));
        for (const file of files) body.append('files[]', file);
        const response = await fetch(config.endpoint, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store', body
        });
        if (binary && response.ok && response.headers.get('Content-Type')?.includes('application/octet-stream')) {
            return response.blob();
        }
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.success) {
            const error = new Error(result?.data?.message || 'ارتباط با پشتیبانی برقرار نشد.');
            error.status = response.status;
            error.existingTicket = result?.data?.existingTicket;
            throw error;
        }
        return result.data;
    }

    async function download(scope, fields, filename) {
        const blob = await request(scope, fields, [], true);
        if (!(blob instanceof Blob)) throw new Error('پاسخ دانلود معتبر نیست.');
        const href = URL.createObjectURL(blob);
        const link = node('a');
        link.href = href;
        link.download = filename || 'attachment';
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(href), 1000);
    }

    function message(entry, onFile, native = false, staff = false) {
        const labels = { user: staff ? 'کاربر' : 'شما', ai: 'دستیار ارنومکس', agent: entry.author || 'کارشناس ارنومکس', system: 'پشتیبانی ارنومکس' };
        const name = entry.internal ? 'یادداشت داخلی · ' + (entry.author || 'پشتیبان') : labels[entry.sender];
        const row = node('article', undefined, native ? 'chatics-message-row es-chat-row' : 'es-message');
        row.dataset.sender = entry.sender;
        if (entry.internal) row.dataset.internal = 'true';
        if (native) {
            if (entry.sender === 'user') row.classList.add('chatics-message-user');
            const avatar = node('span', name?.[0] || '', 'chatics-message-avatar');
            avatar.setAttribute('aria-hidden', 'true');
            row.append(avatar);
        }
        const content = node('div', undefined, native ? 'chatics-message-body' : undefined);
        content.append(node('b', name, native ? 'chatics-message-sender' : 'es-message-sender'));
        if (entry.created && staff) content.append(node('time', date.format(new Date(entry.created)), 'es-message-time'));
        if (entry.body) {
            const text = node('p', entry.body, native ? 'chatics-message' : 'es-message-text');
            text.dir = 'auto';
            content.append(text);
        }
        if (entry.file) {
            const link = button('دریافت پیوست · ' + entry.file, {class: 'es-file-link'});
            link.addEventListener('click', () => onFile(entry));
            content.append(link);
        }
        if (entry.sources?.length) {
            const list = node('ul', undefined, 'es-sources');
            for (const source of entry.sources) {
                let destination;
                try { destination = new URL(source.url, location.origin); } catch { continue; }
                if (!['http:', 'https:'].includes(destination.protocol)) continue;
                const link = node('a', source.title || 'منبع');
                link.href = destination.href;
                const item = node('li');
                item.append(link);
                list.append(item);
            }
            content.append(list);
        }
        row.append(content);
        return row;
    }

    window.earnixSupportUi = { config, node, button, status, number, date, key, request, download, message };
})();
