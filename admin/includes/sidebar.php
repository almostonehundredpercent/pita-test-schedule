<?php

$currentPage = basename($_SERVER['PHP_SELF']);

?>

<div id="pita-page-loader" class="pita-page-loader" role="status" aria-live="polite" aria-busy="true">
    <div class="pita-loading-card">
        <img class="pita-loading-logo" src="/assets/img/pita-optimized.png" width="56" height="56" alt="Polytechnic Institute of Tabaco">
        <span class="pita-loading-spinner" aria-hidden="true"></span>
        <p class="pita-loading-message">Loading Smart Class Scheduling…</p>
        <p class="pita-loading-note">First visits may take up to a minute while the free service starts.</p>
    </div>
</div>
<div id="pita-navigation-progress" class="pita-navigation-progress" aria-hidden="true"></div>
<p id="pita-navigation-status" class="pita-navigation-status" role="status" aria-live="polite"></p>
<div id="pita-action-loader" class="pita-action-loader" role="status" aria-live="polite" aria-busy="false" tabindex="-1" hidden>
    <div class="pita-loading-card pita-loading-card--schedule">
        <img class="pita-loading-logo" src="/assets/img/pita-optimized.png" width="56" height="56" alt="">
        <span class="pita-loading-spinner" aria-hidden="true"></span>
        <p id="pita-action-message" class="pita-loading-message">Working…</p>
        <ol class="pita-loading-stages" aria-hidden="true">
            <li class="is-current"><span class="pita-loading-stage-number">1</span><span>Check</span></li>
            <li><span class="pita-loading-stage-number">2</span><span>Match</span></li>
            <li><span class="pita-loading-stage-number">3</span><span>Check fit</span></li>
            <li><span class="pita-loading-stage-number">4</span><span>Prepare</span></li>
        </ol>
        <div class="pita-loading-progress-track" role="progressbar" aria-label="Schedule generation in progress" aria-valuetext="In progress">
            <span aria-hidden="true"></span>
        </div>
        <p id="pita-action-note" class="pita-loading-note" hidden></p>
    </div>
</div>

<aside id="sidebar" class="sidebar" data-admin-csrf-token="<?= htmlspecialchars((string)($_SESSION['admin_csrf_token'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

    <a href="/admin/dashboard.php" class="sidebar-brand" aria-label="Polytechnic Institute of Tabaco, Smart Class Scheduling">
        <img src="../assets/img/pita-optimized.png" alt="" width="42" height="42">
        <span>
            <strong>Polytechnic Institute of Tabaco</strong>
            <small>Smart Class Scheduling</small>
        </span>
    </a>

    <ul class="sidebar-nav" id="sidebar-nav">

        <?php foreach ([
            'Scheduling' => ['schedule-workflow'=>'Weekly timetable','instructor-availability'=>'Faculty hours','faculty-preferences'=>'Faculty Teaching Assignments','term-timetables'=>'View & print schedules'],
            'Academic setup' => ['academic-years'=>'Academic years','semesters'=>'Semesters','programs'=>'Programs','year-levels'=>'Year levels','subjects'=>'Subjects','program-subjects'=>'Curriculum'],
            'Resources' => ['instructors'=>'Faculty','sections'=>'Blocks','rooms'=>'Rooms']
        ] as $group => $pages): ?>
          <li class="nav-heading"><?= htmlspecialchars($group) ?></li>
          <?php foreach ($pages as $route => $label): $here = $currentPage === $route.'.php'; ?>
            <li class="nav-item"><a class="nav-link <?= $here ? 'active' : 'collapsed' ?>" href="/admin/<?= $route ?>" <?= $here ? 'aria-current="page"' : '' ?>><i class="bi bi-<?= $here ? 'circle-fill' : 'circle' ?>" aria-hidden="true"></i><span><?= htmlspecialchars($label) ?></span></a></li>
          <?php endforeach; ?>
        <?php endforeach; ?>
        <li class="nav-item mt-3">

            <a
                class="nav-link collapsed text-danger"
                href="/logout.php"
            >

                <i class="bi bi-box-arrow-right text-danger"></i>

                <span>
                    Logout
                </span>

            </a>

        </li>

    </ul>


