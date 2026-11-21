<?php

$currentPage = basename($_SERVER['PHP_SELF']);

?>

<aside id="sidebar" class="sidebar">

    <ul class="sidebar-nav" id="sidebar-nav">

        <!-- =================================================
             DASHBOARD
        ================================================== -->

        <li class="nav-item">

            <a
                class="nav-link <?= $currentPage === 'dashboard.php' ? '' : 'collapsed' ?>"
                href="dashboard.php"
            >

                <i class="bi bi-grid"></i>

                <span>
                    Dashboard
                </span>

            </a>

        </li>


        <li class="nav-item">

            <a href="schedule-workflow.php"
               class="nav-link primary-schedule-link <?= $currentPage === 'schedule-workflow.php' ? 'active' : 'collapsed' ?>">
                <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                <span>Make the schedule</span>
            </a>

        </li>


        <li class="nav-item">
            <a href="building-preview.php" class="nav-link <?= $currentPage === 'building-preview.php' ? 'active' : 'collapsed' ?>">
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
                        href="programs.php"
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
                        href="year-levels.php"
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
                        href="sections.php"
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
                        href="subjects.php"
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

                    <a href="instructors.php"
                    class="<?= $currentPage === 'instructors.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Instructors
                        </span>

                    </a>

                </li>
                <li>
                    <a href="instructor-availability.php"
                    class="<?= $currentPage === 'instructor-availability.php' ? 'active' : '' ?>">
                        <i class="bi bi-circle"></i>
                        <span> Instructor Availability </span>
                    </a>
                </li>


                <li>

                    <a href="students.php"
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

                    <a href="rooms.php"
                    class="<?= $currentPage === 'rooms.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Rooms / Laboratories
                        </span>

                    </a>

                </li>

                <li>
                    <a href="room-availability.php"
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

                    <a href="academic-years.php"
                    class="<?= $currentPage === 'academic-years.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Academic Years
                        </span>

                    </a>

                </li>
                    <li>
                        <a href="semesters.php"
                        class="<?= $currentPage === 'semesters.php' ? 'active' : '' ?>">
                            <i class="bi bi-circle"></i>
                            <span> Semesters </span>
                        </a>
                    </li>


                <li>

                    <a href="time-slots.php"
                    class="<?= $currentPage === 'time-slots.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Time Slots
                        </span>

                    </a>

                </li>


                <li>

                    <a href="schedules.php"
                     class="<?= $currentPage === 'schedules.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Class Schedules
                        </span>

                    </a>

                </li>

                <li>

                    <a href="schedule-history.php"
                    class="<?= $currentPage === 'schedule-history.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            Schedule History
                        </span>

                    </a>

                </li>


                <li>

                    <a href="conflicts.php"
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

                    <a href="users.php"
                    class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">

                        <i class="bi bi-circle"></i>

                        <span>
                            User Accounts
                        </span>

                    </a>

                </li>


                <li>

                    <a href="activity-logs.php"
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
                href="../logout.php"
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
<script src="../js/theme-mode.js?v=12"></script>
