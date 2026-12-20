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
    const letters = mark.querySelector('.pita-footer__letters');
    const context = document.createElement('canvas').getContext('2d');
    const fit = () => {
        if (!mark.clientWidth) return;
        const style = getComputedStyle(measure);
        let width = measure.getBoundingClientRect().width;
        let left = 0;
        if (context && 'letterSpacing' in context) {
            context.font = `${style.fontWeight} 100px ${style.fontFamily}`;
            context.fontKerning = style.fontKerning;
            context.letterSpacing = style.letterSpacing;
            const bounds = context.measureText(measure.textContent);
            const inkWidth = bounds.actualBoundingBoxLeft + bounds.actualBoundingBoxRight;
            if (inkWidth > 0) {
                width = inkWidth;
                left = bounds.actualBoundingBoxLeft;
            }
        }
        if (!width) return;
        const scale = mark.clientWidth / width;
        mark.style.setProperty('--wordmark-size', (scale * 100) + 'px');
        mark.style.setProperty('--wordmark-offset', (left * scale) + 'px');
    };
    fit();
    if ('ResizeObserver' in window) new ResizeObserver(fit).observe(mark);
    else window.addEventListener('resize', fit);
    document.fonts?.ready.then(fit);

    const hover = matchMedia('(hover: hover) and (pointer: fine)');
    mark.addEventListener('pointermove', (event) => {
        if (!hover.matches || reducedMotion.matches || event.pointerType === 'touch') return;
        const bounds = letters.getBoundingClientRect();
        mark.style.setProperty('--wx', (event.clientX - bounds.left) + 'px');
        mark.style.setProperty('--wy', (event.clientY - bounds.top) + 'px');
    }, { passive: true });

    if (!reducedMotion.matches && 'IntersectionObserver' in window) {
        letters.classList.add('is-reveal-pending');
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.intersectionRatio < .25) return;
            letters.classList.replace('is-reveal-pending', 'is-revealed');
            observer.disconnect();
        }, { threshold: .25 });
        observer.observe(mark);
    }
})();
