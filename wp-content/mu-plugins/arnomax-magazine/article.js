(() => {
    const article = document.querySelector('.arnomax-blog-content');
    const indicator = document.querySelector('.arnomax-blog-progress span');
    if (!article || !indicator) return;

    let frame = 0;
    const update = () => {
        frame = 0;
        const bounds = article.getBoundingClientRect();
        const start = Math.min(120, window.innerHeight * 0.2);
        const distance = Math.max(1, bounds.height - window.innerHeight + start);
        const progress = bounds.top > start ? 0
            : bounds.bottom <= window.innerHeight ? 1
            : Math.min(1, (start - bounds.top) / distance);
        indicator.style.transform = `scaleX(${progress})`;
    };
    const queue = () => {
        if (!frame) frame = requestAnimationFrame(update);
    };
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    queue();
})();
