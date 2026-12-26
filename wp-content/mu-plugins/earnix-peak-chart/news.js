(() => {
    const assetRoot = new URL('news/', document.currentScript.src);
    // Pexels photo IDs: macro 10149619, Bitcoin 20510062, gold 386318, stocks 38782894.
    const photos = {
        '33edcf8e': 'macro-economy.jpg',
        '40da1d8a': 'bitcoin.jpg',
        '54afeb8f': 'gold-bullion.jpg',
        '402b9876': 'stock-market.jpg',
    };

    document.querySelectorAll('.ex-news-grid .ex-card[data-id]').forEach((card) => {
        const filename = photos[card.dataset.id];
        const media = card.querySelector('.ex-news-media');
        if (!filename || !media) return;

        const photo = document.createElement('img');
        photo.alt = '';
        photo.loading = 'lazy';
        photo.decoding = 'async';
        photo.src = new URL(filename, assetRoot).href;
        media.append(photo);
    });
})();
