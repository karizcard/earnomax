(() => {
    const endpoint = window.earnixSearch?.endpoint;
    if (!endpoint) return;

    const cache = new Map();
    const historyKey = 'earnix-search-history';
    const historyLimit = 24;
    let recent;

    function validTerm(term) {
        return typeof term === 'string' && /^.{1,100}$/u.test(term) && /[\p{L}\p{N}]/u.test(term);
    }

    function termKey(term) {
        return term.toLowerCase().replace(/[\s\u200c]+/g, '').replace(/ي/g, 'ی').replace(/ك/g, 'ک');
    }

    function exactImage(term, rows) {
        const key = termKey(term);
        return rows?.find(row => row.image && termKey(row.title) === key)?.image || '';
    }

    function readHistory() {
        if (recent) return recent;
        try {
            const saved = JSON.parse(localStorage.getItem(historyKey));
            recent = Array.isArray(saved) ? saved.map(entry => {
                const term = typeof entry === 'string' ? entry : entry?.term;
                const image = typeof entry?.image === 'string' && /^https?:\/\//i.test(entry.image) ? entry.image : '';
                return { term, image };
            }).filter(entry => validTerm(entry.term)).slice(0, historyLimit) : [];
        } catch {
            recent = [];
        }
        return recent;
    }

    function saveHistory(entries) {
        recent = entries;
        try {
            if (entries.length) localStorage.setItem(historyKey, JSON.stringify(entries));
            else localStorage.removeItem(historyKey);
        } catch {
            // Search still works when browser storage is unavailable.
        }
    }

    function element(tag, className, text = '') {
        const node = document.createElement(tag);
        node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function historyIcon() {
        const icon = element('span', 'earnix-search-history-icon');
        icon.setAttribute('aria-hidden', 'true');
        return icon;
    }

    function connect(form, input, index) {
        const overlay = form.closest('.elementor-search-form--skin-full_screen')
            ? input.closest('.elementor-search-form__container') : null;
        const host = overlay ? element('div', 'earnix-search-field') : form;
        if (overlay) {
            input.before(host);
            host.append(input);
        }
        host.classList.add('earnix-search-anchor');

        const panel = element('div', 'earnix-search-preview');
        panel.hidden = true;
        panel.dir = 'rtl';
        const status = element('p', 'earnix-search-status');
        status.setAttribute('role', 'status');
        const list = element('ul', 'earnix-search-list');
        list.id = `earnix-search-options-${index}`;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', 'نتایج پیشنهادی جست‌وجو');
        const all = element('a', 'earnix-search-all', 'مشاهدهٔ همهٔ نتایج');
        const clear = element('button', 'earnix-search-clear', 'پاک کردن تاریخچه');
        clear.type = 'button';
        panel.append(status, list, all, clear);
        host.append(panel);

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('autocomplete', 'off');

        let options = [];
        let active = -1;
        let timer;
        let pending;

        function termFromInput() {
            return input.value.trim().replace(/\s+/g, ' ');
        }

        function remember(term) {
            if (!validTerm(term)) return;
            const key = termKey(term);
            const entries = readHistory();
            const previous = entries.find(entry => termKey(entry.term) === key);
            const image = exactImage(term, cache.get(term)?.rows) || previous?.image || '';
            saveHistory([{ term, image }, ...entries.filter(entry => termKey(entry.term) !== key)].slice(0, historyLimit));
        }

        function select(index) {
            if (active >= 0) options[active].setAttribute('aria-selected', 'false');
            active = index;
            if (index < 0) {
                input.removeAttribute('aria-activedescendant');
                return;
            }
            const option = options[index];
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }

        function dismiss() {
            clearTimeout(timer);
            pending?.abort();
            pending = null;
            status.removeAttribute('data-loading');
            select(-1);
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        }

        function render(term, rows, message, loading = false) {
            select(-1);
            status.toggleAttribute('data-loading', loading);
            const showingHistory = term === '';
            const nodes = rows.map(({ title, url, type, summary, image }, index) => {
                const row = element('li', 'earnix-search-row');
                row.setAttribute('role', 'presentation');
                const option = element('a', 'earnix-search-option');
                if (showingHistory) option.classList.add('earnix-search-history-option');
                option.href = url;
                option.id = `${list.id}-${index}`;
                option.tabIndex = -1;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.addEventListener('click', event => {
                    remember(showingHistory ? title : term);
                    if (!showingHistory || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                    event.preventDefault();
                    input.value = title;
                    if (document.activeElement === input) schedule();
                    else input.focus();
                });
                if (image) {
                    const icon = element('img', 'earnix-search-icon');
                    icon.alt = '';
                    icon.width = 36;
                    icon.height = 36;
                    icon.decoding = 'async';
                    icon.loading = 'lazy';
                    icon.addEventListener('error', () => {
                        if (showingHistory) icon.replaceWith(historyIcon());
                        else icon.remove();
                    }, { once: true });
                    icon.src = image;
                    option.append(icon);
                } else if (showingHistory) option.append(historyIcon());
                option.append(element('strong', 'earnix-search-title', title));
                if (type) option.append(element('span', 'earnix-search-type', type));
                if (summary) option.append(element('span', 'earnix-search-summary', summary));
                row.append(option);
                if (showingHistory) {
                    const remove = element('button', 'earnix-search-remove', '×');
                    remove.type = 'button';
                    remove.setAttribute('aria-label', `حذف «${title}» از تاریخچه`);
                    remove.addEventListener('click', () => {
                        const key = termKey(title);
                        saveHistory(readHistory().filter(entry => termKey(entry.term) !== key));
                        if (document.activeElement === input) schedule();
                        else input.focus();
                    });
                    row.append(remove);
                }
                return row;
            });
            list.replaceChildren(...nodes);
            list.classList.toggle('earnix-search-history-list', showingHistory);
            options = nodes.map(row => row.firstElementChild);
            list.hidden = !options.length;
            list.setAttribute('aria-label', showingHistory ? 'جست‌وجوهای اخیر' : 'نتایج پیشنهادی جست‌وجو');
            const url = new URL(form.action);
            url.searchParams.set(input.name, term);
            all.href = url.href;
            all.hidden = showingHistory;
            clear.hidden = !showingHistory;
            panel.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            status.textContent = message;
        }

        function showResults(term, rows) {
            const image = exactImage(term, rows);
            if (image) {
                const key = termKey(term);
                const entries = readHistory();
                const entry = entries.find(item => termKey(item.term) === key);
                if (entry && entry.image !== image) {
                    entry.image = image;
                    saveHistory(entries);
                }
            }
            render(term, rows, rows.length ? 'نتایج پیشنهادی' : 'نتیجه‌ای پیدا نشد. عبارت دیگری را امتحان کنید.');
        }

        function schedule() {
            dismiss();
            const term = termFromInput();
            if (!term) {
                const rows = readHistory().map(({ term: title, image }) => {
                    const url = new URL(form.action);
                    url.searchParams.set(input.name, title);
                    return { title, url: url.href, image };
                });
                if (rows.length) render('', rows, 'جست‌وجوهای اخیر');
                return;
            }
            if (!validTerm(term)) return;

            const saved = cache.get(term);
            if (saved && saved.expires > Date.now()) {
                showResults(term, saved.rows);
                return;
            }

            timer = setTimeout(async () => {
                const request = new AbortController();
                pending = request;
                render(term, [], 'در حال جست‌وجو…', true);
                const deadline = setTimeout(() => request.abort(), 10000);
                try {
                    const url = new URL(endpoint);
                    url.searchParams.set('q', term);
                    const response = await fetch(url, { signal: request.signal });
                    if (!response.ok) throw new Error('Search preview unavailable');
                    const rows = await response.json();
                    if (pending !== request) return;
                    cache.delete(term);
                    if (cache.size >= 24) cache.delete(cache.keys().next().value);
                    cache.set(term, { rows, expires: Date.now() + 120000 });
                    showResults(term, rows);
                } catch {
                    if (pending === request) render(term, [], 'پیش‌نمایش در دسترس نیست.');
                } finally {
                    clearTimeout(deadline);
                    if (pending === request) pending = null;
                }
            }, 300);
        }

        input.addEventListener('focus', schedule);
        input.addEventListener('click', () => { if (panel.hidden && !termFromInput()) schedule(); });
        form.addEventListener('submit', () => remember(termFromInput()));
        all.addEventListener('click', () => remember(termFromInput()));
        clear.addEventListener('click', () => {
            saveHistory([]);
            dismiss();
            input.focus();
        });
        input.addEventListener('input', event => { if (!event.isComposing) schedule(); });
        input.addEventListener('compositionstart', dismiss);
        input.addEventListener('compositionend', schedule);
        input.addEventListener('keydown', event => {
            if (panel.hidden || event.isComposing || !options.length) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const last = options.length - 1;
                select(event.key === 'ArrowDown' ? Math.min(active + 1, last) : (active < 0 ? last : active - 1));
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                options[active].click();
            }
        });
        form.addEventListener('focusout', event => {
            if (event.relatedTarget && !form.contains(event.relatedTarget)) dismiss();
        });
        form.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || panel.hidden || event.isComposing) return;
            event.preventDefault();
            dismiss();
        });
        document.addEventListener('pointerdown', event => {
            if (event.target !== input && !panel.contains(event.target)) dismiss();
        });

        if (document.activeElement === input) schedule();
    }

    document.querySelectorAll('form.elementor-search-form, form.earnix-results-form').forEach((form, index) => {
        const input = form.querySelector('input[type="search"][name="s"]');
        if (input) form.addEventListener('focusin', () => connect(form, input, index), { once: true });
    });
})();
