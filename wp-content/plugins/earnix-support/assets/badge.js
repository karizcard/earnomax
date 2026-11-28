(() => {
    const ui = window.earnixSupportUi;
    if (!ui?.config.staffNonce) return;
    const menu = document.querySelector('#toplevel_page_earnix-support .wp-menu-name');
    let newest = null;
    let working = false;
    let counter;
    let notification;

    function update(result) {
        if (!result) return;
        if (menu && !counter) {
            counter = ui.node('span', undefined, 'update-plugins');
            counter.style.marginInlineStart = '6px';
            counter.setAttribute('aria-live', 'polite');
            menu.append(counter);
        }
        if (counter) {
            counter.hidden = !result.unread;
            counter.textContent = ui.number.format(result.unread);
            counter.setAttribute('aria-label', counter.textContent + ' گفتگوی خوانده‌نشده');
        }
        if (newest !== null && result.latest > newest) {
            notification?.remove();
            notification = ui.node('div', undefined, 'notice notice-info');
            notification.dir = 'rtl';
            notification.setAttribute('role', 'status');
            const line = ui.node('p', 'درخواست جدید پشتیبانی ثبت شد. ');
            const link = ui.node('a', 'مشاهدهٔ گفتگوها');
            link.href = ui.config.queueUrl;
            line.append(link);
            notification.append(line);
            document.querySelector('#wpbody-content')?.prepend(notification);
        }
        newest = Math.max(newest || 0, result.latest);
    }

    async function poll() {
        if (document.hidden || working) return;
        working = true;
        try { update(await ui.request('staff', {op: 'badge', nonce: ui.config.staffNonce})); } catch {}
        finally { working = false; }
    }

    ui.badge = update;
    poll();
    setInterval(poll, 12000);
})();
