(() => {
    const picker = document.querySelector('[data-goal-date]');
    if (!picker) return;

    const field = picker.querySelector('#earnix-goal-date');
    const calendar = picker.querySelector('details');
    const trigger = calendar.querySelector('summary');
    const monthField = calendar.querySelector('select');
    const yearField = calendar.querySelector('input');
    const panel = calendar.querySelector('.earnix-goal-calendar-panel');
    const days = calendar.querySelector('[data-days]');
    const previous = calendar.querySelector('[data-prev]');
    const next = calendar.querySelector('[data-next]');
    const today = picker.dataset.today;
    const minimum = picker.dataset.minimum;
    const firstYear = Number(picker.dataset.firstYear);
    const years = picker.dataset.years;
    const lastYear = firstYear + years.length - 1;
    const fa = new Intl.NumberFormat('fa-IR', { useGrouping: false });
    const normalize = value => value.replace(/[۰-۹٠-٩]/g, digit => digit.charCodeAt(0) & 15);
    const isoDate = (year, month, day) => [year, month, day]
        .map((part, index) => String(part).padStart(index === 0 ? 4 : 2, '0')).join('-');
    const yearInfo = year => Number.parseInt(years[year - firstYear], 16);
    const monthLength = (year, month) => month < 7 ? 31 : month < 12 ? 30 : 29 + Math.floor(yearInfo(year) / 7);
    const validDate = value => {
        const parts = normalize(value.trim()).match(/^([0-9]{4})([/\-])([0-9]{1,2})\2([0-9]{1,2})$/);
        if (!parts) return '';
        const year = Number(parts[1]);
        const month = Number(parts[3]);
        const day = Number(parts[4]);
        return year >= firstYear && year <= lastYear && month >= 1 && month <= 12
            && day >= 1 && day <= monthLength(year, month) ? isoDate(year, month, day) : '';
    };
    const original = validDate(field.value);
    const allowed = date => date && (date >= minimum || date === original);
    let year;
    let month;

    const render = () => {
        yearField.value = fa.format(year);
        monthField.value = month;
        previous.disabled = year === firstYear && month === 1;
        next.disabled = year === lastYear && month === 12;

        const selected = validDate(field.value);
        const firstWeekday = (yearInfo(year) % 7 + Math.min(month - 1, 6) * 31 + Math.max(0, month - 7) * 30) % 7;
        const fragment = document.createDocumentFragment();
        for (let day = 1; day <= monthLength(year, month); day++) {
            const date = isoDate(year, month, day);
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = fa.format(day);
            button.setAttribute('aria-label', fa.format(day) + ' ' + monthField.selectedOptions[0].textContent + ' ' + fa.format(year));
            button.setAttribute('aria-pressed', String(date === selected));
            if (day === 1) button.style.gridColumnStart = firstWeekday + 1;
            if (date === today) button.setAttribute('aria-current', 'date');
            button.disabled = !allowed(date);
            button.addEventListener('click', () => {
                field.value = date.split('-').map(part => part.replace(/[0-9]/g, digit => fa.format(Number(digit)))).join('/');
                field.setCustomValidity('');
                calendar.open = false;
                trigger.focus();
            });
            fragment.append(button);
        }
        days.replaceChildren(fragment);
        const anchor = picker.getBoundingClientRect();
        const panelHeight = panel.offsetHeight + 8;
        panel.classList.toggle('opens-above', anchor.bottom + panelHeight > window.innerHeight && anchor.top >= panelHeight);
    };

    const show = date => {
        [year, month] = date.split('-').map(Number);
        render();
    };
    const move = step => {
        month += step;
        if (month === 0) { year--; month = 12; }
        if (month === 13) { year++; month = 1; }
        render();
    };
    const validate = () => {
        const date = validDate(field.value);
        const message = date ? 'مهلت جدید باید دست‌کم یک ماه شمسی بعد از امروز باشد.'
            : 'یک تاریخ شمسی معتبر برای مهلت هدف وارد کنید.';
        field.setCustomValidity(!field.value || allowed(date) ? '' : message);
    };

    calendar.addEventListener('toggle', () => {
        if (calendar.open) show(validDate(field.value) || minimum);
    });
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    monthField.addEventListener('change', () => { month = Number(monthField.value); render(); });
    yearField.addEventListener('change', () => {
        const chosen = Number(normalize(yearField.value));
        if (Number.isInteger(chosen) && chosen >= firstYear && chosen <= lastYear) year = chosen;
        render();
    });
    yearField.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); yearField.blur(); }
    });
    calendar.querySelector('[data-today-button]').addEventListener('click', () => show(today));
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && calendar.open) { calendar.open = false; trigger.focus(); }
    });
    document.addEventListener('pointerdown', event => {
        if (!picker.contains(event.target)) calendar.open = false;
    });
    field.addEventListener('input', () => {
        validate();
        const date = validDate(field.value);
        if (calendar.open && date) show(date);
    });
    calendar.hidden = false;
})();

(() => {
    const moneyDigits = value => value.replace(/[,٬ \u00a0\u202f]/g, '')
        .replace(/[۰-۹٠-٩]/g, digit => digit.charCodeAt(0) & 15);
    document.querySelectorAll('[data-goal-money]').forEach(field => {
        field.addEventListener('input', () => {
            const digits = moneyDigits(field.value);
            if (!/^\d*$/.test(digits)) return;
            const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            if (grouped === field.value) return;
            let digitsBeforeCaret = moneyDigits(field.value.slice(0, field.selectionStart)).length;
            let caret = 0;
            while (digitsBeforeCaret > 0) {
                if (grouped[caret++] !== ',') digitsBeforeCaret--;
            }
            field.value = grouped;
            field.setSelectionRange(caret, caret);
        });
    });

    const scenario = document.querySelector('[data-goal-scenario]');
    if (!scenario) return;
    const remaining = Number(scenario.dataset.goalRemaining);
    const amount = scenario.querySelector('[data-goal-scenario-amount]');
    const months = scenario.querySelector('[data-goal-scenario-months]');
    const output = scenario.querySelector('[data-goal-scenario-output]');
    const format = new Intl.NumberFormat('fa-IR');
    const render = () => {
        const digits = moneyDigits(amount.value);
        const deposit = Number(digits);
        if (!/^\d*$/.test(digits) || deposit > Number(amount.dataset.max) || !months.validity.valid) {
            output.textContent = 'یک مبلغ و مهلت معتبر وارد کنید.';
            return;
        }
        if (remaining === 0) {
            output.textContent = 'به مبلغ هدف رسیده‌اید.';
            return;
        }
        const horizon = Number(months.value);
        const parts = [];
        if (deposit > 0) parts.push('زمان تقریبی: ' + format.format(Math.ceil(remaining / deposit)) + ' ماه');
        if (horizon > 0) parts.push('مبلغ ماهانهٔ لازم: ' + format.format(Math.ceil(remaining / horizon)) + ' تومان');
        output.textContent = parts.join(' · ') || 'مبلغ یا تعداد ماه‌ها را وارد کنید.';
    };
    scenario.addEventListener('input', render);
    render();
})();
