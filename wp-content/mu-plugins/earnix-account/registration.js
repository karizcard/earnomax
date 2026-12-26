(() => {
    const form = document.getElementById('earnix-registration');
    if (!form) return;

    for (const toggle of form.querySelectorAll('.ex-pw-toggle')) {
        const input = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!input) continue;
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const showing = input.type === 'password';
            input.type = showing ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(showing));
            toggle.setAttribute('aria-label', showing ? 'پنهان کردن رمز عبور' : 'نمایش رمز عبور');
        });
    }

    const password = form.elements.namedItem('reg-password');
    const strength = document.getElementById('reg-password-help');
    const label = strength.querySelector('.ex-strength__text');
    password.addEventListener('input', () => {
        const value = password.value;
        const rules = {
            length: Array.from(value).length >= 8,
            letter: /\p{L}/u.test(value),
            digit: /[0-9۰-۹٠-٩]/u.test(value),
            symbol: /[^\p{L}\p{N}\s]/u.test(value),
        };
        for (const item of strength.querySelectorAll('[data-rule]')) {
            item.classList.toggle('is-met', rules[item.dataset.rule]);
        }
        const met = Object.values(rules).filter(Boolean).length;
        const level = rules.length ? met : Math.min(met, 1);
        strength.dataset.level = level;
        label.textContent = 'قدرت رمز عبور: ' + ['—', 'ضعیف', 'متوسط', 'خوب', 'قوی'][level];
    });
})();