<script>
(() => {
    const csrfToken = document.querySelector('[data-admin-csrf-token]')?.dataset.adminCsrfToken || '';
    if (csrfToken) {
        const addCsrfTokenToForm = (form) => {
            if (!(form instanceof HTMLFormElement) || String(form.method).toUpperCase() !== 'POST') return;
            if (new URL(form.action || window.location.href, window.location.href).origin !== window.location.origin) return;
            if (form.querySelector('input[name="csrf_token"]')) return;

            const tokenInput = document.createElement('input');
            tokenInput.type = 'hidden';
            tokenInput.name = 'csrf_token';
            tokenInput.value = csrfToken;
            form.appendChild(tokenInput);
        };

        document.addEventListener('submit', (event) => addCsrfTokenToForm(event.target), true);

        const nativeFormSubmit = HTMLFormElement.prototype.submit;
        HTMLFormElement.prototype.submit = function () {
            addCsrfTokenToForm(this);
            return nativeFormSubmit.call(this);
        };

        const nativeRequestSubmit = HTMLFormElement.prototype.requestSubmit;
        if (nativeRequestSubmit) {
            HTMLFormElement.prototype.requestSubmit = function (...args) {
                addCsrfTokenToForm(this);
                return nativeRequestSubmit.apply(this, args);
            };
        }

        const nativeFetch = window.fetch.bind(window);
        window.fetch = (input, init = {}) => {
            const method = String(init.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
            const requestUrl = input instanceof Request ? input.url : input;
            const sameOrigin = new URL(requestUrl, window.location.href).origin === window.location.origin;
            if (sameOrigin && method !== 'GET' && method !== 'HEAD') {
                const sourceHeaders = init.headers || (input instanceof Request ? input.headers : undefined);
                const headers = new Headers(sourceHeaders);
                if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', csrfToken);
                init = { ...init, headers };
            }
            return nativeFetch(input, init);
        };

        const nativeOpen = XMLHttpRequest.prototype.open;
        XMLHttpRequest.prototype.open = function (method, url, ...args) {
            this.__pitaRequestMethod = String(method).toUpperCase();
            this.__pitaSameOrigin = new URL(url, window.location.href).origin === window.location.origin;
            return nativeOpen.call(this, method, url, ...args);
        };
        const nativeSend = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (body) {
            if (this.__pitaSameOrigin && this.__pitaRequestMethod && !['GET', 'HEAD'].includes(this.__pitaRequestMethod)) {
                this.setRequestHeader('X-CSRF-Token', csrfToken);
            }
            return nativeSend.call(this, body);
        };
    }

    const sidebar = document.getElementById('sidebar-nav');
    if (!sidebar) return;

    const setExpanded = (toggle, submenu, expanded) => {
        submenu.classList.toggle('show', expanded);
        toggle.classList.toggle('collapsed', !expanded);
        toggle.setAttribute('aria-expanded', String(expanded));
    };

    sidebar.querySelectorAll('.nav-content').forEach((submenu) => {
        const toggle = sidebar.querySelector(
            '[data-sidebar-toggle][data-bs-target="#' + submenu.id + '"]'
        );
        if (toggle && submenu.querySelector('a.active')) {
            setExpanded(toggle, submenu, true);
        }
    });

    sidebar.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-sidebar-toggle]');
        if (!toggle) return;

        event.preventDefault();
        const selector = toggle.getAttribute('data-bs-target');
        const submenu = selector ? sidebar.querySelector(selector) : null;
        if (!submenu) return;

        const willExpand = !submenu.classList.contains('show');
        sidebar.querySelectorAll('.nav-content.show').forEach((openMenu) => {
            if (openMenu === submenu) return;
            const openToggle = sidebar.querySelector(
                '[data-sidebar-toggle][data-bs-target="#' + openMenu.id + '"]'
            );
            if (openToggle) setExpanded(openToggle, openMenu, false);
        });

        setExpanded(toggle, submenu, willExpand);
    });
})();
</script>

</aside>
<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=25">
<script src="../js/loading.js?v=3" defer></script>
<script src="/js/scheduling-steps.js?v=1" defer></script>
