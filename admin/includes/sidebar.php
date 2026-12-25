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

<aside id="sidebar" class="sidebar pita-admin-sidebar" aria-label="Administration navigation" data-admin-csrf-token="<?= htmlspecialchars((string)($_SESSION['admin_csrf_token'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">

    <a href="/admin/dashboard.php" class="sidebar-brand" aria-label="Polytechnic Institute of Tabaco, Smart Class Scheduling">
        <img src="../assets/img/pita-optimized.png" alt="" width="32" height="32">
        <span>
            <strong>Polytechnic Institute of Tabaco</strong>
            <small>Smart Class Scheduling</small>
        </span>
    </a>

    <?php
    $sidebarIcons = [
            'schedule-workflow' => 'M4 6h16v15H4z M4 10h16 M8 3v5 M16 3v5 M9 14h1m4 0h1m-6 3h1m4 0h1',
            'instructor-availability' => 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z M12 6v6l4 2',
            'faculty-preferences' => 'M4 6h4m4 0h8M4 12h9m4 0h3M4 18h2m4 0h10M8 4v4m5 2v4m-7 2v4',
            'term-timetables' => 'M6 9V3h12v6 M6 17H3V9h18v8h-3 M6 14h12v7H6z M17 12h1',
            'academic-years' => 'M4 6h16v15H4z M4 10h16 M8 3v5 M16 3v5',
            'semesters' => 'm12 3 9 5-9 5-9-5z M3 12l9 5 9-5 M3 16l9 5 9-5',
            'programs' => 'm2 9 10-5 10 5-10 5z M6 11v6q6 4 12 0v-6 M22 9v6',
            'year-levels' => 'M3 20h18 M5 20v-5h4v5m2 0V9h4v11m2 0V4h4v16',
            'subjects' => 'M12 6q-4-4-9-2v15q5-2 9 2 4-4 9-2V4q-5-2-9 2v15',
            'program-subjects' => 'm3 6 2 2 3-4m-5 9 2 2 3-4m-5 9 2 2 3-4M11 6h10m-10 7h10m-10 7h10',
            'instructors' => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z M4 21v-2a8 6 0 0 1 16 0v2',
            'sections' => 'M4 4h6v6H4z M14 4h6v6h-6z M4 14h6v6H4z M14 14h6v6h-6z',
            'rooms' => 'M4 21h16 M7 21V4h10v17 M13 12h1',
    ];
    ?>

    <nav class="sidebar-scroll" aria-label="Administration sections">
    <ul class="sidebar-nav" id="sidebar-nav">

        <?php foreach ([
            'Scheduling' => ['schedule-workflow'=>'Weekly timetable','instructor-availability'=>'Faculty hours','faculty-preferences'=>'Faculty Teaching Assignments','term-timetables'=>'View & print schedules'],
            'Academic setup' => ['academic-years'=>'Academic years','semesters'=>'Semesters','programs'=>'Programs','year-levels'=>'Year levels','subjects'=>'Subjects','program-subjects'=>'Curriculum'],
            'Resources' => ['instructors'=>'Faculty','sections'=>'Blocks','rooms'=>'Rooms']
        ] as $group => $pages): ?>
          <li class="nav-heading"><?= htmlspecialchars($group) ?></li>
          <?php foreach ($pages as $route => $label): $here = $currentPage === $route.'.php'; ?>
            <li class="nav-item"><a class="nav-link <?= $here ? 'active' : 'collapsed' ?>" href="/admin/<?= $route ?>" <?= $here ? 'aria-current="page"' : '' ?>><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?= $sidebarIcons[$route] ?>"/></svg><span><?= htmlspecialchars($label) ?></span></a></li>
          <?php endforeach; ?>
        <?php endforeach; ?>
    </ul>
    </nav>

    <div class="sidebar-footer">
        <a class="nav-link collapsed text-danger" href="/logout.php">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10 4H4v16h6 M9 12h12m-4-4 4 4-4 4"/></svg>
            <span>Logout</span>
        </a>
    </div>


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
<div class="pita-sidebar-overlay" aria-hidden="true"></div>
<link rel="stylesheet" href="/css/admin-sidebar.css?v=2">
<script src="/js/admin-sidebar.js?v=1" defer></script>
<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=39">
<script src="../js/loading.js?v=3" defer></script>
