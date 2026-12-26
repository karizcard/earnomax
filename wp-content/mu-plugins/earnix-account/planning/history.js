(() => {
    'use strict';

    const root = document.querySelector('[data-earnix-plan-history]');
    if (!root) return;
    const format = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });
    root.querySelectorAll('time[datetime]').forEach(time => {
        const date = new Date(time.dateTime);
        if (!Number.isNaN(date.valueOf())) time.textContent = format.format(date);
    });

    let openingLink = null;
    root.addEventListener('click', event => {
        const link = event.target.closest('a[data-plan-open]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey
            || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return;
        openingLink?.removeAttribute('aria-busy');
        openingLink = link;
        openingLink.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', () => {
        openingLink?.removeAttribute('aria-busy');
        openingLink = null;
    });

    const dialog = root.querySelector('[data-plan-delete-dialog]');
    if (!dialog) return;
    let activeForm = null;
    root.querySelectorAll('[data-plan-delete]').forEach(button => { button.disabled = false; });
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-plan-delete]');
        if (!button) return;
        const form = button.closest('[data-plan-delete-form]');
        if (typeof dialog.showModal !== 'function') {
            if (window.confirm('این ارزیابی از تاریخچه حذف شود؟')) form.submit();
            return;
        }
        activeForm = form;
        dialog.returnValue = '';
        dialog.showModal();
    });
    dialog.addEventListener('close', () => {
        if (dialog.returnValue === 'delete') activeForm?.submit();
        activeForm = null;
    });
})();
