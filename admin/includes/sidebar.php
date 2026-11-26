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

        <!-- =================================================
             DASHBOARD
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : 'collapsed' ?>"
                href="/admin/dashboard.php"
                <?= $currentPage === 'dashboard.php' ? 'aria-current="page"' : '' ?>
            >

                <i class="bi bi-grid"></i>

                <span>
                    Dashboard
                </span>

            </a>

        </li>


        <li class="nav-item">

            <a href="/admin/schedule-workflow.php"
               class="nav-link primary-schedule-link <?= $currentPage === 'schedule-workflow.php' ? 'active' : 'collapsed' ?>"
               <?= $currentPage === 'schedule-workflow.php' ? 'aria-current="page"' : '' ?>>
                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                <span>Make the schedule</span>
            </a>

        </li>


        <li class="nav-item">
            <a href="/admin/building-preview.php" class="nav-link <?= $currentPage === 'building-preview.php' ? 'active' : 'collapsed' ?>">
                <i class="bi bi-building" aria-hidden="true"></i><span>Building preview</span>
            </a>
        </li>

        <!-- =================================================
             ACADEMIC MANAGEMENT
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link collapsed"
                data-bs-target="#academic-nav"
                data-sidebar-toggle
                aria-controls="academic-nav"
                aria-expanded="false"
                href="#"
            >

                <i class="bi bi-mortarboard"></i>

                <span>
                    Academic Management
                </span>

                <i class="bi bi-chevron-down ms-auto"></i>

            </a>


            <ul
                id="academic-nav"
                class="nav-content collapse"
                data-bs-parent="#sidebar-nav"
            >

                <!-- Programs -->

                <li>

                    <a
                        href="/admin/programs.php"
                        class="<?= $currentPage === 'programs.php' ? 'active' : '' ?>"
                    >

                        <i class="bi bi-circle"></i>

                        <span>
                            Programs
                        </span>

                    </a>

                </li>


                <!-- Year Levels -->

                <li>

                    <a
                        href="/admin/year-levels.php"
                        class="<?= $currentPage === 'year-levels.php' ? 'active' : '' ?>"
                    >

                        <i class="bi bi-circle"></i>

                        <span>
                            Year Levels
                        </span>

                    </a>

                </li>


                <!-- Sections -->

                <li>

                    <a
                        href="/admin/sections.php"
                        class="<?= $currentPage === 'sections.php' ? 'active' : '' ?>"
                    >

                        <i class="bi bi-circle"></i>

                        <span>
                            Sections / Blocks
                        </span>

                    </a>

                </li>


                <!-- Subjects -->

                <li>

                    <a
                        href="/admin/subjects.php"
                        class="<?= $currentPage === 'subjects.php' ? 'active' : '' ?>"
                    >

                        <i class="bi bi-circle"></i>

                        <span>
                            Subjects
                        </span>

                    </a>

                </li>
                

            </ul>

        </li>


        <!-- =================================================
             PEOPLE MANAGEMENT
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link collapsed"
                data-bs-target="#people-nav"
                data-sidebar-toggle
                aria-controls="people-nav"
                aria-expanded="false"
                href="#"
            >

                <i class="bi bi-people"></i>

                <span>
                    People
                </span>

                <i class="bi bi-chevron-down ms-auto"></i>

            </a>


            <ul
                id="people-nav"
                class="nav-content collapse"
                data-bs-parent="#sidebar-nav"
            >

                <li>

                    <a href="/admin/instructors.php"
                    class="<?= $currentPage === 'instructors.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Instructors
                        </span>

                    </a>

                </li>
                <li>
                    <a href="/admin/instructor-availability.php"
                    class="<?= $currentPage === 'instructor-availability.php' ? 'active' : '' ?>">
                        <i class="bi bi-circle"></i>
                        <span> Instructor Availability </span>
                    </a>
                </li>


                <li>

                    <a href="/admin/students.php"
                    class="<?= $currentPage === 'students.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Students
                        </span>

                    </a>

                </li>

            </ul>

        </li>


        <!-- =================================================
             FACILITIES
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link collapsed"
                data-bs-target="#facilities-nav"
                data-sidebar-toggle
                aria-controls="facilities-nav"
                aria-expanded="false"
                href="#"
            >

                <i class="bi bi-building"></i>

                <span>
                    Facilities
                </span>

                <i class="bi bi-chevron-down ms-auto"></i>

            </a>


            <ul
                id="facilities-nav"
                class="nav-content collapse"
                data-bs-parent="#sidebar-nav"
            >

                <li>

                    <a href="/admin/rooms.php"
                    class="<?= $currentPage === 'rooms.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Rooms / Laboratories
                        </span>

                    </a>

                </li>

                <li>
                    <a href="/admin/room-availability.php"
                    class="<?= $currentPage === 'room-availability.php' ? 'active' : '' ?>">
                        <i class="bi bi-clock-history"></i>
                        <span>Room Availability</span>
                    </a>
                </li>

            </ul>

        </li>


        <!-- =================================================
             SCHEDULING
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link collapsed"
                data-bs-target="#scheduling-nav"
                data-sidebar-toggle
                aria-controls="scheduling-nav"
                aria-expanded="false"
                href="#"
            >

                <i class="bi bi-calendar3"></i>

                <span>
                    Scheduling
                </span>

                <i class="bi bi-chevron-down ms-auto"></i>

            </a>


            <ul
                id="scheduling-nav"
                class="nav-content collapse"
                data-bs-parent="#sidebar-nav"
            >

                <li>

                    <a href="/admin/academic-years.php"
                    class="<?= $currentPage === 'academic-years.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Academic Years
                        </span>

                    </a>

                </li>
                    <li>
                        <a href="/admin/semesters.php"
                        class="<?= $currentPage === 'semesters.php' ? 'active' : '' ?>">
                            <i class="bi bi-circle"></i>
                            <span> Semesters </span>
                        </a>
                    </li>


                <li>

                    <a href="/admin/time-slots.php"
                    class="<?= $currentPage === 'time-slots.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Time Slots
                        </span>

                    </a>

                </li>


                <li>

                    <a href="/admin/schedules"
                     class="<?= $currentPage === 'schedules.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Class Schedules
                        </span>

                    </a>

                </li>

                <li>

                    <a href="/admin/schedule-history.php"
                    class="<?= $currentPage === 'schedule-history.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Schedule History
                        </span>

                    </a>

                </li>


                <li>

                    <a href="/admin/conflicts.php"
                     class="<?= $currentPage === 'conflicts.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Conflict Detection
                        </span>

                    </a>

                </li>

            </ul>

        </li>


        <!-- =================================================
             SYSTEM
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link collapsed"
                data-bs-target="#system-nav"
                data-sidebar-toggle
                aria-controls="system-nav"
                aria-expanded="false"
                href="#"
            >

                <i class="bi bi-gear"></i>

                <span>
                    System
                </span>

                <i class="bi bi-chevron-down ms-auto"></i>

            </a>


            <ul
                id="system-nav"
                class="nav-content collapse"
                data-bs-parent="#sidebar-nav"
            >

                <li>

                    <a href="/admin/users.php"
                    class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            User Accounts
                        </span>

                    </a>

                </li>


                <li>

                    <a href="/admin/activity-logs.php"
                    class="<?= $currentPage === 'activity-logs.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Activity Logs
                        </span>

                    </a>

                </li>

            </ul>

        </li>


     <!-- =================================================
            SIDEBAR DIVIDER
        ================================================== -->

        <li class="nav-item">

            <hr
                class="my-2 mx-3"
                style="border-top: 1px solid #0750C0;"
            >

        </li>


        <!-- =================================================
             LOGOUT
        ================================================== -->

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
<script src="../js/theme-mode.min.js?v=24"></script>
<script src="../js/loading.js?v=3" defer></script>
