if (!window.bootstrap?.Collapse) {
    document.querySelectorAll('#sidebar [data-bs-toggle="collapse"]').forEach((link) => {
        const panel = document.getElementById(link.dataset.bsTarget.slice(1));
        if (!panel) return;

        link.setAttribute('aria-expanded', String(panel.classList.contains('show')));
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const expanded = panel.classList.toggle('show');
            link.classList.toggle('collapsed', !expanded);
            link.setAttribute('aria-expanded', String(expanded));
        });
    });
}

if (!document.querySelector('script[src="../js/main.js"]')) {
    document.querySelector('.toggle-sidebar-btn')?.addEventListener('click', () => {
        document.body.classList.toggle('toggle-sidebar');
    });
}

if (!window.bootstrap?.Alert) {
    document.querySelectorAll('[data-bs-dismiss="alert"]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.alert')?.remove());
    });
}
