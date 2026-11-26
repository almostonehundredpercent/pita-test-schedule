(() => {
    const storageKey = 'pita-site-theme';
    const root = document.documentElement;
    const allowedModes = new Set(['light', 'dark']);

    let savedMode = null;
    try {
        savedMode = localStorage.getItem(storageKey);
    } catch (_) {
        // The site remains usable when storage is disabled.
    }

    let mode = allowedModes.has(savedMode) ? savedMode : 'light';
    root.dataset.theme = mode;
    root.style.colorScheme = mode;

    if (!document.getElementById('pita-theme-mode-styles')) {
        const stylesheet = document.createElement('link');
        stylesheet.id = 'pita-theme-mode-styles';
        stylesheet.rel = 'stylesheet';
        stylesheet.href = '/css/theme-mode.min.css?v=24';
        document.head.appendChild(stylesheet);
    }

    const createControl = () => {
        if (document.querySelector('.pita-theme-control')) return;

        const control = document.createElement('div');
        control.className = 'pita-theme-control';
        control.dataset.mode = mode;
        control.innerHTML = `
            <button class="pita-theme-switch" type="button" role="switch"
                aria-checked="${mode === 'dark'}" aria-label="Switch to dark mode">
                <span class="pita-theme-scene pita-theme-scene--day" aria-hidden="true">
                    <span class="pita-theme-cloud"></span>
                </span>
                <span class="pita-theme-scene pita-theme-scene--night" aria-hidden="true">
                    <span class="pita-theme-star pita-theme-star--one"></span>
                    <span class="pita-theme-star pita-theme-star--two"></span>
                    <span class="pita-theme-star pita-theme-star--three"></span>
                </span>
                <span class="pita-theme-thumb" aria-hidden="true">
                    <svg class="pita-theme-sun" viewBox="0 0 24 24" focusable="false">
                        <circle cx="12" cy="12" r="4.4" fill="currentColor" />
                        <path d="M12 1.8v2.1m0 16.2v2.1M1.8 12h2.1m16.2 0h2.1M4.78 4.78l1.5 1.5m11.44 11.44 1.5 1.5m0-14.44-1.5 1.5M6.28 17.72l-1.5 1.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <svg class="pita-theme-moon" viewBox="0 0 24 24" focusable="false">
                        <path d="M19.2 15.4A8.2 8.2 0 0 1 8.6 4.8a8.3 8.3 0 1 0 10.6 10.6Z" fill="currentColor" />
                        <path d="m16.7 4.1.5 1.4 1.4.5-1.4.5-.5 1.4-.5-1.4-1.4-.5 1.4-.5.5-1.4Z" fill="currentColor" />
                    </svg>
                </span>
            </button>
        `;

        const switchButton = control.querySelector('.pita-theme-switch');
        const updateControl = () => {
            const isDark = mode === 'dark';
            control.dataset.mode = mode;
            switchButton.setAttribute('aria-checked', String(isDark));
            switchButton.setAttribute('aria-label', isDark ? 'Switch to day mode' : 'Switch to night mode');
        };

        updateControl();

        const toggleMode = () => {
            mode = mode === 'dark' ? 'light' : 'dark';
            root.dataset.theme = mode;
            root.style.colorScheme = mode;
            updateControl();
            try {
                localStorage.setItem(storageKey, mode);
            } catch (_) {
                // The current page still changes even if storage is disabled.
            }
        };

        let transitionActive = false;
        switchButton.addEventListener('click', () => {
            if (transitionActive) return;
            if (!document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                toggleMode();
                return;
            }

            const bounds = switchButton.getBoundingClientRect();
            const x = bounds.left + bounds.width / 2;
            const y = bounds.top + bounds.height / 2;
            const radius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y)
            );

            root.style.setProperty('--pita-reveal-center', `${x}px ${y}px`);
            root.style.setProperty('--pita-reveal-radius', `${Math.ceil(radius)}px`);
            root.classList.add('pita-theme-reveal');
            transitionActive = true;

            document.startViewTransition(toggleMode).finished.then(cleanup, cleanup);

            function cleanup() {
                transitionActive = false;
                root.classList.remove('pita-theme-reveal');
                root.style.removeProperty('--pita-reveal-center');
                root.style.removeProperty('--pita-reveal-radius');
            }
        });

        const host = document.querySelector('.site-header .header-inner')
            || document.querySelector('.login-header-inner')
            || document.querySelector('#header')
            || document.querySelector('header');
        if (host) {
            control.classList.add('pita-theme-control--in-header');
            const navigation = host.querySelector('.main-navigation, .login-nav');
            const headerContext = host.querySelector('.header-context');
            if (navigation) {
                let actions = host.querySelector('.pita-header-actions');
                if (!actions) {
                    actions = document.createElement('div');
                    actions.className = 'pita-header-actions';
                    navigation.before(actions);
                    actions.appendChild(navigation);
                }
                if (host.closest('[data-theme-before-nav]')) {
                    actions.prepend(control);
                } else {
                    actions.appendChild(control);
                }
            } else if (headerContext) {
                const actions = document.createElement('div');
                actions.className = 'pita-header-actions';
                headerContext.before(actions);
                const sidebarToggle = host.querySelector('.toggle-sidebar-btn');
                actions.append(headerContext);
                if (sidebarToggle) actions.append(sidebarToggle);
                actions.append(control);
            } else {
                const sidebarToggle = host.querySelector('.toggle-sidebar-btn');
                if (sidebarToggle) {
                    const actions = document.createElement('div');
                    actions.className = 'pita-header-actions';
                    host.appendChild(actions);
                    actions.append(sidebarToggle, control);
                } else {
                    host.appendChild(control);
                }
            }
        } else {
            control.classList.add('pita-theme-control--floating');
            document.body.appendChild(control);
        }
    };

    if (document.body) {
        createControl();
    } else {
        document.addEventListener('DOMContentLoaded', createControl, { once: true });
    }

    window.addEventListener('storage', (event) => {
        if (event.key !== storageKey || !allowedModes.has(event.newValue)) return;
        mode = event.newValue;
        root.dataset.theme = mode;
        root.style.colorScheme = mode;
        const control = document.querySelector('.pita-theme-control');
        if (!control) return;
        control.dataset.mode = mode;
        const switchButton = control.querySelector('.pita-theme-switch');
        switchButton.setAttribute('aria-checked', String(mode === 'dark'));
        switchButton.setAttribute('aria-label', mode === 'dark' ? 'Switch to day mode' : 'Switch to night mode');
    });
})();

const deploymentRefreshScript = document.createElement('script');
deploymentRefreshScript.src = '/js/deployment-refresh.js?v=2';
document.head.appendChild(deploymentRefreshScript);
