(() => {
    const template = document.getElementById('earnix-theme-toggle-template');
    const actions = document.querySelectorAll('.elementor-location-header .ex-header-actions');
    const key = 'earnix-theme';
    const root = document.documentElement;
    const selector = '[data-earnix-theme-toggle]';
    const preferences = document.querySelectorAll('[data-earnix-theme-preference]');
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
    let preference = 'light';

    if (document.querySelector('.elementor-location-header .e-con.ex-header:not(.elementor-sticky__spacer)')) {
        let scrolled;
        const syncHeader = () => {
            const next = window.scrollY >= 32;
            if (next === scrolled) return;
            scrolled = next;
            root.toggleAttribute('data-earnix-header-scrolled', scrolled);
        };
        syncHeader();
        window.addEventListener('scroll', syncHeader, { passive: true });
        window.addEventListener('pageshow', syncHeader);
    }

    function applyTheme(value) {
        preference = value === 'dark' || value === 'system' ? value : 'light';
        const dark = preference === 'dark' || (preference === 'system' && systemTheme.matches);
        root.dataset.earnixTheme = dark ? 'dark' : 'light';
        document.querySelectorAll(selector).forEach((button) => {
            button.setAttribute('aria-pressed', String(dark));
            button.title = dark ? 'فعال کردن حالت روز' : 'فعال کردن حالت شب';
        });
        preferences.forEach((input) => {
            input.checked = input.value === preference;
        });
    }

    function setTheme(value) {
        applyTheme(value);
        try {
            localStorage.setItem(key, preference);
        } catch {
            // The current page still changes when browser storage is unavailable.
        }
    }

    if (template) {
        actions.forEach((group) => {
            const toggle = template.content.cloneNode(true);
            const search = group.querySelector('.ex-header-search');
            let tools = search?.querySelector('.earnix-header-search-tools');
            if (!tools) {
                const searchForm = search?.querySelector('search, form.elementor-search-form');
                if (searchForm) {
                    tools = document.createElement('div');
                    tools.className = 'earnix-header-search-tools';
                    searchForm.before(tools);
                    tools.append(searchForm);
                }
            }
            if (tools) tools.append(toggle);
            else if (search) search.after(toggle);
            else group.prepend(toggle);
        });
    }

    try {
        preference = localStorage.getItem(key);
    } catch {
        preference = root.dataset.earnixTheme;
    }
    applyTheme(preference);
    preferences.forEach((input) => {
        input.addEventListener('change', () => setTheme(input.value));
    });

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest(selector);
        if (!toggle || toggle.closest('.elementor-sticky__spacer')) return;
        setTheme(root.dataset.earnixTheme === 'dark' ? 'light' : 'dark');
    });

    systemTheme.addEventListener('change', () => {
        if (preference === 'system') applyTheme(preference);
    });

    window.addEventListener('storage', (event) => {
        if (event.key === key || event.key === null) applyTheme(event.newValue);
    });
})();
