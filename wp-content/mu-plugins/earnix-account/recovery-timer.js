(() => {
    const card = document.querySelector('[data-recovery-seconds]');
    if (!card) return;

    const requiredMessages = {
        recovery_login: 'نام کاربری یا ایمیل را وارد کنید.',
        recovery_code: 'کد پیامک را وارد کنید.',
        new_password: 'رمز عبور جدید را وارد کنید.',
        confirm_password: 'رمز عبور جدید را دوباره وارد کنید.',
    };

    card.addEventListener('invalid', event => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement)) return;

        field.setCustomValidity('');
        const { valueMissing, tooShort, tooLong, patternMismatch } = field.validity;
        let message = '';
        if (valueMissing) {
            message = requiredMessages[field.name] || 'این فیلد را پر کنید.';
        } else if (tooShort) {
            message = `رمز عبور باید حداقل ${field.minLength.toLocaleString('fa-IR')} نویسه داشته باشد.`;
        } else if (tooLong) {
            message = 'متن واردشده از حداکثر طول مجاز این فیلد بیشتر است.';
        } else if (patternMismatch) {
            message = 'کد پیامک باید دقیقاً ۶ رقم باشد.';
        }
        field.setCustomValidity(message);
    }, true);

    card.addEventListener('input', event => {
        if (event.target instanceof HTMLInputElement) event.target.setCustomValidity('');
    });

    const seconds = Number(card.dataset.recoverySeconds);
    if (!Number.isFinite(seconds) || seconds <= 0) return;

    const timer = card.querySelector('[data-recovery-timer]');
    const digits = timer.querySelector('span');
    const expired = card.querySelector('[data-recovery-expired]');
    const send = card.querySelector('[data-recovery-send]');
    const wasDisabled = send.disabled;
    const deadline = Date.now() + seconds * 1000;

    timer.hidden = false;
    send.disabled = true;

    function update() {
        const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        if (remaining === 0) {
            timer.hidden = true;
            expired.hidden = false;
            send.disabled = wasDisabled;
            return;
        }
        digits.textContent = Math.floor(remaining / 60) + ':' + String(remaining % 60).padStart(2, '0');
        window.setTimeout(update, 200);
    }

    update();
})();
