<?php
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
$adminCsrfToken = (string)($_SESSION['admin_csrf_token'] ?? '');

// This page only reads session data. Release the lock before dashboard queries.
session_write_close();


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
$dashboardQueryOptions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
    ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
    : [];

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
$recentSchedulePageSize = 6;
$recentSchedulePage = max(1, (int)($_GET['activity_page'] ?? 1));
$recentScheduleHasNext = false;

try {
    $summary = adminPreparedQuery($pdo, "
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
    $recentScheduleOffset = ($recentSchedulePage - 1) * $recentSchedulePageSize;
    $recentScheduleStmt = $pdo->prepare("
        SELECT s.status, sec.section_code, sub.subject_code, sub.subject_name,
               i.first_name, i.last_name, r.room_code, ts.day_of_week, ts.start_time, ts.end_time
        FROM schedules s
        LEFT JOIN sections sec ON sec.id = s.section_id
        LEFT JOIN subjects sub ON sub.id = s.subject_id
        LEFT JOIN instructors i ON i.id = s.instructor_id
        LEFT JOIN rooms r ON r.id = s.room_id
        LEFT JOIN time_slots ts ON ts.id = s.time_slot_id
        ORDER BY s.updated_at DESC, s.id DESC
        LIMIT :limit OFFSET :offset
    ", $dashboardQueryOptions);
    $recentScheduleStmt->bindValue(':limit', $recentSchedulePageSize + 1, PDO::PARAM_INT);
    $recentScheduleStmt->bindValue(':offset', $recentScheduleOffset, PDO::PARAM_INT);
    $recentScheduleStmt->execute();
    $recentSchedules = $recentScheduleStmt->fetchAll(PDO::FETCH_ASSOC);
    $recentScheduleHasNext = count($recentSchedules) > $recentSchedulePageSize;
    $recentSchedules = array_slice($recentSchedules, 0, $recentSchedulePageSize);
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
        href="../img/pita.ico"
        rel="icon"
    >

    <link
        href="../img/pita-optimized.png"
        rel="apple-touch-icon"
    >


    <!-- =====================================================
         GOOGLE FONTS
    ====================================================== -->

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">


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
        href="../assets/css/style.min.css"
        rel="stylesheet"
    >

    <link rel="preload" as="image" href="/assets/img/pita-optimized.png">
    <link rel="preload" as="style" href="../assets/css/style.min.css">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">


    <!-- =====================================================
         CUSTOM DASHBOARD DESIGN
    ====================================================== -->

    <style>

        /* Dashboard refresh: align the admin workspace with the public homepage. */
        :root {
            --pita-deep: #00005B;
            --pita-blue: #0750c0;
            --pita-yellow: #EFF100;
            --dashboard-ink: #142b4c;
            --dashboard-muted: #53657f;
            --dashboard-line: #dfe7f2;
            --dashboard-canvas: #f2f6fc;
            --dashboard-focus: #0750c0;
        }

        body.admin-dashboard {
            background: var(--dashboard-canvas);
            color: var(--dashboard-ink);
            font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif;
        }

        .admin-dashboard .header {
            left: 270px;
            width: calc(100% - 270px);
            box-sizing: border-box;
            height: 82px;
            padding: 0 28px;
            background: #fff;
            border-bottom: 4px solid var(--pita-yellow);
            box-shadow: 0 8px 22px rgba(0, 24, 74, .08);
        }

        .admin-dashboard .header > .d-flex:first-child { flex: 1 1 auto; min-width: 0; }
        .admin-dashboard .toggle-sidebar-btn {
            width: 42px;
            height: 42px;
            margin: 0;
            border: 1px solid var(--dashboard-line);
            border-radius: 10px;
            background: #f7f9fd;
            color: var(--pita-deep);
            font-size: 22px;
            line-height: 1;
        }
        .admin-dashboard .toggle-sidebar-btn:hover { background: #eaf2ff; }
        .admin-dashboard .header-context {
            display: none;
            align-items: center;
            gap: 9px;
            color: var(--dashboard-muted);
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }
        .admin-dashboard .header-context i { color: var(--pita-blue); font-size: 17px; }
        @media (min-width: 1200px) {
            .admin-dashboard .header-context { display: inline-flex; }
        }

        .admin-dashboard .sidebar {
            top: 82px;
            width: 270px;
            padding: 18px 12px 22px;
            background: var(--pita-deep);
            border-top: 0;
            box-shadow: 8px 0 26px rgba(0, 24, 74, .10);
        }
        .admin-dashboard .sidebar-nav .nav-link {
            min-height: 46px;
            margin: 4px 5px;
            padding: 11px 13px;
            border-radius: 10px;
            color: #dce7fb;
            font-size: 14px;
            font-weight: 600;
            transition: background-color .16s ease, color .16s ease;
        }
        .admin-dashboard .sidebar-nav .nav-link i { color: #abc7f9; }
        .admin-dashboard .sidebar-nav .nav-link.collapsed {
            background: rgba(255, 255, 255, .07);
            color: #e5edff;
        }
        .admin-dashboard .sidebar-nav .nav-link.collapsed i { color: #b8cefa; }
        .admin-dashboard .sidebar-nav .nav-link:hover,
        .admin-dashboard .sidebar-nav .nav-link:not(.collapsed) {
            background: rgba(255, 255, 255, .12);
            color: #fff;
        }
        .admin-dashboard .sidebar-nav .nav-link:not(.collapsed) > i:first-child { color: var(--pita-yellow); }
        .admin-dashboard .sidebar-nav .nav-content a { color: #c3d4f5; }
        .admin-dashboard .sidebar-nav .nav-content a:hover,
        .admin-dashboard .sidebar-nav .nav-content a.active {
            color: #fff;
            background: rgba(255, 255, 255, .10);
        }
        .admin-dashboard .sidebar-nav .nav-content a.active i { color: var(--pita-yellow); }
        .admin-dashboard .sidebar-nav .nav-link.text-danger,
        .admin-dashboard .sidebar-nav .nav-link.text-danger i { color: #ffb7bf !important; }
        .admin-dashboard .sidebar-nav hr { border-color: rgba(255, 255, 255, .24) !important; }
        .admin-dashboard.toggle-sidebar .header { left: 0; width: 100%; }
        .admin-dashboard.toggle-sidebar .sidebar { left: -270px; }

        #main.admin-main {
            width: calc(100% - 270px);
            margin-left: 270px;
            box-sizing: border-box;
        }
        .admin-dashboard .admin-main {
            min-height: calc(100vh - 82px);
            margin-left: 270px;
            padding: 108px 30px 34px;
        }
        body.admin-dashboard.toggle-sidebar #main.admin-main { width: 100%; margin-left: 0; }
        #footer.footer { margin-left: 270px; }
        body.admin-dashboard.toggle-sidebar #footer.footer { margin-left: 0; }
        .admin-dashboard .admin-content {
            width: 100%;
            max-width: 1600px;
            min-width: 0;
            margin: 0 auto;
            container-type: inline-size;
        }
        .dashboard-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 20px;
        }
        .dashboard-heading h1 { margin: 0; color: var(--pita-deep); font-size: clamp(26px, 3vw, 34px); font-weight: 700; letter-spacing: -.025em; }
        .dashboard-heading p { margin: 5px 0 0; color: var(--dashboard-muted); font-size: 14px; }
        .dashboard-breadcrumb { display: flex; align-items: center; gap: 8px; margin: 0 0 8px; color: #6a7e9a; font-size: 12px; }
        .dashboard-breadcrumb a { color: var(--pita-blue); text-decoration: none; }

        .dashboard-hero {
            position: relative;
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 28px;
            overflow: hidden;
            margin-bottom: 22px;
            padding: 28px 32px 31px;
            border-radius: 18px;
            background: linear-gradient(118deg, var(--pita-deep) 0%, #063b9d 56%, var(--pita-blue) 100%);
            color: #fff;
            box-shadow: 0 12px 30px rgba(0, 31, 91, .16);
        }
        .dashboard-hero::after { position: absolute; right: 0; bottom: 0; left: 0; height: 4px; background: var(--pita-yellow); content: ""; }
        .dashboard-hero-copy { position: relative; z-index: 1; max-width: 720px; }
        .dashboard-hero h2 { margin: 0 0 7px; color: #fff; font-size: clamp(24px, 3vw, 34px); font-weight: 700; letter-spacing: -.025em; }
        .dashboard-hero p { max-width: 66ch; margin: 0; color: rgba(255, 255, 255, .9); font-size: 14px; }
        .period-chip {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-top: 18px;
            padding: 8px 12px;
            border: 1px solid rgba(255, 255, 255, .28);
            border-radius: 9px;
            background: rgba(0, 0, 55, .24);
            color: #fff;
            font-size: 13px;
        }
        .period-chip i { color: var(--pita-yellow); }
        .period-chip a { color: #fff; font-weight: 700; text-underline-offset: 3px; }
        .dashboard-hero-actions { position: relative; z-index: 1; display: grid; gap: 9px; min-width: 208px; }
        .dashboard-hero-actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            min-height: 46px;
            padding: 10px 16px;
            border: 1px solid rgba(255, 255, 255, .5);
            border-radius: 10px;
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: transform .16s ease, background-color .16s ease;
        }
        .dashboard-hero-actions a:hover { transform: translateY(-1px); }
        .dashboard-hero-actions .primary-action { border-color: var(--pita-yellow); background: var(--pita-yellow); color: var(--pita-deep); }
        .dashboard-hero-actions .primary-action:hover { background: #ffff76; }
        .dashboard-hero-actions .secondary-action { border-color: #e0e9f6; background: rgba(0, 0, 0, .2); color: #fff; }
        .dashboard-hero-actions .secondary-action:hover { background: rgba(255, 255, 255, .16); }
        .dashboard-hero-actions .secondary-action.has-conflicts > i { color: #ffb7bf; }
        .dashboard-hero-actions .secondary-action.is-clear { color: #e6edf7; background: rgba(255, 255, 255, .04); }
        .dashboard-hero-actions .secondary-action.is-clear > i { color: #a5e6c3; }
        .dashboard-hero-actions .secondary-action.is-clear:hover { background: rgba(255, 255, 255, .12); }
        .attention-count { min-width: 23px; padding: 2px 7px; border-radius: 999px; background: #ffe2df; color: #a22922; font-size: 11px; text-align: center; }
        .attention-count.is-clear { border: 1px solid #c8d7eb; background: rgba(255, 255, 255, .12); color: #f2f6fc; font-size: 12px; }

        html[data-theme="dark"] body.admin-dashboard #main .dashboard-hero {
            background: #172338 !important;
            border: 1px solid #7389a6;
        }

        /* Keep the priority actions readable over the shared admin theme's link and count colors. */
        html[data-theme="dark"] body.admin-dashboard #sidebar ~ #main #dashboard-priority-actions .primary-action,
        html[data-theme="dark"] body.admin-dashboard #sidebar ~ #main #dashboard-priority-actions .primary-action > i {
            color: #101a2b !important;
        }

        html[data-theme="dark"] body.admin-dashboard #sidebar ~ #main #dashboard-priority-actions .secondary-action {
            color: #f2f6fc !important;
        }

        html[data-theme="dark"] body.admin-dashboard #sidebar ~ #main #dashboard-priority-actions .attention-count:not(.is-clear) {
            background: #ffe2df;
            color: #831e27 !important;
            font-weight: 700;
        }

        html[data-theme="dark"] body.admin-dashboard #main :is(.metric-card, .workflow-track, .dashboard-panel) {
            background-color: #141f30 !important;
            border-color: #7389a6 !important;
        }

        html[data-theme="dark"] body.admin-dashboard #main .metric-label {
            color: #e0e8f5 !important;
        }

        .metric-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 13px; margin-bottom: 25px; }
        .metric-link { min-width: 0; color: inherit; text-decoration: none; }
        .metric-card {
            height: 100%;
            min-height: 126px;
            padding: 17px;
            border: 1px solid #e2e9f3;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 5px 15px rgba(18, 42, 77, .045);
            transition: border-color .16s ease, box-shadow .16s ease, transform .16s ease;
        }
        .metric-link:hover .metric-card { transform: translateY(-2px); border-color: #b7ccef; box-shadow: 0 10px 22px rgba(18, 42, 77, .09); }
        .metric-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
        .metric-label { color: var(--dashboard-muted); font-size: 13px; font-weight: 600; line-height: 1.35; }
        .metric-icon { display: grid; width: 39px; height: 39px; flex: 0 0 39px; place-items: center; border-radius: 10px; background: #e7efff; color: var(--pita-blue); font-size: 18px; }
        .metric-icon.green { background: #e7f7ef; color: #087342; }
        .metric-icon.yellow { background: #fff8cf; color: #705900; }
        .metric-icon.red { background: #ffebe9; color: #a22922; }
        .metric-value { margin: 12px 0 0; color: var(--pita-deep); font-size: 27px; font-weight: 700; line-height: 1; font-variant-numeric: tabular-nums; }
        .metric-link[data-attention="true"] .metric-value { color: #a22922; }

        .dashboard-section { margin-top: 24px; }
        .section-heading { display: flex; align-items: end; justify-content: space-between; gap: 15px; margin-bottom: 13px; }
        .section-heading h2 { margin: 0; color: var(--pita-deep); font-size: 18px; font-weight: 700; }
        .section-heading p { margin: 4px 0 0; color: var(--dashboard-muted); font-size: 14px; }
        .workflow-track { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); overflow: hidden; border: 1px solid var(--dashboard-line); border-radius: 14px; background: #fff; box-shadow: 0 5px 16px rgba(18, 42, 77, .04); }
        .workflow-step { position: relative; display: grid; grid-template-columns: 38px minmax(0, 1fr); align-items: start; gap: 12px; min-height: 112px; padding: 20px 18px; color: inherit; text-decoration: none; transition: background-color .16s ease; }
        .workflow-step + .workflow-step { border-left: 1px solid var(--dashboard-line); }
        .workflow-step:hover { background: #f6f9ff; }
        .workflow-number { display: grid; width: 36px; height: 36px; place-items: center; border-radius: 50%; background: #eaf2ff; color: var(--pita-blue); font-size: 14px; font-weight: 700; }
        .workflow-step:nth-child(3) .workflow-number { background: #fff8cf; color: #705900; }
        .workflow-step:nth-child(4) .workflow-number { background: #e7f7ef; color: #087342; }
        .workflow-title { display: block; margin: 1px 0 5px; color: var(--pita-deep); font-size: 14px; font-weight: 700; }
        .workflow-copy { display: block; margin: 0; color: var(--dashboard-muted); font-size: 14px; line-height: 1.45; }
        .workflow-arrow { position: absolute; top: 23px; right: 14px; color: #8497b1; font-size: 19px; }
        .workflow-step:hover { box-shadow: inset 0 0 0 2px #8fb6f2; }
        .workflow-step:focus-visible { position: relative; z-index: 1; outline: 3px solid var(--dashboard-focus); outline-offset: -3px; }

        .dashboard-bottom-grid { display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(270px, .8fr); gap: 17px; align-items: start; }
        .dashboard-panel { min-width: 0; border: 1px solid var(--dashboard-line); border-radius: 14px; background: #fff; box-shadow: 0 5px 16px rgba(18, 42, 77, .04); }
        .panel-heading { display: flex; align-items: center; justify-content: space-between; gap: 15px; padding: 19px 21px 15px; border-bottom: 1px solid #e9eef6; }
        .panel-heading h2 { margin: 0; color: var(--pita-deep); font-size: 16px; font-weight: 700; }
        .panel-heading p { margin: 4px 0 0; color: var(--dashboard-muted); font-size: 14px; }
        .text-link { display: inline-flex; align-items: center; gap: 6px; color: var(--pita-blue); font-size: 13px; font-weight: 700; text-decoration: none; white-space: nowrap; }
        .text-link:hover { color: var(--pita-deep); text-decoration: underline; text-underline-offset: 3px; }
        .activity-table-wrap { overflow-x: auto; padding: 0 19px 14px; }
        .activity-table { width: 100%; min-width: 680px; margin: 0; border-collapse: collapse; }
        .activity-table th { padding: 12px 10px; color: var(--dashboard-muted); font-size: 13px; font-weight: 700; text-align: left; text-transform: uppercase; letter-spacing: .045em; white-space: nowrap; }
        .activity-table td { padding: 13px 10px; border-top: 1px solid #edf1f7; color: #344963; font-size: 14px; vertical-align: middle; }
        .activity-table tbody tr:hover { background: #f8faff; }
        .activity-subject-code { display: block; color: var(--pita-deep); font-size: 13px; font-weight: 700; }
        .subject-name { display: block; max-width: 210px; overflow: hidden; margin-top: 2px; color: var(--dashboard-muted); text-overflow: ellipsis; white-space: nowrap; }
        .schedule-status { display: inline-flex; padding: 5px 9px; border: 1px solid currentColor; border-radius: 999px; background: #eaf2ff; color: #0750c0; font-size: 13px; font-weight: 700; white-space: nowrap; }
        .schedule-status[data-status="PUBLISHED"] { background: #e7f7ef; color: #087342; }
        .schedule-status[data-status="DRAFT"] { background: #fff8cf; color: #705900; }
        .schedule-status[data-status="APPROVED"] { background: #eaf2ff; color: #0750c0; }
        .schedule-empty { padding: 31px 22px 35px; text-align: center; }
        .schedule-empty i { color: var(--pita-blue); font-size: 29px; }
        .schedule-empty h3 { margin: 9px 0 5px; color: var(--pita-deep); font-size: 15px; font-weight: 700; }
        .schedule-empty p { max-width: 430px; margin: 0 auto 15px; color: var(--dashboard-muted); font-size: 14px; }
        .empty-link { display: inline-flex; align-items: center; gap: 7px; padding: 9px 13px; border-radius: 9px; background: var(--pita-blue); color: #fff; font-size: 13px; font-weight: 700; text-decoration: none; }
        .empty-link:hover { background: var(--pita-deep); color: #fff; }
        .quick-link-list { margin: 0; padding: 4px 19px 10px; list-style: none; }
        .quick-link-list li + li { border-top: 1px solid #edf1f7; }
        .quick-link { display: grid; grid-template-columns: 36px minmax(0, 1fr) auto; align-items: center; gap: 11px; padding: 13px 0; color: inherit; text-decoration: none; }
        .quick-link:hover .quick-link-title { color: var(--pita-blue); }
        .quick-link-icon { display: grid; width: 36px; height: 36px; place-items: center; border-radius: 9px; background: #eaf2ff; color: var(--pita-blue); font-size: 16px; }
        .quick-link-title { display: block; color: var(--pita-deep); font-size: 13px; font-weight: 700; }
        .quick-link-note { display: block; margin-top: 2px; color: var(--dashboard-muted); font-size: 14px; }
        .quick-link-arrow { color: #8497b1; }
        .registration-count { min-width: 22px; padding: 2px 6px; border-radius: 999px; background: #fff0ee; color: #a22922; font-size: 11px; font-weight: 700; text-align: center; }
        .admin-dashboard .footer { margin-left: 270px; padding: 18px 30px; color: #66778f; font-size: 12px; }
        .admin-dashboard .admin-main { padding-bottom: 92px; }

        .admin-dashboard a:focus-visible,
        .admin-dashboard button:focus-visible {
            outline: 3px solid var(--dashboard-focus);
            outline-offset: 3px;
        }

        @media (max-width: 1399px) {
            .metric-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 1199px) {
            .admin-dashboard .header { left: 0; width: 100%; }
            .admin-dashboard .sidebar { left: -270px; }
            .toggle-sidebar .admin-dashboard .sidebar,
            .admin-dashboard.toggle-sidebar .sidebar { left: 0; }
            #main.admin-main { width: 100%; margin-left: 0; }
            #footer.footer { margin-left: 0; }
        }
        @media (max-width: 900px) {
            .dashboard-bottom-grid { grid-template-columns: 1fr; }
            .workflow-track { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .workflow-step:nth-child(3) { border-left: 0; border-top: 1px solid var(--dashboard-line); }
            .workflow-step:nth-child(4) { border-top: 1px solid var(--dashboard-line); }
        }
        @media (max-width: 640px) {
            .admin-dashboard .header { height: 72px; padding: 0 14px; }
            .admin-dashboard .toggle-sidebar-btn { margin: 0; }
            .admin-dashboard .header-context { display: none; }
            .admin-dashboard .sidebar { top: 72px; }
            .admin-dashboard .admin-main { padding: 92px 14px 80px; }
            .dashboard-heading { align-items: start; flex-direction: column; margin-bottom: 15px; }
            .dashboard-hero { grid-template-columns: 1fr; gap: 17px; padding: 22px 20px 25px; }
            .dashboard-hero-actions { grid-template-columns: 1fr 1fr; min-width: 0; }
            .dashboard-hero-actions a { min-height: 44px; padding: 9px 10px; font-size: 12px; }
            .period-chip { align-items: flex-start; flex-wrap: wrap; font-size: 12px; }
            .metric-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
            .metric-card { min-height: 112px; padding: 13px; }
            .metric-label { max-width: 90px; }
            .metric-icon { width: 34px; height: 34px; flex-basis: 34px; font-size: 15px; }
            .metric-value { margin-top: 10px; font-size: 24px; }
            .workflow-track { grid-template-columns: 1fr; }
            .workflow-step { min-height: 84px; padding: 15px; }
            .workflow-step + .workflow-step { border-top: 1px solid var(--dashboard-line); border-left: 0; }
            .workflow-arrow { top: 21px; }
            .dashboard-bottom-grid { gap: 13px; }
            .panel-heading { align-items: flex-start; padding: 16px 15px 13px; }
            .activity-table-wrap { padding-right: 10px; padding-left: 10px; }
            .admin-dashboard .footer { padding: 15px; }
        }
        @container (max-width: 1150px) {
            .metric-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .dashboard-hero { grid-template-columns: 1fr; }
            .dashboard-hero-actions { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .workflow-track { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .workflow-step:nth-child(3) { border-left: 0; border-top: 1px solid var(--dashboard-line); }
            .workflow-step:nth-child(4) { border-top: 1px solid var(--dashboard-line); }
        }
        @container (max-width: 650px) {
            .metric-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
            .dashboard-hero { gap: 17px; padding: 22px 20px 25px; }
            .dashboard-hero-actions a { min-height: 44px; padding: 9px 10px; font-size: 12px; }
            .workflow-track { grid-template-columns: 1fr; }
            .workflow-step { min-height: 84px; padding: 15px; }
            .workflow-step + .workflow-step { border-top: 1px solid var(--dashboard-line); border-left: 0; }
            .workflow-arrow { top: 21px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .admin-dashboard *,
            .admin-dashboard *::before,
            .admin-dashboard *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
        }

        @media (max-width: 640px) {
            .admin-dashboard #main .dashboard-hero-actions a { font-size: 15px; }
            .admin-dashboard #main :is(.period-chip, .dashboard-breadcrumb, .attention-count) { font-size: 14px; }
            .admin-dashboard #main :is(.metric-label, .workflow-title, .quick-link-title) { font-size: 15px; }
            .admin-dashboard #main .metric-label { max-width: none; }
            .admin-dashboard #main :is(.dashboard-heading p, .dashboard-hero p, .section-heading p, .workflow-copy, .panel-heading p, .quick-link-note) {
                font-size: 16px;
                line-height: 1.5;
            }

            html[data-theme="dark"] body.admin-dashboard #main :is(.dashboard-heading p, .dashboard-hero p, .section-heading p, .workflow-copy, .panel-heading p, .quick-link-note) {
                color: #edf3fc !important;
            }
        }

        @media (max-width: 480px) {
            .admin-dashboard #main .dashboard-hero-actions { grid-template-columns: minmax(0, 1fr); }
        }
    </style>

</head>


<body class="admin-dashboard">


<!-- =====================================================
     HEADER
====================================================== -->

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
    data-admin-csrf-token="<?= htmlspecialchars($adminCsrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
>


    <div
        class="d-flex align-items-center justify-content-between"
    >
        <button type="button" class="bi bi-list toggle-sidebar-btn" aria-label="Toggle navigation"></button>

    </div>

    <div class="header-context">
        <i class="bi bi-grid-1x2" aria-hidden="true"></i>
        Administration workspace
    </div>


</header>




<?php

include __DIR__ . '/includes/sidebar.php';

?>



<!-- =====================================================
     MAIN
====================================================== -->

<main id="main" class="main admin-main">
    <div class="admin-content">
        <div class="dashboard-heading">
            <div>
                <nav class="dashboard-breadcrumb" aria-label="Breadcrumb">
                    <a href="dashboard.php">Home</a><span aria-hidden="true">/</span><span aria-current="page">Dashboard</span>
                </nav>
                <h1>Dashboard</h1>
                <p>Your place to make and share the school schedule.</p>
            </div>
        </div>

        <section class="dashboard-hero" aria-labelledby="dashboard-welcome">
            <div class="dashboard-hero-copy">
                <h2 id="dashboard-welcome">Welcome back, <?= dashboardEscape($firstName) ?></h2>
                <p>Choose a semester and let the system find a time, teacher, and room for every class.</p>
                <div class="period-chip">
                    <i class="bi bi-calendar2-week" aria-hidden="true"></i>
                    <span>Active academic period</span>
                    <?php if ($activeYear && $activeSemester): ?>
                        <strong><?= dashboardEscape($activeYear) ?> · <?= dashboardEscape($activeSemester) ?></strong>
                    <?php else: ?>
                        <a href="<?= !$activeYear ? 'academic-years.php' : 'semesters.php' ?>"><?= !$activeYear ? 'Set academic year' : 'Set semester' ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <div id="dashboard-priority-actions" class="dashboard-hero-actions" aria-label="Priority actions">
                <a class="primary-action" href="schedule-workflow.php"><i class="bi bi-magic" aria-hidden="true"></i> Make the schedule</a>
        <?php
        $openConflictCount = $dashboardCounts['conflicts'];
        $hasOpenConflicts = $openConflictCount !== null && $openConflictCount > 0;
        $conflictsClear = $openConflictCount === 0;
        ?>
        <a class="secondary-action <?= $hasOpenConflicts ? 'has-conflicts' : 'is-clear' ?>" href="conflicts.php"<?= $conflictsClear ? ' aria-label="Fix clashes. No open conflicts."' : '' ?>>
            <i class="bi <?= $conflictsClear ? 'bi-check-circle' : ($hasOpenConflicts ? 'bi-exclamation-triangle' : 'bi-dash-circle') ?>" aria-hidden="true"></i>
            Fix clashes
            <span class="attention-count <?= $conflictsClear || !$hasOpenConflicts ? 'is-clear' : '' ?>"><?= $conflictsClear ? 'None' : dashboardValue($openConflictCount) ?></span>
        </a>
            </div>
        </section>

        <section class="metric-grid" aria-label="Academic and scheduling summary">
            <?php
            $statCards = [
                ['programs', 'Active programs', 'bi-mortarboard', 'blue', 'programs.php'],
                ['students', 'Active students', 'bi-people', 'green', 'students.php'],
                ['instructors', 'Active instructors', 'bi-person-workspace', 'blue', 'instructors.php'],
                ['rooms', 'Available rooms', 'bi-building', 'yellow', 'rooms.php'],
                ['published', 'Published classes', 'bi-calendar-check', 'green', 'schedules.php'],
                ['conflicts', 'Open conflicts', 'bi-exclamation-triangle', 'red', 'conflicts.php']
            ];
            foreach ($statCards as [$key, $label, $icon, $color, $href]):
                if ($key === 'conflicts') {
                    $icon = $conflictsClear ? 'bi-check-circle' : ($hasOpenConflicts ? 'bi-exclamation-triangle' : 'bi-dash-circle');
                    $color = $conflictsClear ? 'green' : ($hasOpenConflicts ? 'red' : 'blue');
                }
                $hasAttention = $key === 'conflicts' && $dashboardCounts[$key] !== null && $dashboardCounts[$key] > 0;
            ?>
                <a class="metric-link" href="<?= dashboardEscape($href) ?>"<?= $hasAttention ? ' data-attention="true"' : '' ?>>
                    <div class="metric-card">
                        <div class="metric-top">
                            <span class="metric-label"><?= dashboardEscape($label) ?></span>
                            <span class="metric-icon <?= dashboardEscape($color) ?>"><i class="bi <?= dashboardEscape($icon) ?>" aria-hidden="true"></i></span>
                        </div>
                        <p class="metric-value"><?= dashboardValue($dashboardCounts[$key]) ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
        </section>

        <section class="dashboard-section" aria-labelledby="workflow-heading">
            <div class="section-heading">
                <div>
                    <h2 id="workflow-heading">How to make a schedule</h2>
                    <p>Do these steps in order. The system handles the hard part.</p>
                </div>
            </div>
            <div class="workflow-track">
                <a class="workflow-step" href="academic-years.php">
                    <span class="workflow-number">1</span>
                    <span><span class="workflow-title">Check classes, teachers, and rooms</span><span class="workflow-copy">Add classes and mark when people and rooms are free.</span></span>
                    <i class="bi bi-arrow-up-right workflow-arrow" aria-hidden="true"></i>
                </a>
                <a class="workflow-step" href="schedule-workflow.php">
                    <span class="workflow-number">2</span>
                    <span><span class="workflow-title">Make the schedule</span><span class="workflow-copy">We find times that fit students, teachers, and rooms.</span></span>
                    <i class="bi bi-arrow-up-right workflow-arrow" aria-hidden="true"></i>
                </a>
                <a class="workflow-step" href="conflicts.php">
                    <span class="workflow-number">3</span>
                    <span><span class="workflow-title">Fix clashes</span><span class="workflow-copy">If two classes overlap, we’ll show you what needs fixing.</span></span>
                    <i class="bi bi-arrow-up-right workflow-arrow" aria-hidden="true"></i>
                </a>
                <a class="workflow-step" href="schedule-workflow.php">
                    <span class="workflow-number">4</span>
                    <span><span class="workflow-title">Approve and publish</span><span class="workflow-copy">Check the final schedule, then share it with students and teachers.</span></span>
                    <i class="bi bi-arrow-up-right workflow-arrow" aria-hidden="true"></i>
                </a>
            </div>
        </section>

        <div class="dashboard-bottom-grid dashboard-section">
            <section class="dashboard-panel" aria-labelledby="activity-heading">
                <div class="panel-heading">
                    <div>
                        <h2 id="activity-heading">Recent schedule activity</h2>
                        <p>Latest class meetings created or updated.</p>
                    </div>
                    <a class="text-link" href="schedules.php">All schedules <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
                <?php if ($recentSchedules): ?>
                    <div class="activity-table-wrap" tabindex="0" role="region" aria-label="Recent schedule records">
                        <table class="activity-table">
                            <thead>
                                <tr><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Instructor</th><th scope="col">Room</th><th scope="col">Day and time</th><th scope="col">Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentSchedules as $schedule):
                                    $instructorName = trim((string)($schedule['first_name'] ?? '') . ' ' . (string)($schedule['last_name'] ?? ''));
                                    $dayLabel = ucfirst(strtolower((string)($schedule['day_of_week'] ?? '')));
                                    $startTime = substr((string)($schedule['start_time'] ?? ''), 0, 5);
                                    $endTime = substr((string)($schedule['end_time'] ?? ''), 0, 5);
                                    $timeLabel = trim($dayLabel . ' ' . $startTime . ($endTime !== '' ? '–' . $endTime : ''));
                                    $statusLabel = strtoupper((string)($schedule['status'] ?? 'DRAFT'));
                                ?>
                                    <tr>
                                        <td><span class="activity-subject-code"><?= dashboardEscape($schedule['subject_code'] ?? 'Subject') ?></span><span class="subject-name" title="<?= dashboardEscape($schedule['subject_name'] ?? '') ?>"><?= dashboardEscape($schedule['subject_name'] ?? '') ?></span></td>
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
                    <?php if ($recentSchedulePage > 1 || $recentScheduleHasNext): ?>
                        <nav class="activity-pagination" aria-label="Recent schedule pages">
                            <span>Page <?= $recentSchedulePage ?></span>
                            <span class="activity-pagination-links">
                                <?php if ($recentSchedulePage > 1): ?><a href="?activity_page=<?= $recentSchedulePage - 1 ?>#activity-heading" rel="prev">Previous</a><?php endif; ?>
                                <?php if ($recentScheduleHasNext): ?><a href="?activity_page=<?= $recentSchedulePage + 1 ?>#activity-heading" rel="next">Next</a><?php endif; ?>
                            </span>
                        </nav>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="schedule-empty">
                        <i class="bi bi-calendar2-plus" aria-hidden="true"></i>
                        <h3>No schedule records yet</h3>
                        <p>Prepare the academic data, then generate a draft timetable for review.</p>
                        <a class="empty-link" href="schedule-workflow.php">Open scheduling workflow <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>
                <?php endif; ?>
            </section>

            <aside class="dashboard-panel" aria-labelledby="shortcuts-heading">
                <div class="panel-heading">
                    <div>
                        <h2 id="shortcuts-heading">Manage academic data</h2>
                        <p>Keep scheduling records ready to use.</p>
                    </div>
                </div>
                <ul class="quick-link-list">
                    <li><a class="quick-link" href="academic-years.php"><span class="quick-link-icon"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span><span><span class="quick-link-title">Academic years</span><span class="quick-link-note">Manage year records</span></span><i class="bi bi-chevron-right quick-link-arrow" aria-hidden="true"></i></a></li>
                    <li><a class="quick-link" href="semesters.php"><span class="quick-link-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span><span><span class="quick-link-title">Semesters</span><span class="quick-link-note">Set the active term</span></span><i class="bi bi-chevron-right quick-link-arrow" aria-hidden="true"></i></a></li>
                    <li><a class="quick-link" href="programs.php"><span class="quick-link-icon"><i class="bi bi-mortarboard" aria-hidden="true"></i></span><span><span class="quick-link-title">Programs and sections</span><span class="quick-link-note">Curriculum and class groups</span></span><i class="bi bi-chevron-right quick-link-arrow" aria-hidden="true"></i></a></li>
                    <li><a class="quick-link" href="instructors.php"><span class="quick-link-icon"><i class="bi bi-person-workspace" aria-hidden="true"></i></span><span><span class="quick-link-title">Instructors</span><span class="quick-link-note">Assignments and availability</span></span><i class="bi bi-chevron-right quick-link-arrow" aria-hidden="true"></i></a></li>
                    <li><a class="quick-link" href="rooms.php"><span class="quick-link-icon"><i class="bi bi-building" aria-hidden="true"></i></span><span><span class="quick-link-title">Rooms and facilities</span><span class="quick-link-note">Classrooms and laboratories</span></span><i class="bi bi-chevron-right quick-link-arrow" aria-hidden="true"></i></a></li>
                    <li><a class="quick-link" href="student-registration.php"><span class="quick-link-icon"><i class="bi bi-person-plus" aria-hidden="true"></i></span><span><span class="quick-link-title">Student registrations</span><span class="quick-link-note">Requests awaiting review</span></span><span class="registration-count"><?= dashboardValue($dashboardCounts['registrations']) ?></span></a></li>
                </ul>
            </aside>
        </div>
    </div>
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
    aria-label="Back to top"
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

<script src="../assets/js/main.min.js?v=2"></script>

</body>

</html>
