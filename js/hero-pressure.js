(() => {
    const hero = document.querySelector('.pressure-hero');
    const title = hero?.querySelector('[data-pressure-title]');
    if (!title) return;

    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const label = title.textContent.trim();
    const spoken = document.createElement('span');
    spoken.className = 'visually-hidden';
    spoken.textContent = label;
    const visual = document.createElement('span');
    visual.setAttribute('aria-hidden', 'true');
    const letters = [];
    label.split(/\s+/).forEach((word, index) => {
        if (index) visual.append(' ');
        const wrapper = document.createElement('span');
        wrapper.className = 'pressure-hero__word';
        for (const character of word) {
            const cell = document.createElement('span');
            cell.className = 'pressure-hero__letter';
            cell.dataset.letter = character;
            const glyph = document.createElement('span');
            glyph.textContent = character;
            cell.append(glyph);
            wrapper.append(cell);
            letters.push({ cell, glyph });
        }
        visual.append(wrapper);
    });
    title.replaceChildren(spoken, visual);

    let bounds, pageTop, visible = false, frame = 0, pointer = null, x, y;
    const measure = () => {
        bounds = hero.getBoundingClientRect();
        pageTop = bounds.top + window.scrollY;
        for (const letter of letters) {
            const rect = letter.cell.getBoundingClientRect();
            letter.x = rect.left - bounds.left + rect.width / 2;
            letter.y = rect.top - bounds.top + rect.height / 2;
        }
    };
    const animate = (time) => {
        const targetX = pointer?.x ?? (0.5 + 0.38 * Math.sin(time / 1700)) * bounds.width;
        const targetY = pointer?.y ?? (0.5 + 0.28 * Math.sin(time / 850)) * bounds.height;
        x = x === undefined ? targetX : x + (targetX - x) * .12;
        y = y === undefined ? targetY : y + (targetY - y) * .12;
        for (const letter of letters) {
            const pressure = Math.max(0, 1 - Math.hypot(x - letter.x, y - letter.y) / 240) ** 2;
            letter.glyph.style.fontWeight = String(Math.round(200 + 700 * pressure));
            letter.glyph.style.opacity = (0.35 + 0.65 * pressure).toFixed(3);
        }
        frame = requestAnimationFrame(animate);
    };
    const sync = () => {
        if (!visible || motion.matches || document.hidden) {
            cancelAnimationFrame(frame);
            frame = 0;
            if (motion.matches) for (const { glyph } of letters) {
                glyph.style.fontWeight = '';
                glyph.style.opacity = '';
            }
        } else if (!frame) {
            measure();
            frame = requestAnimationFrame(animate);
        }
    };

    hero.addEventListener('pointermove', (event) => {
        if (event.pointerType !== 'mouse' || motion.matches) return;
        pointer = { x: event.clientX - bounds.left, y: event.pageY - pageTop };
    }, { passive: true });
    hero.addEventListener('pointerleave', () => { pointer = null; });
    hero.addEventListener('animationend', measure);
    window.addEventListener('resize', measure, { passive: true });
    document.fonts?.ready.then(measure);
    motion.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
    if ('ResizeObserver' in window) new ResizeObserver(measure).observe(hero);
    if ('IntersectionObserver' in window) new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        sync();
    }).observe(hero);
    measure();
    hero.classList.add('is-pressure-ready');
})();
