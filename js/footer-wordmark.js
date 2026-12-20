(() => {
    const footer = document.querySelector('.pita-footer');
    if (!footer) return;

    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const clock = footer.querySelector('[data-footer-clock]');
    const formatter = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    });
    const tick = () => { clock.textContent = formatter.format(new Date()); };
    tick();
    setInterval(tick, 15000);

    const top = footer.querySelector('[data-footer-top]');
    top.hidden = false;
    top.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: reducedMotion.matches ? 'instant' : 'smooth' });
    });

    const mark = footer.querySelector('.pita-footer__wordmark');
    const measure = mark.querySelector('.pita-footer__measure');
    const fit = () => {
        const width = measure.getBoundingClientRect().width;
        if (width && mark.clientWidth) {
            mark.style.setProperty('--wordmark-size', (Math.floor(mark.clientWidth / width * 10000) / 100) + 'px');
        }
    };
    fit();
    if ('ResizeObserver' in window) new ResizeObserver(fit).observe(mark);
    else window.addEventListener('resize', fit);
    document.fonts?.ready.then(fit);

    const hover = matchMedia('(hover: hover) and (pointer: fine)');
    mark.addEventListener('pointermove', (event) => {
        if (!hover.matches || reducedMotion.matches || event.pointerType === 'touch') return;
        const bounds = mark.getBoundingClientRect();
        mark.style.setProperty('--wx', (event.clientX - bounds.left) + 'px');
        mark.style.setProperty('--wy', (event.clientY - bounds.top) + 'px');
    }, { passive: true });

    if (!reducedMotion.matches && 'IntersectionObserver' in window) {
        const letters = mark.querySelector('.pita-footer__letters');
        letters.classList.add('is-reveal-pending');
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.intersectionRatio < .25) return;
            letters.classList.replace('is-reveal-pending', 'is-revealed');
            observer.disconnect();
        }, { threshold: .25 });
        observer.observe(mark);
    }
})();
