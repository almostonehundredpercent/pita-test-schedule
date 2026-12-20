(() => {
    const sidebar = document.querySelector('.pita-admin-sidebar');
    const toggle = document.querySelector('#header .toggle-sidebar-btn');
    const overlay = document.querySelector('.pita-sidebar-overlay');
    if (!sidebar || !toggle || !overlay) return;

    const mobile = matchMedia('(max-width: 1023.98px)');
    const body = document.body;
    const isOpen = () => body.classList.contains('pita-sidebar-open');
    const links = () => [...sidebar.querySelectorAll('a[href]')];

    function setOpen(open, restoreFocus = true) {
        body.classList.toggle('pita-sidebar-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
        sidebar.inert = mobile.matches && !open;
        if (open) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
            (sidebar.querySelector('[aria-current="page"]') || links()[0]).focus();
        } else {
            sidebar.removeAttribute('role');
            sidebar.removeAttribute('aria-modal');
            if (restoreFocus && mobile.matches) toggle.focus();
        }
    }

    toggle.setAttribute('aria-controls', sidebar.id);
    if (toggle.tagName !== 'BUTTON') {
        toggle.setAttribute('role', 'button');
        toggle.tabIndex = 0;
        toggle.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            if (mobile.matches) setOpen(!isOpen());
        });
    }

    // Intercept the legacy template toggle only for this sidebar.
    toggle.addEventListener('click', (event) => {
        event.stopImmediatePropagation();
        if (mobile.matches) setOpen(!isOpen());
    }, true);
    overlay.addEventListener('click', () => setOpen(false));
    sidebar.addEventListener('click', (event) => {
        if (isOpen() && event.target.closest('a[href]')) setOpen(false);
    });
    document.addEventListener('focusin', (event) => {
        if (isOpen() && !sidebar.contains(event.target)) links()[0].focus();
    });
    document.addEventListener('keydown', (event) => {
        if (!isOpen()) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
            return;
        }
        if (event.key !== 'Tab') return;
        const items = links();
        const first = items[0];
        const last = items.at(-1);
        if (event.shiftKey ? document.activeElement === first : document.activeElement === last) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        }
    });
    mobile.addEventListener('change', () => setOpen(false, sidebar.contains(document.activeElement)));
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) setOpen(false, false);
    });
    setOpen(false, false);
})();
