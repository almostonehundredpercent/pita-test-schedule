(() => {
    const header = document.querySelector('.admin-workspace-header');
    if (!header) return;
    const update = () => header.classList.toggle('is-scrolled', window.scrollY > 0);
    window.addEventListener('scroll', update, { passive: true });
    window.addEventListener('pageshow', update);
    update();
})();
