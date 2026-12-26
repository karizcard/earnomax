(() => {
    const shelf = document.querySelector('.arnomax-blog-shelf');
    if (!shelf) return;

    const viewport = shelf.querySelector('.arnomax-blog-viewport');
    const grid = shelf.querySelector('.arnomax-blog-grid');
    const pagination = shelf.querySelector('.arnomax-blog-pagination');
    const count = shelf.querySelector('[data-arnomax-blog-count]');
    const status = shelf.querySelector('[data-arnomax-blog-status]');
    let activeRequest;

    async function showPage(href, fromHistory = false) {
        activeRequest?.abort();
        const request = new AbortController();
        activeRequest = request;
        const timeout = setTimeout(() => request.abort('timeout'), 12000);
        grid.setAttribute('aria-busy', 'true');
        status.textContent = 'در حال بارگیری مقاله‌ها…';

        try {
            const url = new URL(href);
            url.searchParams.set('mag_fragment', '1');
            url.hash = '';
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Article request failed');
            const data = await response.json();
            if (!data.cards?.trim() || typeof data.pagination !== 'string'
                || typeof data.count !== 'string' || typeof data.url !== 'string') {
                throw new Error('Article response is invalid');
            }
            if (!fromHistory) {
                if (!history.state?.arnomaxMagazine) {
                    history.replaceState({ ...history.state, arnomaxMagazine: true }, '');
                }
                history.pushState({ arnomaxMagazine: true }, '', data.url);
            }
            grid.innerHTML = data.cards;
            pagination.innerHTML = data.pagination;
            pagination.hidden = !data.pagination.trim();
            count.textContent = data.count;
            viewport.scrollTop = 0;
            viewport.focus({ preventScroll: true });
            if (!fromHistory) viewport.scrollIntoView({ block: 'nearest' });
            const page = pagination.querySelector('[aria-current="page"]')?.textContent.trim() || '۱';
            status.textContent = 'صفحهٔ ' + page + ' مقاله‌ها نمایش داده شد.';
        } catch {
            if (activeRequest === request) {
                if (fromHistory) location.reload();
                else location.assign(href);
            }
        } finally {
            clearTimeout(timeout);
            if (activeRequest === request) {
                grid.removeAttribute('aria-busy');
                activeRequest = undefined;
            }
        }
    }

    pagination.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        showPage(link.href);
    });

    window.addEventListener('popstate', event => {
        if (event.state?.arnomaxMagazine) showPage(location.href, true);
    });
})();
