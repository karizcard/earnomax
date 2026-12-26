(() => {
    const config = window.earnixClickConfig;
    const dialog = document.getElementById('earnix-click-dialog');
    if (!config || !dialog || typeof dialog.showModal !== 'function') return;

    const form = dialog.querySelector('form');
    const guestFields = form.querySelector('[data-fields]');
    const status = form.querySelector('[data-status]');
    if (!guestFields || !status) return;
    const mobile = form.elements.namedItem('mobile');
    const personName = form.elements.namedItem('person_name');
    const skipButton = dialog.querySelector('[data-skip]');
    const tabStorageKey = 'earnix-click-tab';
    const tab = tabScope();
    const action = new FormData();
    action.set('action', 'earnix_click_context');
    action.set('tab', tab);
    let context;
    let pending;
    let activeClick;

    function randomKey() {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    }

    function tabScope() {
        const fresh = randomKey();
        try {
            const saved = sessionStorage.getItem(tabStorageKey);
            if (saved && /^[0-9a-f]{32}$/.test(saved)) return saved;
            sessionStorage.setItem(tabStorageKey, fresh);
        } catch {
            // Without browser storage, keep the scope only for the current page.
        }
        return fresh;
    }

    async function post(fields, keepalive = false) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(config.ajax, {
                method: 'POST', body: fields, credentials: 'same-origin', cache: 'no-store', keepalive, signal: controller.signal
            });
            return await response.json();
        } catch {
            return null;
        } finally {
            clearTimeout(timer);
        }
    }

    function prepare() {
        if (!pending) {
            pending = post(action).then(result => {
                context = result?.success ? result.data : null;
                return context;
            }).finally(() => {
                pending = null;
            });
        }
        return pending;
    }

    function send(link, intent, name = '', phone = '') {
        try {
            const fields = new FormData();
            Object.entries({
                action: 'earnix_click_record', event: randomKey(), intent, name, mobile: phone, tab,
                nonce: context.nonce,
                category: link.dataset.earnixCategory, item: link.dataset.earnixItem
            }).forEach(([key, value]) => fields.set(key, value));

            if (intent !== 'submit' && navigator.sendBeacon?.(config.ajax, fields)) return;
            return post(fields, true);
        } catch {
            // The institution link still opens if recording is unavailable.
        }
    }

    function showStatus(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    async function handleClick(event) {
        if (event.defaultPrevented || (event.type === 'auxclick' ? event.button !== 1 : event.button !== 0)) return;
        const link = event.target.closest('a[data-earnix-category][data-earnix-item]');
        if (!link || link.dataset.earnixCategory !== config.category || !link.dataset.earnixItem) return;
        if (!['http:', 'https:'].includes(link.protocol)) return;

        if (context && !context.showForm) {
            send(link, 'visit');
            return;
        }

        event.preventDefault();
        if (dialog.open) return;
        const click = {link};
        activeClick = click;
        if (!context) {
            guestFields.hidden = true;
            showStatus('در حال بررسی نشست مرورگر…');
            dialog.showModal();
            await prepare();
            if (!dialog.open || activeClick !== click) return;
        }
        if (context?.showForm) {
            guestFields.hidden = false;
            showStatus('');
            skipButton.hidden = !context.allowSkip;
            if (!dialog.open) dialog.showModal();
            personName.focus();
        } else {
            if (context) send(link, 'visit');
            dialog.close();
            location.assign(link.href);
        }
    }

    async function continueToSite(intent, name = '', phone = '') {
        const click = activeClick;
        if (!click || guestFields.disabled) return;
        if (intent === 'submit') {
            guestFields.disabled = true;
            showStatus('در حال ثبت و انتقال به سایت مؤسسه…');
            const response = await send(click.link, intent, name, phone);
            if (context && response?.success && response.data?.recorded) context.showForm = false;
            if (!dialog.open || activeClick !== click) return;
        } else {
            send(click.link, intent);
        }
        dialog.close();
        location.assign(click.link.href);
    }

    function normalizePhone(value) {
        return value.replace(/[۰-۹]/g, digit => String(digit.charCodeAt(0) - 1776))
            .replace(/[٠-٩]/g, digit => String(digit.charCodeAt(0) - 1632))
            .replace(/[\s\p{Cf}\p{Pd}]+/gu, '')
            .replace(/^(?:\+98|0098|98)(?=9)/, '0');
    }

    document.addEventListener('click', handleClick);
    document.addEventListener('auxclick', handleClick);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && !dialog.open && context) {
            context = null;
            prepare();
        }
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            context = null;
            prepare();
        }
    });
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    skipButton.addEventListener('click', () => {
        if (context?.allowSkip) continueToSite('skip');
    });
    dialog.addEventListener('close', () => {
        form.reset();
        mobile.setCustomValidity('');
        personName.setCustomValidity('');
        guestFields.hidden = false;
        guestFields.disabled = false;
        showStatus('');
        activeClick = null;
    });
    mobile.addEventListener('input', () => mobile.setCustomValidity(''));
    personName.addEventListener('input', () => personName.setCustomValidity(''));
    form.addEventListener('submit', event => {
        event.preventDefault();
        const phone = normalizePhone(mobile.value);
        const name = personName.value.trim();
        if (!name) {
            personName.setCustomValidity('نام و نام خانوادگی را وارد کنید.');
            personName.reportValidity();
            return;
        }
        if (!/^09[0-9]{9}$/.test(phone)) {
            mobile.setCustomValidity('شماره موبایل ایران را وارد کنید.');
            mobile.reportValidity();
            return;
        }
        continueToSite('submit', name, phone);
    });

    prepare();
})();
