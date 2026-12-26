(() => {
    function demoReply(message) {
        if (/بروکر|کارگزار|فارکس|broker|forex/i.test(message)) {
            return 'برای مقایسهٔ بروکرها، از بخش «مؤسسات مالی» وارد «بروکرهای فارکس» شو. آنجا می‌تونی اطلاعات حساب، مجوز و شرایط هر بروکر را بررسی کنی.';
        }
        if (/طلا|اونس|xau|gold/i.test(message)) {
            return 'قیمت هر اونس طلای جهانی و زمان آخرین ثبت آن روی کارت سبز صفحهٔ اصلی نمایش داده می‌شود.';
        }
        if (/تماس|پشتیبان|ارتباط|مشکل|support|contact/i.test(message)) {
            return 'برای ارتباط با تیم ارنومکس، روی «تماس با ما» در همین پنجره بزن.';
        }
        return 'این پاسخ آزمایشی است. برای امتحان چت، مثلاً بنویس «قیمت طلا کجاست؟» یا «بروکرها را چطور مقایسه کنم؟». برای پیگیری سؤال خودت هم می‌تونی از «تماس با ما» استفاده کنی.';
    }

    const chat = document.querySelector('[data-support-chat]');
    if (!chat) return;

    const toggle = chat.querySelector('[data-support-toggle]');
    const close = chat.querySelector('[data-support-close]');
    const panel = chat.querySelector('[role="dialog"]');
    const greeting = chat.querySelector('[data-support-greeting]');
    const greetingKey = 'earnix-support-greeting-seen';
    let greetingTimer;

    function rememberGreeting() {
        try {
            sessionStorage.setItem(greetingKey, '1');
        } catch {
            // The greeting still works when session storage is unavailable.
        }
    }

    function setOpen(open) {
        if (open) {
            clearTimeout(greetingTimer);
            greeting.hidden = true;
            rememberGreeting();
        }
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        (open ? close : toggle).focus({ preventScroll: true });
    }

    toggle.addEventListener('click', () => setOpen(panel.hidden));
    close.addEventListener('click', () => setOpen(false));
    greeting.querySelector('[data-support-start]').addEventListener('click', () => setOpen(true));
    greeting.querySelector('[data-support-dismiss]').addEventListener('click', () => {
        greeting.hidden = true;
        toggle.focus({ preventScroll: true });
    });
    chat.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            event.stopPropagation();
            setOpen(false);
        }
    });
    chat.hidden = false;

    let greetingSeen = false;
    try {
        greetingSeen = sessionStorage.getItem(greetingKey) === '1';
    } catch {
        // A blocked storage API should not affect the chat.
    }
    if (!greetingSeen) {
        greetingTimer = setTimeout(() => {
            greeting.hidden = false;
            rememberGreeting();
        }, 2000);
    }

    const form = chat.querySelector('[data-support-form]');
    const endpoint = chat.dataset.endpoint;

    const input = form.elements.message;
    const send = form.querySelector('button[type="submit"]');
    const status = form.querySelector('[data-support-status]');
    const messages = chat.querySelector('[data-support-messages]');
    const fileInput = form.querySelector('[data-support-file]');
    const attach = form.querySelector('[data-support-attach]');
    const attachment = form.querySelector('[data-support-attachment]');
    const filename = attachment.querySelector('[data-support-filename]');
    const remove = attachment.querySelector('[data-support-remove]');
    const emojiToggle = form.querySelector('[data-support-emoji-toggle]');
    const emojiPicker = form.querySelector('[data-support-emoji]');
    const sessionId = endpoint
        ? Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('')
        : '';

    function setEmojiOpen(open) {
        emojiPicker.hidden = !open;
        emojiToggle.setAttribute('aria-expanded', String(open));
    }

    function updateAttachment() {
        const file = fileInput.files[0];
        filename.textContent = file?.name ?? '';
        attachment.hidden = !file;
    }

    attach.addEventListener('click', () => {
        setEmojiOpen(false);
        fileInput.click();
    });
    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        status.textContent = '';
        if (file && (!/\.(?:jpe?g|png)$/i.test(file.name) || !file.size || file.size > Number(fileInput.dataset.maxBytes))) {
            fileInput.value = '';
            status.textContent = 'یک تصویر JPG یا PNG معتبر تا ۲ مگابایت انتخاب کن.';
        }
        updateAttachment();
    });
    remove.addEventListener('click', () => {
        fileInput.value = '';
        updateAttachment();
        status.textContent = '';
        attach.focus({ preventScroll: true });
    });
    emojiToggle.addEventListener('click', () => setEmojiOpen(emojiPicker.hidden));
    emojiPicker.addEventListener('click', (event) => {
        const emoji = event.target.closest('[data-emoji]')?.dataset.emoji;
        if (!emoji) return;
        const start = input.selectionStart;
        const end = input.selectionEnd;
        if (input.value.length - (end - start) + emoji.length <= input.maxLength) {
            input.setRangeText(emoji, start, end, 'end');
        }
        setEmojiOpen(false);
        input.focus({ preventScroll: true });
    });

    function addMessage(text, visitor = false) {
        const bubble = document.createElement('p');
        bubble.className = 'earnix-support__message';
        if (visitor) bubble.classList.add('earnix-support__message--visitor');
        bubble.dir = 'auto';
        bubble.textContent = text;
        messages.append(bubble);
        messages.scrollTop = messages.scrollHeight;
        return bubble;
    }

    input.disabled = false;
    send.disabled = false;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = input.value.trim();
        const file = fileInput.files[0];
        if ((!message && !file) || send.disabled) return;

        const attachmentText = file ? `📎 ${file.name}` : '';
        const bubble = addMessage([message, attachmentText].filter(Boolean).join('\n'), true);
        input.value = '';
        setEmojiOpen(false);
        if (!endpoint) {
            if (file) {
                addMessage('این چت آزمایشی است. تصویر برای پشتیبانی ارسال نشد.');
                fileInput.value = '';
                updateAttachment();
            }
            if (message) addMessage(demoReply(message));
            input.focus({ preventScroll: true });
            return;
        }

        input.readOnly = true;
        input.focus({ preventScroll: true });
        const controls = [send, attach, remove, emojiToggle];
        controls.forEach((control) => { control.disabled = true; });
        status.textContent = 'در انتظار پاسخ…';
        let failure = '';
        let delivered = false;

        try {
            let body = JSON.stringify({ message, sessionId });
            const headers = {};
            if (file) {
                body = new FormData();
                body.append('message', message);
                body.append('sessionId', sessionId);
                body.append('attachment', file);
            } else {
                headers['Content-Type'] = 'application/json';
            }
            const response = await fetch(endpoint, {
                method: 'POST',
                headers,
                body,
                signal: AbortSignal.timeout(35000),
            });
            if (response.status === 429) {
                failure = 'کمی صبر کن و دوباره تلاش کن.';
            } else if (response.status === 400 && file) {
                failure = 'تصویر تأیید نشد. یک فایل JPG یا PNG معتبر تا ۲ مگابایت انتخاب کن.';
            } else {
                if (!response.ok) throw new Error('Chat unavailable');
                const { reply, attachmentAccepted } = await response.json();
                if (typeof reply !== 'string' || !reply.trim()) throw new Error('Empty chat reply');
                delivered = true;
                if (file && attachmentAccepted !== true) {
                    failure = 'دریافت تصویر از طرف پشتیبانی تأیید نشد.';
                    if (message) bubble.textContent = message;
                    else bubble.remove();
                } else if (file) {
                    fileInput.value = '';
                    updateAttachment();
                }
                addMessage(reply);
            }
        } catch {
            failure = 'گرفتن پاسخ ممکن نشد. دوباره تلاش کن.';
        } finally {
            status.textContent = failure;
            if (!delivered) {
                bubble.remove();
                input.value = message;
            }
            input.readOnly = false;
            controls.forEach((control) => { control.disabled = false; });
            if (!panel.hidden && form.contains(document.activeElement)) input.focus();
        }
    });
})();
