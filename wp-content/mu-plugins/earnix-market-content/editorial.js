(() => {
    const root = document.querySelector('.earnix-editorial');
    if (!root) return;

    const number = new Intl.NumberFormat('fa-IR');
    const localDate = new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium', timeZone: 'Asia/Tehran' });
    const searchKey = (text) => text.toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\s‌./-]+/g, '');

    const news = root.querySelector('[data-news-feed]');
    if (news) {
        const items = news.querySelector('[data-wire-items]');
        const status = news.querySelector('[data-wire-status]');
        const choices = news.querySelector('[data-wire-filters]');
        const buttons = Array.from(choices.querySelectorAll('button'));

        function updateNews(button) {
            const source = button.dataset.wireSource;
            for (const choice of buttons) choice.setAttribute('aria-pressed', String(choice === button));
            for (const item of items.children) item.hidden = source !== 'all' && item.dataset.wireId !== source;
            status.textContent = Array.from(items.children).some((item) => !item.hidden) ? news.dataset.wireMessage : 'اطلاعیه‌ای از این منبع در دسترس نیست.';
        }

        async function loadNews() {
            status.textContent = 'در حال دریافت اطلاعیه‌ها';
            try {
                const response = await fetch(news.dataset.newsFeed, { signal: AbortSignal.timeout(15000) });
                if (!response.ok) throw new Error('Bulletins unavailable');
                const data = await response.json();
                for (const entry of data.items || []) {
                    const published = new Date(entry.date);
                    if (!Number.isFinite(published.getTime())) continue;
                    const item = document.createElement('li');
                    const source = document.createElement('span');
                    const time = document.createElement('time');
                    const headline = document.createElement('a');
                    item.dataset.wireId = entry.id;
                    source.textContent = entry.source;
                    time.dateTime = entry.date;
                    time.textContent = localDate.format(published);
                    headline.href = entry.link;
                    headline.dir = 'rtl';
                    headline.lang = 'fa';
                    headline.textContent = entry.title_fa || `مشاهدهٔ اطلاعیهٔ رسمی ${entry.source}`;
                    item.append(source, time, headline);
                    items.append(item);
                }
                if (!items.children.length) throw new Error('No bulletins');
                news.dataset.wireMessage = data.partial ? 'آخرین اطلاعیه‌های موجود؛ دریافت یکی از خوراک‌ها ممکن است موقتاً قطع باشد.' : 'تاریخ انتشار هر اطلاعیه کنار عنوان آمده است.';
                choices.hidden = false;
                updateNews(buttons[0]);
            } catch {
                status.textContent = 'دریافت خودکار در دسترس نیست. اطلاعیه‌ها را از پیوندهای رسمی پایین ببینید.';
            }
        }
        for (const button of buttons) button.addEventListener('click', () => updateNews(button));
        loadNews();
    }

    const magazine = root.querySelector('.mag-library');
    if (magazine) {
        const openGuide = () => {
            const entry = document.getElementById(window.location.hash.slice(1));
            if (entry?.matches('details.mag-entry') && magazine.contains(entry)) entry.open = true;
        };
        window.addEventListener('hashchange', openGuide);
        openGuide();
    }

    const scenarios = root.querySelector('[data-scenarios]');
    if (scenarios) {
        const controls = scenarios.querySelector('[data-scenario-options]');
        const buttons = Array.from(controls.querySelectorAll('button'));
        const panels = scenarios.querySelectorAll('[data-scenario]');
        function selectScenario(button) {
            for (const option of buttons) option.setAttribute('aria-pressed', String(option === button));
            for (const panel of panels) panel.hidden = panel.dataset.scenario !== button.dataset.scenarioChoice;
        }
        for (const button of buttons) button.addEventListener('click', () => selectScenario(button));
        controls.hidden = false;
        function openLinkedScenario() {
            const linked = buttons.find((button) => window.location.hash === `#scenario-${button.dataset.scenarioChoice}`);
            selectScenario(linked ?? buttons[0]);
            if (linked) document.getElementById(linked.getAttribute('aria-controls'))?.scrollIntoView();
        }
        openLinkedScenario();
        window.addEventListener('hashchange', openLinkedScenario);
    }

    const alerts = root.querySelector('[data-alert-check]');
    if (alerts) {
        const options = Array.from(alerts.querySelectorAll('input[type="checkbox"]'));
        const title = alerts.querySelector('[data-alert-title]');
        const description = alerts.querySelector('[data-alert-text]');
        const guidance = [
            ['credential', 'ورود اطلاعات را متوقف کنید', 'اگر رمز، کد یا عبارت بازیابی را داده‌اید، از مسیر رسمی و از دستگاه مطمئن حساب را ایمن کنید و با ارائه‌دهنده تماس بگیرید.'],
            ['withdrawal', 'قبل از هر پرداخت دوباره پیگیری کنید', 'درخواست را از کانال رسمی پشتیبانی و متن قرارداد بررسی کنید. مبلغ بیشتر را به همان دریافت‌کننده نفرستید. رسید و پیام‌ها را نگه دارید.'],
            ['identity', 'نام و دامنه را با مرجع تطبیق دهید', 'از پیوند داخل پیام وارد نشوید. از سامانهٔ نهاد ناظر نام حقوقی، دامنه و وضعیت ثبت را جداگانه بررسی کنید.'],
            ['guarantee', 'پیشنهاد سود تضمینی را مستقل بررسی کنید', 'پیش از واریز، مستندات، ریسک و مجوز ارائه‌دهنده را از یک مرجع مستقل بخوانید. وعدهٔ سود ثابت بدون توضیح ریسک را جدی بگیرید.'],
            ['pressure', 'تصمیم را از فضای فشار خارج کنید', 'به پیام برای واریز فوری عمل نکنید. زمانی برای بررسی مستقل قرارداد، نوع خدمت و وضعیت مؤسسه در نظر بگیرید.'],
        ];
        const fallback = ['از کانال مستقل بررسی کنید', 'انتخاب نکردن یک نشانه برای اطمینان کافی نیست. نام مؤسسه، دامنه و شماره تماس را از وب‌سایت رسمی یا سامانهٔ نهاد ناظر پیدا کنید.'];
        for (const option of options) option.disabled = false;
        alerts.addEventListener('change', () => {
            const marked = new Set(options.filter((option) => option.checked).map((option) => option.value));
            const match = guidance.find(([key]) => marked.has(key));
            const [heading, action] = match ? match.slice(1) : fallback;
            title.textContent = heading;
            description.textContent = action;
        });
    }

    const registers = root.querySelector('[data-register-directory]');
    if (registers) {
        const controls = registers.querySelector('[data-register-filters]');
        const input = controls.querySelector('input');
        const select = controls.querySelector('select');
        const status = registers.querySelector('[data-register-count]');
        const rows = Array.from(registers.querySelectorAll('[data-register-row]'));
        function filterRegisters() {
            const query = searchKey(input.value);
            let count = 0;
            for (const row of rows) {
                const matched = searchKey(row.textContent).includes(query) && (select.value === 'all' || select.value === row.dataset.registerRow);
                row.hidden = !matched;
                if (matched) count += 1;
            }
            status.textContent = count ? `${number.format(count)} مرجع` : 'مرجعی مطابق جست‌وجو پیدا نشد.';
        }
        controls.hidden = false;
        input.addEventListener('input', filterRegisters);
        select.addEventListener('change', filterRegisters);
        filterRegisters();
    }
})();
