(() => {
    const header = document.querySelector('.home-hero .site-header');
    if (!header) return;

    const measure = () => {
        document.body.style.setProperty('--header-h', header.offsetHeight + 'px');
    };
    let frame = 0;
    const sync = () => {
        frame = 0;
        header.classList.toggle('is-scrolled', window.scrollY >= 40);
    };
    window.addEventListener('scroll', () => {
        if (!frame) frame = requestAnimationFrame(sync);
    }, { passive: true });
    if ('ResizeObserver' in window) new ResizeObserver(measure).observe(header);
    else window.addEventListener('resize', measure, { passive: true });
    measure();
    sync();
})();
