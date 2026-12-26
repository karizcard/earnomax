(() => {
    'use strict';
    const root = document.querySelector('[data-earnix-signal]');
    if (!root) return;
    const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 8 });
    const date = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Tehran' });
    const unit = { IRT: 'تومان', IRR: 'ریال', USD: 'دلار', EUR: 'یورو', USDT: 'تتر', JPY: 'ین' };
    const expirations = new WeakMap();
    const make = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    };
    function render(host, signal) {
        clearTimeout(expirations.get(host));
        const quote = signal.quote;
        const active = signal.status === 'scenario' && signal.expires * 1000 > Date.now();
        const label = active ? 'سناریوی ورود فعال' : (signal.label || 'سیگنال صادر نشد');
        const summary = signal.status === 'scenario' && !active ? 'اعتبار سناریو تمام شده است. دوباره بررسی کنید.' : signal.summary;
        const heading = make('p', label, 'earnix-signal-status');
        heading.dataset.state = active ? 'active' : 'waiting';
        host.replaceChildren(heading);
        if (!active) {
            host.append(make('p', 'ورود: صادر نشد · هدف خروج: تعیین نشد', 'earnix-signal-meta'));
        }
        if (quote?.price && quote.at) {
            host.append(make('p', `${quote.reference ? 'نرخ مرجع' : 'آخرین قیمت'} ${number.format(quote.price)} ${unit[quote.currency] ?? quote.currency} · ${date.format(quote.at * 1000)}`, 'earnix-signal-meta'));
        }
        host.append(make('p', summary, 'earnix-signal-summary'));
        if (signal.observed && quote?.currency) {
            host.append(make('p', `بازهٔ قیمت‌های پایانی ۲۰ جلسهٔ اخیر: ${number.format(signal.observed.low)} تا ${number.format(signal.observed.high)} ${unit[quote.currency] ?? quote.currency}`, 'earnix-signal-meta'));
        }
        if (active) {
            const levels = make('dl', '', 'earnix-signal-levels');
            const data = signal.levels;
            const coins = unit[quote.currency] ?? quote.currency;
            for (const [label, value] of [
                ['محدودهٔ ورود', `${number.format(data.entry_low)} تا ${number.format(data.entry_high)}`],
                ['هدف خروج همین سناریو', number.format(data.target)], ['حد ابطال', number.format(data.stop)]
            ]) {
                const cell = make('div');
                cell.append(make('dt', label), make('dd', value), make('small', coins));
                levels.append(cell);
            }
            host.append(levels, make('p', `معتبر تا ${date.format(signal.expires * 1000)}`, 'earnix-signal-meta'));
            expirations.set(host, setTimeout(() => render(host, signal), Math.max(1, signal.expires * 1000 - Date.now())));
        }
    }

    root.addEventListener('click', async event => {
        const button = event.target.closest('[data-holding]');
        if (!button || root.dataset.loading) return;
        const host = button.closest('.earnix-signal-card').querySelector('[data-signal-result]');
        clearTimeout(expirations.get(host));
        root.dataset.loading = 'true';
        root.querySelectorAll('[data-holding]').forEach(control => { control.disabled = true; });
        host.replaceChildren(make('p', 'در حال بررسی قیمت و شواهد…', 'earnix-signal-meta'));
        try {
            const response = await fetch(root.dataset.url, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.nonce },
                body: JSON.stringify({ holding: button.dataset.holding }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message);
            render(host, data);
            button.firstChild.nodeValue = 'بررسی دوباره ';
        } catch (error) {
            const message = error instanceof TypeError || error instanceof SyntaxError
                ? 'ارتباط با سرویس بررسی برقرار نشد. دوباره تلاش کنید.' : error.message;
            host.replaceChildren(make('p', message, 'earnix-signal-meta'));
        } finally {
            delete root.dataset.loading;
            root.querySelectorAll('[data-holding]').forEach(control => { control.disabled = false; });
        }
    });
})();
