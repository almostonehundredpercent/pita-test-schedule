(() => {
    if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const observer = new IntersectionObserver((entries) => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting) continue;
            target.classList.replace('is-section-pending', 'is-section-revealed');
            observer.unobserve(target);
        }
    }, { threshold: .15 });

    for (const section of document.querySelectorAll('.pita-editorial')) {
        section.querySelectorAll('[data-section-reveal]').forEach((element, index) => {
            element.style.setProperty('--section-delay', (index * 80) + 'ms');
            element.classList.add('is-section-pending');
            observer.observe(element);
        });
    }
})();
