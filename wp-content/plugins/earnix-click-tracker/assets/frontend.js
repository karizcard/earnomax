(() => {
    const config = window.earnixClickConfig;
    const dialog = document.getElementById('earnix-click-dialog');
    if (!config || !dialog || typeof dialog.showModal !== 'function') return;

    const form = dialog.querySelector('form');
    const mobile = form.elements.namedItem('mobile');
    const personName = form.elements.namedItem('person_name');
    const skipButton = dialog.querySelector('[data-skip]');
    const action = new FormData();
    action.set('action', 'earnix_click_context');
    let context;
    let pending;
    let resolving = false;
    let activeLink;

    function prepare() {
        if (!pending) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 4500);
            pending = fetch(config.ajax, {
                method: 'POST', body: action, credentials: 'same-origin', cache: 'no-store', signal: controller.signal
            }).then(response => response.json()).then(result => {
                context = result.success ? result.data : null;
                return context;
            }).catch(() => null).finally(() => {
                pending = null;
                clearTimeout(timer);
            });
        }
        return pending;
    }

    function send(link, intent, name = '', phone = '') {
        try {
            const random = crypto.getRandomValues(new Uint8Array(16));
            const event = Array.from(random, byte => byte.toString(16).padStart(2, '0')).join('');
            const fields = new FormData();
            Object.entries({
                action: 'earnix_click_record', event, intent, name, mobile: phone,
                nonce: context.nonce, token: context.token || '',
                category: link.dataset.earnixCategory, item: link.dataset.earnixItem
            }).forEach(([key, value]) => fields.set(key, value));

            if (intent !== 'submit' && navigator.sendBeacon?.(config.ajax, fields)) return;
            fetch(config.ajax, {
                method: 'POST', body: fields, credentials: 'same-origin', cache: 'no-store', keepalive: true
            }).catch(() => {});
        } catch {
            // The institution link still opens if recording is unavailable.
        }
    }

    function prompt(link) {
        activeLink = link;
        skipButton.hidden = !context.allowSkip;
        dialog.showModal();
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
        if (resolving || dialog.open) return;
        if (!context) {
            resolving = true;
            await prepare();
            resolving = false;
        }
        if (context?.showForm) {
            prompt(link);
        } else {
            if (context) send(link, 'visit');
            location.assign(link.href);
        }
    }

    function continueToSite(intent, name = '', phone = '') {
        if (!activeLink) return;
        send(activeLink, intent, name, phone);
        const url = activeLink.href;
        dialog.close();
        location.assign(url);
    }

    function normalizePhone(value) {
        return value.replace(/[۰-۹]/g, digit => String(digit.charCodeAt(0) - 1776))
            .replace(/[٠-٩]/g, digit => String(digit.charCodeAt(0) - 1632))
            .replace(/[\s\p{Cf}\p{Pd}]+/gu, '')
            .replace(/^(?:\+98|0098|98)(?=9)/, '0');
    }

    document.addEventListener('click', handleClick);
    document.addEventListener('auxclick', handleClick);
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
        activeLink = null;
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
