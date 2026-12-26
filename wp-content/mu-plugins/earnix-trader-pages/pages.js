(() => {
    const radar = document.querySelector('[data-radar]');
    if (radar) {
        const status = radar.querySelector('[data-radar-status]');
        const refresh = radar.querySelector('[data-radar-refresh]');
        const filters = radar.querySelector('[data-radar-filters]');
        const buttons = Array.from(filters.querySelectorAll('button'));
        const rows = Array.from(radar.querySelectorAll('[data-radar-row]'));
        const dateFormat = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Tehran' });
        const percentFormat = new Intl.NumberFormat('fa-IR', { style: 'percent', signDisplay: 'exceptZero', maximumFractionDigits: 2 });

        function renderQuote(row, quote) {
            if (!Number.isFinite(quote?.price) || quote.price <= 0 || !Number.isFinite(quote.timestamp)) {
                return false;
            }

            row.querySelector('[data-radar-price]').textContent = quote.price.toLocaleString('fa-IR', {
                maximumFractionDigits: Number(row.dataset.radarDigits),
            });
            const time = row.querySelector('[data-radar-time]');
            const observed = new Date(quote.timestamp * 1000);
            time.dateTime = observed.toISOString();
            time.textContent = dateFormat.format(observed);
            row.querySelector('[data-radar-age]').hidden = !quote.stale;

            const change = row.querySelector('[data-radar-change]');
            change.hidden = !Number.isFinite(quote.change);
            if (!change.hidden) {
                change.textContent = percentFormat.format(quote.change / 100);
                change.dataset.direction = Math.sign(quote.change).toString();
            }
            return true;
        }

        async function refreshQuotes() {
            if (refresh.disabled) return;
            refresh.disabled = true;
            radar.setAttribute('aria-busy', 'true');
            status.textContent = 'در حال دریافت آخرین نرخ‌ها';
            const observations = await fetch(radar.dataset.radar, { cache: 'no-store', signal: AbortSignal.timeout(12000) })
                .then((response) => response.ok ? response.json() : null)
                .catch(() => null);
            let available = 0;
            let current = 0;
            for (const row of rows) {
                const quote = observations?.rows?.[row.dataset.radarRow];
                if (renderQuote(row, quote)) {
                    available += 1;
                    if (!quote.stale) current += 1;
                } else if (row.querySelector('time').hasAttribute('datetime')) {
                    row.querySelector('[data-radar-age]').hidden = false;
                    available += 1;
                }
            }
            if (current === rows.length) {
                status.textContent = 'آخرین نرخ‌های دریافتی';
            } else if (available > 0) {
                status.textContent = 'زمان ثبت و تازگی هر نرخ را بررسی کنید';
            } else {
                status.textContent = 'نرخ‌ها فعلاً در دسترس نیستند';
            }
            radar.removeAttribute('aria-busy');
            refresh.disabled = false;
        }

        for (const button of buttons) {
            button.addEventListener('click', () => {
                const group = button.dataset.radarFilter;
                for (const option of buttons) option.setAttribute('aria-pressed', String(option === button));
                for (const row of rows) row.hidden = group !== 'all' && row.dataset.radarGroup !== group;
            });
        }
        filters.hidden = false;
        refresh.hidden = false;
        refresh.addEventListener('click', refreshQuotes);
        refreshQuotes();
        window.setInterval(() => {
            if (!document.hidden) refreshQuotes();
        }, 300000);
    }

    const journal = document.querySelector('[data-traia-demo]');
    if (journal) {
        const risk = journal.querySelector('[data-traia-risk]');
        const result = journal.querySelector('[data-traia-result]');
        const output = journal.querySelector('[data-traia-output]');
        const caption = journal.querySelector('[data-traia-caption]');
        const format = new Intl.NumberFormat('fa-IR', { signDisplay: 'exceptZero', maximumFractionDigits: 2 });

        function calculate() {
            const valid = risk.validity.valid && result.validity.valid && risk.valueAsNumber >= 0.01
                && Number.isFinite(result.valueAsNumber / risk.valueAsNumber);
            if (!valid) {
                output.value = '—';
                output.dataset.direction = '0';
                caption.textContent = 'ریسک مثبت و سود یا زیان خالص را وارد کنید';
                return;
            }

            const ratio = result.valueAsNumber / risk.valueAsNumber;
            output.value = `${format.format(ratio)} R`;
            output.dataset.direction = Math.sign(ratio).toString();
            caption.textContent = 'سود یا زیان خالص تقسیم بر ریسک اولیه';
        }

        risk.disabled = false;
        result.disabled = false;
        journal.addEventListener('input', calculate);
        calculate();
    }
})();
