<?php

session_start();
require_once __DIR__ . '/includes/require-admin.php';

// =====================================================
// AUTHENTICATION CHECK
// =====================================================

if (!isset($_SESSION['user_id'])) {

    header('Location: ../login.php');

    exit;
}


// =====================================================
// LOGGED-IN USER INFORMATION
// =====================================================

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';

$username = $_SESSION['username'] ?? '';

$role = $_SESSION['role'] ?? '';


// =====================================================
// DISPLAY ROLE
// =====================================================

switch ($role) {
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}


// =====================================================
// FIRST NAME
// =====================================================

$nameParts = preg_split('/\s+/', trim($fullname));

$firstName = $nameParts[0] ?? $fullname;

require_once __DIR__ . '/../config/database.php';

function dashboardValue(?int $value): string
{
    return $value === null ? '—' : number_format($value);
}

function dashboardEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$dashboardMetricKeys = [
    'programs',
    'students',
    'instructors',
    'rooms',
    'published',
    'conflicts',
    'registrations'
];
$dashboardCounts = array_fill_keys($dashboardMetricKeys, null);
$activeYear = null;
$activeSemester = null;
$recentSchedules = [];

try {
    $summary = $pdo->query("
        SELECT
            (SELECT COUNT(*) FROM programs WHERE status = 'ACTIVE') AS programs,
            (SELECT COUNT(*) FROM students WHERE status = 'ACTIVE') AS students,
            (SELECT COUNT(*) FROM instructors WHERE status = 'ACTIVE') AS instructors,
            (SELECT COUNT(*) FROM rooms WHERE status = 'AVAILABLE') AS rooms,
            (SELECT COUNT(*) FROM schedules WHERE status = 'PUBLISHED') AS published,
            (SELECT COUNT(*) FROM schedule_conflicts WHERE status = 'OPEN') AS conflicts,
            (SELECT COUNT(*) FROM student_registrations WHERE status = 'PENDING') AS registrations,
            (SELECT academic_year FROM academic_years
             WHERE status = 'ACTIVE' ORDER BY start_date DESC, id DESC LIMIT 1) AS active_year,
            (SELECT semester_name FROM semesters
             WHERE status = 'ACTIVE' ORDER BY id LIMIT 1) AS active_semester
    ")->fetch(PDO::FETCH_ASSOC);

    if ($summary) {
        foreach ($dashboardMetricKeys as $key) {
            $dashboardCounts[$key] = isset($summary[$key]) ? (int)$summary[$key] : null;
        }
        $activeYear = $summary['active_year'] ?: null;
        $activeSemester = $summary['active_semester'] ?: null;
    }
} catch (Throwable $e) {
    error_log('Admin dashboard summary failed: ' . $e->getMessage());
}

try {
    $recentSchedules = $pdo->query("
        SELECT s.status, sec.section_code, sub.subject_code, sub.subject_name,
               i.first_name, i.last_name, r.room_code, ts.day_of_week, ts.start_time, ts.end_time
        FROM schedules s
        LEFT JOIN sections sec ON sec.id = s.section_id
        LEFT JOIN subjects sub ON sub.id = s.subject_id
        LEFT JOIN instructors i ON i.id = s.instructor_id
        LEFT JOIN rooms r ON r.id = s.room_id
        LEFT JOIN time_slots ts ON ts.id = s.time_slot_id
        ORDER BY s.updated_at DESC, s.id DESC
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin dashboard schedule list failed: ' . $e->getMessage());
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        content="width=device-width, initial-scale=1.0"
        name="viewport"
    >

    <title>
        Dashboard - Smart Class Scheduling System
    </title>


    <meta
        name="description"
        content="Smart Class Scheduling System for Polytechnic Institute of Tabaco"
    >

    <meta
        name="keywords"
        content="class scheduling, Polytechnic Institute of Tabaco, scheduling system"
    >


    <!-- =====================================================
         FAVICONS
    ====================================================== -->

    <link
        href="../assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="../assets/img/pita.png"
        rel="apple-touch-icon"
    >


    <!-- =====================================================
         GOOGLE FONTS
    ====================================================== -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >


    <!-- =====================================================
         VENDOR CSS
    ====================================================== -->

    <link
        href="../assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/boxicons/css/boxicons.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.snow.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.bubble.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/remixicon/remixicon.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/simple-datatables/style.css"
        rel="stylesheet"
    >


    <!-- =====================================================
         NICEADMIN CSS
    ====================================================== -->

    <link
        href="../assets/css/style.css"
        rel="stylesheet"
    >


    <!-- =====================================================
         CUSTOM DASHBOARD DESIGN
    ====================================================== -->

    <style>

        /* =================================================
           GLOBAL
        ================================================= */

        body {

            background: #f6f9ff;

        }


        .main {

            padding-top: 90px;

        }


        .pagetitle h1 {

            font-weight: 700;

            color: #012970;

        }


        /* =================================================
           HEADER
        ================================================= */

        .header {

            box-shadow:
                0 2px 12px
                rgba(1, 41, 112, 0.08);

        }


        .header .logo img {

            max-height: 38px;

            margin-right: 8px;

        }


        .header .logo span {

            font-size: 18px;

            font-weight: 700;

            color: #012970;

        }



        .sidebar {

            box-shadow:
                0 0 20px
                rgba(1, 41, 112, 0.05);

        }


        .sidebar-nav .nav-link {

            margin: 5px 10px;

            border-radius: 8px;

            font-weight: 600;

        }


        .sidebar-nav .nav-link i {

            font-size: 18px;

        }


        /* =================================================
           WELCOME CARD
        ================================================= */

        .welcome-card {

            border: 0;

            border-radius: 14px;

            overflow: hidden;

            background:
                linear-gradient(
                    135deg,
                    #012970 0%,
                    #0d6efd 100%
                );

            color: #fff;

            box-shadow:
                0 6px 20px
                rgba(1, 41, 112, 0.12);

        }


        .welcome-card .card-body {

            padding: 30px;

        }


        .welcome-title {

            font-size: 25px;

            font-weight: 700;

            margin-bottom: 8px;

            color: #fff;

        }


        .welcome-subtitle {

            margin: 0;

            color:
                rgba(255, 255, 255, 0.85);

            font-size: 14px;

        }


        .welcome-icon {

            width: 70px;

            height: 70px;

            border-radius: 50%;

            background:
                rgba(255, 255, 255, 0.15);

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 32px;

            color: #fff;

        }


        /* =================================================
           DASHBOARD STAT CARDS
        ================================================= */

        .dashboard-card {

            border: 0;

            border-radius: 14px;

            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);

            transition:
                all 0.2s ease;

            height: 100%;

        }


        .dashboard-card:hover {

            transform:
                translateY(-3px);

            box-shadow:
                0 8px 24px
                rgba(1, 41, 112, 0.10);

        }


        .dashboard-card .card-body {

            padding: 22px;

        }


        .dashboard-card .card-title {

            padding: 0;

            margin:
                0 0 18px 0;

            font-size: 14px;

            font-weight: 600;

            color: #6c757d;

        }


        .stat-icon {

            width: 52px;

            height: 52px;

            border-radius: 12px;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 23px;

            flex-shrink: 0;

        }


        .stat-icon.blue {

            background: #eaf2ff;

            color: #0d6efd;

        }


        .stat-icon.yellow {

            background: #fff7df;

            color: #f6b900;

        }


        .stat-icon.green {

            background: #e9f8f0;

            color: #198754;

        }


        .stat-icon.purple {

            background: #f3eaff;

            color: #6f42c1;

        }


        .stat-number {

            font-size: 27px;

            font-weight: 700;

            color: #012970;

            margin: 0;

            line-height: 1;

        }


        .stat-label {

            font-size: 12px;

            color: #899bbd;

            margin-top: 6px;

            display: block;

        }


        /* =================================================
           SECTION CARDS
        ================================================= */

        .section-card {

            border: 0;

            border-radius: 14px;

            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);

            height: 100%;

        }


        .section-card .card-body {

            padding: 24px;

        }


        .section-title {

            font-size: 16px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 20px;

        }


        /* =================================================
           QUICK ACTIONS
        ================================================= */

        .quick-action {

            min-height: 58px;

            border-radius: 10px;

            font-weight: 600;

            display: flex;

            align-items: center;

            justify-content: center;

            gap: 8px;

            transition:
                all 0.2s ease;

        }


        .quick-action i {

            font-size: 20px;

        }


        .quick-action:hover {

            transform:
                translateY(-2px);

        }


        /* =================================================
           WORKFLOW
        ================================================= */

        .workflow-item {

            height: 100%;

            padding: 20px 12px;

            border:
                1px solid #e7edf5;

            border-radius: 12px;

            background: #fff;

            transition:
                all 0.2s ease;

        }


        .workflow-item:hover {

            border-color: #c9d9f5;

            box-shadow:
                0 4px 15px
                rgba(1, 41, 112, 0.06);

            transform:
                translateY(-2px);

        }


        .workflow-icon {

            width: 50px;

            height: 50px;

            border-radius: 50%;

            display: flex;

            align-items: center;

            justify-content: center;

            margin:
                0 auto 12px;

            font-size: 22px;

        }


        .workflow-icon.blue {

            background: #eaf2ff;

            color: #0d6efd;

        }


        .workflow-icon.yellow {

            background: #fff7df;

            color: #f6b900;

        }


        .workflow-icon.info {

            background: #e6f7fb;

            color: #0dcaf0;

        }


        .workflow-icon.green {

            background: #e9f8f0;

            color: #198754;

        }


        .workflow-title {

            font-size: 14px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 5px;

        }


        .workflow-description {

            font-size: 12px;

            color: #899bbd;

        }


        /* =================================================
           ACCOUNT
        ================================================= */

        .account-profile {

            display: flex;

            align-items: center;

            gap: 15px;

        }


        .account-profile img {

            width: 62px;

            height: 62px;

            object-fit: cover;

        }


        .account-name {

            font-size: 15px;

            font-weight: 700;

            color: #012970;

            margin-bottom: 3px;

        }


        .account-role {

            font-size: 12px;

            color: #6c757d;

        }


        .account-username {

            font-size: 12px;

            color: #899bbd;

        }


        .account-actions {

            margin-top: 22px;

        }


        /* =================================================
           PROFILE DROPDOWN
        ================================================= */

        .profile-name {

            max-width: 180px;

            overflow: hidden;

            text-overflow: ellipsis;

            white-space: nowrap;

        }


        /* =================================================
           FOOTER
        ================================================= */

        .footer {

            margin-top: 30px;

        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media (max-width: 767px) {

            .main {

                padding-top: 80px;

            }


            .welcome-card .card-body {

                padding: 22px;

            }


            .welcome-title {

                font-size: 21px;

            }


            .welcome-icon {

                width: 55px;

                height: 55px;

                font-size: 25px;

            }


            .quick-action {

                min-height: 52px;

            }


            .workflow-item {

                margin-bottom: 10px;

            }

        }

        .dashboard-stat-link { color: inherit; text-decoration: none; }
        .dashboard-card .stat-topline { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .dashboard-card .card-title { margin-bottom: 12px; }
        .dashboard-card .stat-label { color: #66758b; font-size: 13px; }
        .dashboard-card .stat-link { display: inline-flex; align-items: center; gap: 5px; margin-top: 14px; color: #0750c0; font-size: 12px; font-weight: 600; text-decoration: none; }
        .dashboard-card .stat-link:hover { text-decoration: underline; }
        .period-summary { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 18px; border: 1px solid #dce7f7; border-radius: 12px; background: #fff; }
        .period-label { color: #73839a; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
        .period-value { margin: 3px 0 0; color: #012970; font-size: 17px; font-weight: 700; }
        .schedule-table td, .schedule-table th { vertical-align: middle; }
        .schedule-status { display: inline-flex; padding: 5px 9px; border-radius: 999px; background: #eaf2ff; color: #0750c0; font-size: 11px; font-weight: 700; }
        .schedule-status[data-status="PUBLISHED"] { background: #e9f8f0; color: #198754; }
        .schedule-status[data-status="DRAFT"] { background: #fff7df; color: #9a6a00; }
        .schedule-empty { padding: 28px 18px; color: #66758b; text-align: center; }
        @media (max-width: 767px) { .period-summary { align-items: flex-start; flex-direction: column; } }
    </style>

</head>


<body>


<!-- =====================================================
     HEADER
====================================================== -->

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>


    <!-- =================================================
         LOGO
    ================================================== -->

    <div
        class="d-flex align-items-center justify-content-between"
    >

        <a
            href="dashboard.php"
            class="logo d-flex align-items-center"
        >

            <img
                src="../assets/img/pita.png"
                alt="Polytechnic Institute of Tabaco Logo"
            >

            <span class="d-none d-lg-block">

                PITA - Smart Scheduler

            </span>

        </a>


        <i
            class="bi bi-list toggle-sidebar-btn"
        ></i>

    </div>


</header>




<?php

include __DIR__ . '/includes/sidebar.php';

?>



<!-- =====================================================
     MAIN
====================================================== -->

<main
    id="main"
    class="main"
>


    <!-- =================================================
         PAGE TITLE
    ================================================== -->

    <div class="pagetitle">

        <h1>

            Dashboard

        </h1>


        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">

                    <a href="dashboard.php">

                        Home

                    </a>

                </li>


                <li class="breadcrumb-item active">

                    Dashboard

                </li>

            </ol>

        </nav>

    </div>



    <!-- =================================================
         DASHBOARD
    ================================================== -->

    <section class="section dashboard">


        <!-- =================================================
             WELCOME
        ================================================== -->

        <div class="row">

            <div class="col-12">

                <div class="card welcome-card">

                    <div class="card-body">

                        <div
                            class="d-flex align-items-center justify-content-between"
                        >

                            <div>

                                <h2 class="welcome-title">

                                    Welcome,

                                    <?= htmlspecialchars($firstName) ?>!

                                </h2>


                                <p class="welcome-subtitle">

                                    Polytechnic Institute
                                    of Tabaco Smart Class Scheduling System.

                                </p>

                            </div>



                            <div
                                class="welcome-icon d-none d-sm-flex"
                            >

                                <i class="bi bi-calendar2-week"></i>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>


       


        <div class="row g-3 mt-1">
            <?php
            $statCards = [
                ['programs', 'Active Programs', 'bi-mortarboard', 'blue', 'programs.php'],
                ['students', 'Active Students', 'bi-people', 'green', 'students.php'],
                ['instructors', 'Active Instructors', 'bi-person-workspace', 'purple', 'instructors.php'],
                ['rooms', 'Available Rooms', 'bi-building', 'blue', 'rooms.php'],
                ['published', 'Published Classes', 'bi-calendar-check', 'green', 'schedules.php'],
                ['conflicts', 'Open Conflicts', 'bi-exclamation-triangle', 'yellow', 'conflicts.php']
            ];
            foreach ($statCards as [$key, $label, $icon, $color, $href]):
            ?>
            <div class="col-6 col-xl-2 col-md-4">
                <a class="dashboard-stat-link" href="<?= dashboardEscape($href) ?>">
                    <div class="card dashboard-card"><div class="card-body">
                        <div class="stat-topline">
                            <div><h5 class="card-title"><?= dashboardEscape($label) ?></h5>
                                <p class="stat-number"><?= dashboardValue($dashboardCounts[$key]) ?></p></div>
                            <div class="stat-icon <?= dashboardEscape($color) ?>"><i class="bi <?= dashboardEscape($icon) ?>"></i></div>
                        </div>
                        <span class="stat-link">Open section <i class="bi bi-arrow-right"></i></span>
                    </div></div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-lg-7">
                <div class="card section-card"><div class="card-body">
                    <h3 class="section-title mb-2">Quick actions</h3>
                    <p class="text-muted small mb-3">Jump into common scheduling tasks.</p>
                    <div class="row g-2">
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-primary quick-action w-100" href="schedule-workflow.php"><i class="bi bi-magic"></i> Generate schedule</a></div>
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-outline-primary quick-action w-100" href="schedules.php"><i class="bi bi-calendar3"></i> Manage schedules</a></div>
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-outline-primary quick-action w-100" href="conflicts.php"><i class="bi bi-shield-exclamation"></i> Review conflicts</a></div>
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-outline-primary quick-action w-100" href="programs.php"><i class="bi bi-mortarboard"></i> Manage programs</a></div>
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-outline-primary quick-action w-100" href="sections.php"><i class="bi bi-people"></i> Manage sections</a></div>
                        <div class="col-sm-6 col-xl-4"><a class="btn btn-outline-primary quick-action w-100" href="student-registration.php"><i class="bi bi-person-plus"></i> Registrations <span class="badge bg-danger"><?= dashboardValue($dashboardCounts['registrations']) ?></span></a></div>
                    </div>
                </div></div>
            </div>

            <div class="col-lg-5">
                <div class="card section-card h-100"><div class="card-body">
                    <h3 class="section-title mb-3">Current academic period</h3>
                    <div class="period-summary mb-3">
                        <div><span class="period-label">Academic year</span><p class="period-value"><?= dashboardEscape($activeYear ?: 'Not set') ?></p></div>
                        <i class="bi bi-calendar2-week fs-3 text-primary"></i>
                    </div>
                    <div class="period-summary">
                        <div><span class="period-label">Semester</span><p class="period-value"><?= dashboardEscape($activeSemester ?: 'Not set') ?></p></div>
                        <i class="bi bi-clock-history fs-3 text-primary"></i>
                    </div>
                    <?php if (!$activeYear || !$activeSemester): ?>
                        <a class="btn btn-sm btn-outline-primary mt-3" href="academic-years.php">Set academic period</a>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between align-items-center border-top mt-3 pt-3">
                        <span class="text-muted small">Pending student registrations</span>
                        <a class="fw-bold text-decoration-none" href="student-registration.php"><?= dashboardValue($dashboardCounts['registrations']) ?></a>
                    </div>
                </div></div>
            </div>
        </div>

        <div class="row mt-1">
            <div class="col-12">
                <div class="card section-card"><div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div><h3 class="section-title mb-1">Recent schedule activity</h3>
                            <p class="text-muted small mb-0">Latest class meetings created or updated.</p></div>
                        <a class="btn btn-sm btn-outline-primary" href="schedules.php">View all schedules</a>
                    </div>
                    <?php if ($recentSchedules): ?>
                    <div class="table-responsive">
                        <table class="table table-hover schedule-table mb-0">
                            <thead><tr><th>Class</th><th>Section</th><th>Instructor</th><th>Room</th><th>Day / time</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($recentSchedules as $schedule):
                                $instructorName = trim((string)($schedule['first_name'] ?? '') . ' ' . (string)($schedule['last_name'] ?? ''));
                                $timeLabel = trim((string)($schedule['day_of_week'] ?? '') . ' ' . (string)($schedule['start_time'] ?? '') . '–' . (string)($schedule['end_time'] ?? ''));
                                $statusLabel = strtoupper((string)($schedule['status'] ?? 'DRAFT'));
                            ?>
                                <tr>
                                    <td><strong><?= dashboardEscape($schedule['subject_code'] ?? 'Subject') ?></strong><small class="d-block text-muted"><?= dashboardEscape($schedule['subject_name'] ?? '') ?></small></td>
                                    <td><?= dashboardEscape($schedule['section_code'] ?? '—') ?></td>
                                    <td><?= dashboardEscape($instructorName ?: 'Unassigned') ?></td>
                                    <td><?= dashboardEscape($schedule['room_code'] ?? '—') ?></td>
                                    <td><?= dashboardEscape($timeLabel ?: '—') ?></td>
                                    <td><span class="schedule-status" data-status="<?= dashboardEscape($statusLabel) ?>"><?= dashboardEscape($statusLabel) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="schedule-empty">
                        <i class="bi bi-calendar-plus fs-2 d-block mb-2 text-primary"></i>
                        <strong>No schedule records yet</strong>
                        <p class="mb-3 mt-1">Set up instructors, sections, rooms, and time slots, then generate your timetable.</p>
                        <a class="btn btn-primary btn-sm" href="schedule-workflow.php">Start scheduling</a>
                    </div>
                    <?php endif; ?>
                </div></div>
            </div>
        </div>
    </section>

</main>



<!-- =====================================================
     FOOTER
====================================================== -->

<footer
    id="footer"
    class="footer"
>

    <div class="copyright">

        <strong>

            <span>

                Smart Class Scheduling and
                Conflict Detection System

            </span>

        </strong>

    </div>


    <div class="credits">

        Polytechnic Institute of Tabaco

    </div>

</footer>



<!-- =====================================================
     BACK TO TOP
====================================================== -->

<a
    href="#"
    class="back-to-top d-flex align-items-center justify-content-center"
>

    <i class="bi bi-arrow-up-short"></i>

</a>



<!-- =====================================================
     VENDOR JS
====================================================== -->

<script src="../assets/vendor/apexcharts/apexcharts.min.js"></script>

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/chart.js/chart.umd.js"></script>

<script src="../assets/vendor/echarts/echarts.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/vendor/tinymce/tinymce.min.js"></script>

<script src="../assets/vendor/php-email-form/validate.js"></script>



<!-- =====================================================
     NICEADMIN MAIN JS
====================================================== -->

<script src="../assets/js/main.js"></script>

</body>

</html>