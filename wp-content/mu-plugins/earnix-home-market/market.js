(() => {
    const section = document.getElementById('earnix-home-market');
    if (!section) return;

    const grid = section.querySelector('[data-emw-grid]');
    const chosen = new Map();
    let update;

    function hideBrokenLogos() {
        for (const logo of grid.querySelectorAll('.emw-asset-logo')) {
            if (logo.complete && !logo.naturalWidth) logo.hidden = true;
        }
    }

    grid.addEventListener('error', (event) => {
        if (event.target.matches('.emw-asset-logo')) event.target.hidden = true;
    }, true);
    hideBrokenLogos();

    function select(button) {
        const card = button.closest('.emw-card');
        const id = button.getAttribute('aria-controls');
        for (const tab of card.querySelectorAll('[data-emw-tab]')) {
            tab.setAttribute('aria-pressed', String(tab === button));
        }
        for (const pane of card.querySelectorAll('[data-emw-pane]')) {
            pane.hidden = pane.id !== id;
        }
    }

    section.addEventListener('click', (event) => {
        const button = event.target.closest('[data-emw-tab]');
        if (!button) return;
        chosen.set(button.closest('.emw-card').getAttribute('aria-labelledby'), button.getAttribute('aria-controls'));
        select(button);
    });

    function renderUpdate() {
        if (!update || grid.contains(document.activeElement)) return;
        grid.innerHTML = update.html;
        hideBrokenLogos();
        section.dataset.emwVersion = String(update.version);
        update = null;
        for (const button of grid.querySelectorAll('[data-emw-tab]')) {
            const card = button.closest('.emw-card');
            if (chosen.get(card.getAttribute('aria-labelledby')) === button.getAttribute('aria-controls')) select(button);
        }
    }

    grid.addEventListener('focusout', () => queueMicrotask(renderUpdate));

    async function refresh(attempt = 0) {
        try {
            const url = new URL(section.dataset.emwEndpoint, document.baseURI);
            url.searchParams.set('version', section.dataset.emwVersion);
            const response = await fetch(url, {headers: {Accept: 'application/json'}});
            if (!response.ok) return;
            const data = await response.json();
            if (Number(data.version) > Number(section.dataset.emwVersion) && typeof data.html === 'string') {
                update = data;
                renderUpdate();
            }
            if (data.pending && attempt < 2) {
                window.setTimeout(() => refresh(attempt + 1), attempt === 0 ? 9000 : 16000);
            }
        } catch {
            // The server-rendered news and last available quotes remain usable.
        }
    }

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();
            refresh();
        }, {rootMargin: '220px'});
        observer.observe(section);
    } else {
        refresh();
    }
})();
