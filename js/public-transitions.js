(() => {
    const content = document.querySelector('[data-public-page-content]');
    const root = document.documentElement;
    const current = new URL(location.href);
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

    function publicPage(url) {
        if (url?.origin !== current.origin) return null;
        if (['/login', '/login.php'].includes(url.pathname)) return 'login';
        if (['/', '/index.php'].includes(url.pathname)) return 'home';
        return null;
    }

    function isPeer(href) {
        const page = href && publicPage(new URL(href));
        return Boolean(page && page !== publicPage(current));
    }

    function focusHeading() {
        if (!current.hash || current.hash === '#home') {
            content.querySelector('h1')?.focus({ preventScroll: true });
        }
    }

    window.addEventListener('pageswap', (event) => {
        const destination = event.activation?.entry?.url;
        if (reducedMotion.matches || (destination && !isPeer(destination))) event.viewTransition?.skipTransition();
    });

    window.addEventListener('pagereveal', (event) => {
        const activation = window.navigation?.activation;
        if (!isPeer(activation?.from?.url || document.referrer)) {
            event.viewTransition?.skipTransition();
            return;
        }
        if (reducedMotion.matches) event.viewTransition?.skipTransition();
        else if (event.viewTransition) root.classList.add('is-public-transition');
        const historyNavigation = activation?.navigationType === 'traverse' ||
            performance.getEntriesByType('navigation')[0]?.type === 'back_forward';
        if (!historyNavigation) focusHeading();
    });

    if ('onpagereveal' in window) return;

    if (isPeer(document.referrer) && performance.getEntriesByType('navigation')[0]?.type === 'navigate') {
        if (!reducedMotion.matches) {
            root.classList.add('is-public-transition');
            content.classList.add('is-entering');
        }
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted) focusHeading();
        }, { once: true });
    }

    let leaveTimer;
    window.addEventListener('pageshow', (event) => {
        clearTimeout(leaveTimer);
        if (event.persisted) content.classList.remove('is-leaving', 'is-entering');
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || reducedMotion.matches ||
            event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href]');
        if (!link || (link.target && link.target !== '_self') ||
            link.hasAttribute('download') || link.getAttribute('href').startsWith('#') ||
            !isPeer(link.href)) return;
        event.preventDefault();
        clearTimeout(leaveTimer);
        content.classList.remove('is-entering');
        content.classList.add('is-leaving');
        leaveTimer = setTimeout(() => location.assign(link.href), 220);
    });
})();
