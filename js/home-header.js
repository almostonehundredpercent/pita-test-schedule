(() => {
    const header = document.querySelector('.home-hero .site-header');
    if (!header) return;

    const cue = document.querySelector('.pressure-hero__scroll');
    const content = document.querySelector('.pressure-hero .hero-inner');
    const measure = () => {
        document.body.style.setProperty('--header-h', header.offsetHeight + 'px');
        if (cue && content) {
            const gap = cue.getBoundingClientRect().top - content.getBoundingClientRect().bottom;
            cue.classList.toggle('is-clear', gap >= 12);
        }
    };
    let frame = 0;
    const sync = () => {
        frame = 0;
        header.classList.toggle('is-scrolled', window.scrollY >= 40);
        cue?.classList.toggle('is-past-cue', window.scrollY > 80);
    };
    window.addEventListener('scroll', () => {
        if (!frame) frame = requestAnimationFrame(sync);
    }, { passive: true });
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(measure);
        observer.observe(header);
        if (content) observer.observe(content);
    }
    window.addEventListener('pageshow', sync);
    window.addEventListener('resize', measure, { passive: true });
    document.fonts?.ready.then(measure);
    measure();
    sync();
})();
