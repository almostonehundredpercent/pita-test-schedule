<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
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

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';

// =====================================================
// FETCH ACTIVITY LOGS
// =====================================================

$activityLogs = [];

$message = '';
$messageType = '';

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            al.id,
            al.user_id,
            al.action,
            al.module,
            al.description,
            al.ip_address,
            al.user_agent,
            al.created_at,

            u.fullname,
            u.username,
            u.role AS user_role

        FROM activity_logs al

        LEFT JOIN users u
            ON al.user_id = u.id

        ORDER BY al.created_at DESC, al.id DESC"
    );

    $activityLogs =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

}
catch (PDOException $e) {

    $message =
        'Unable to load activity logs: ' .
        $e->getMessage();

    $messageType =
        'danger';
}

// =====================================================
// STATISTICS
// =====================================================

$totalLogs =
    count($activityLogs);

$todayLogs = 0;

$loginLogs = 0;

$userManagementLogs = 0;

$systemLogs = 0;

$today =
    date('Y-m-d');

foreach ($activityLogs as $log) {

    // -------------------------------------------------
    // TODAY
    // -------------------------------------------------

    if (
        !empty($log['created_at']) &&
        date(
            'Y-m-d',
            strtotime($log['created_at'])
        ) === $today
    ) {

        $todayLogs++;
    }

    // -------------------------------------------------
    // ACTION
    // -------------------------------------------------

    $action =
        strtoupper(
            trim(
                $log['action'] ?? ''
            )
        );

    if (
        strpos(
            $action,
            'LOGIN'
        ) !== false
    ) {

        $loginLogs++;
    }

    // -------------------------------------------------
    // MODULE
    // -------------------------------------------------

    $module =
        strtoupper(
            trim(
                $log['module'] ?? ''
            )
        );

    if (
        $module === 'USERS' ||
        $module === 'USER' ||
        strpos(
            $module,
            'USER'
        ) !== false
    ) {

        $userManagementLogs++;
    }

    if (
        $module === 'SYSTEM' ||
        $module === 'AUTHENTICATION' ||
        $module === 'AUTH'
    ) {

        $systemLogs++;
    }
}

// =====================================================
// ACTION DISPLAY HELPER
// =====================================================

function getActionDisplay(string $action): string
{
    $action =
        trim($action);

    if ($action === '') {

        return 'Activity';
    }

    return ucwords(
        strtolower(
            str_replace(
                [
                    '_',
                    '-'
                ],
                ' ',
                $action
            )
        )
    );
}

// =====================================================
// ACTION CLASS
// =====================================================

function getActionClass(string $action): string
{
    $action =
        strtoupper(
            trim($action)
        );

    if (
        strpos($action, 'LOGIN') !== false ||
        strpos($action, 'AUTH') !== false
    ) {

        return 'login';
    }

    if (
        strpos($action, 'CREATE') !== false ||
        strpos($action, 'ADD') !== false ||
        strpos($action, 'INSERT') !== false
    ) {

        return 'create';
    }

    if (
        strpos($action, 'UPDATE') !== false ||
        strpos($action, 'EDIT') !== false
    ) {

        return 'update';
    }

    if (
        strpos($action, 'DELETE') !== false ||
        strpos($action, 'REMOVE') !== false ||
        strpos($action, 'DEACTIVATE') !== false
    ) {

        return 'delete';
    }

    if (
        strpos($action, 'LOCK') !== false
    ) {

        return 'lock';
    }

    if (
        strpos($action, 'LOGOUT') !== false
    ) {

        return 'logout';
    }

    return 'default';
}

// =====================================================
// MODULE CLASS
// =====================================================

function getModuleClass(string $module): string
{
    $module =
        strtoupper(
            trim($module)
        );

    if (
        strpos($module, 'USER') !== false
    ) {

        return 'users';
    }

    if (
        strpos($module, 'PROGRAM') !== false
    ) {

        return 'programs';
    }

    if (
        strpos($module, 'SUBJECT') !== false
    ) {

        return 'subjects';
    }

    if (
        strpos($module, 'ROOM') !== false ||
        strpos($module, 'LAB') !== false
    ) {

        return 'rooms';
    }

    if (
        strpos($module, 'INSTRUCTOR') !== false
    ) {

        return 'instructors';
    }

    if (
        strpos($module, 'SCHEDULE') !== false
    ) {

        return 'schedules';
    }

    if (
        strpos($module, 'AUTH') !== false ||
        strpos($module, 'LOGIN') !== false
    ) {

        return 'authentication';
    }

    return 'default';
}

// =====================================================
// MODULE DISPLAY
// =====================================================

function getModuleDisplay(string $module): string
{
    if (trim($module) === '') {

        return 'System';
    }

    return ucwords(
        strtolower(
            str_replace(
                [
                    '_',
                    '-'
                ],
                ' ',
                trim($module)
            )
        )
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Activity Logs - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Activity Logs for Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <link
        href="../img/pita.ico"
        rel="icon"
    >

    <link
        href="../img/pita-optimized.png"
        rel="apple-touch-icon"
    >

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,500,500i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >

    <link
        href="../bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../bootstrap-icons/bootstrap-icons.css"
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

    <link
        href="../css/style.min.css"
        rel="stylesheet"
    >

    <style>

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

        .activity-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .activity-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .activity-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .activity-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .activity-search {
            position: relative;
            min-width: 300px;
        }

        .activity-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .activity-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .activity-search input:focus {
            border-color: #0d6efd;
            box-shadow:
                0 0 0 0.15rem
                rgba(13, 110, 253, 0.10);
        }

        .filter-select {
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
            min-width: 150px;
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .activity-table-wrapper {
            overflow-x: auto;
        }

        .activity-table {
            margin-bottom: 0;
            min-width: 1100px;
        }

        .activity-table thead th {
            background: #f8faff;
            color: #6c757d;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-bottom: 1px solid #e5ebf3;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .activity-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .activity-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .activity-table tbody tr:hover {
            background: #fafcff;
        }

        /* =====================================================
           USER
        ===================================================== */

        .activity-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .activity-avatar {
            width: 36px;
            height: 36px;
            min-width: 36px;
            border-radius: 50%;
            background: #eaf2ff;
            color: #0d6efd;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
        }

        .activity-user-name {
            color: #012970;
            font-weight: 700;
        }

        .activity-user-name.system {
            color: #6c757d;
        }

        .activity-user-username {
            color: #899bbd;
            font-size: 10px;
            margin-top: 2px;
        }

        /* =====================================================
           ACTION BADGES
        ===================================================== */

        .action-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .action-badge.login {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .action-badge.create {
            background: #e9f8f0;
            color: #198754;
        }

        .action-badge.update {
            background: #fff7df;
            color: #b58105;
        }

        .action-badge.delete {
            background: #ffe9e9;
            color: #dc3545;
        }

        .action-badge.lock {
            background: #f3eaff;
            color: #6f42c1;
        }

        .action-badge.logout {
            background: #f1f3f5;
            color: #6c757d;
        }

        .action-badge.default {
            background: #f1f3f5;
            color: #6c757d;
        }

        /* =====================================================
           MODULE BADGES
        ===================================================== */

        .module-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }

        .module-badge.users {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .module-badge.programs {
            background: #e9f8f0;
            color: #198754;
        }

        .module-badge.subjects {
            background: #fff7df;
            color: #b58105;
        }

        .module-badge.rooms {
            background: #f3eaff;
            color: #6f42c1;
        }

        .module-badge.instructors {
            background: #e9f8f0;
            color: #198754;
        }

        .module-badge.schedules {
            background: #ffe9e9;
            color: #dc3545;
        }

        .module-badge.authentication {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .module-badge.default {
            background: #f1f3f5;
            color: #6c757d;
        }

        /* =====================================================
           DESCRIPTION
        ===================================================== */

        .activity-description {
            max-width: 360px;
            color: #495057;
            line-height: 1.5;
        }

        .activity-description-text {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .activity-ip {
            font-family: monospace;
            font-size: 11px;
            color: #6c757d;
            background: #f8faff;
            border: 1px solid #e5ebf3;
            padding: 4px 7px;
            border-radius: 5px;
        }

        .activity-date {
            white-space: nowrap;
            color: #6c757d;
            font-size: 11px;
            font-weight: 600;
        }

        /* =====================================================
           VIEW BUTTON
        ===================================================== */

        .activity-view-btn {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f4f7fb;
            color: #6c757d;
            transition: all 0.2s ease;
        }

        .activity-view-btn:hover {
            background: #eaf2ff;
            color: #0d6efd;
            transform: translateY(-1px);
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .activity-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .activity-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .activity-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .activity-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 9px;
            border: 1px solid #dce4ef;
            background: #fff;
            color: #495057;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .activity-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .activity-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .activity-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .activity-page-ellipsis {
            min-width: 28px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        /* =====================================================
           EMPTY STATE
        ===================================================== */

        .empty-state {
            text-align: center;
            padding: 55px 20px;
            display: none;
        }

        .empty-state i {
            font-size: 45px;
            color: #c9d4e5;
            margin-bottom: 12px;
        }

        .empty-state h5 {
            color: #012970;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .empty-state p {
            color: #899bbd;
            font-size: 13px;
            margin: 0;
        }

        /* =====================================================
           VIEW MODAL
        ===================================================== */

        .activity-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(1, 41, 112, 0.35);
            backdrop-filter: blur(2px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .activity-modal-overlay.show {
            display: flex;
        }

        .activity-modal {
            width: 100%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow:
                0 15px 50px
                rgba(1, 41, 112, 0.20);
            animation: modalSlideIn 0.2s ease;
        }

        @keyframes modalSlideIn {

            from {
                opacity: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }

        }

        .activity-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .activity-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .activity-modal-subtitle {
            margin: 3px 0 0;
            color: #899bbd;
            font-size: 11px;
        }

        .modal-close-btn {
            width: 35px;
            height: 35px;
            border: 0;
            border-radius: 7px;
            background: #f4f7fb;
            color: #6c757d;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .modal-close-btn:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .activity-modal-body {
            padding: 24px;
        }

        .detail-label {
            font-size: 11px;
            font-weight: 700;
            color: #899bbd;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .detail-value {
            min-height: 42px;
            padding: 11px 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #f8faff;
            color: #012970;
            font-size: 13px;
            font-weight: 600;
            word-break: break-word;
        }

        .detail-description {
            min-height: 80px;
            line-height: 1.6;
            font-weight: 500;
            white-space: pre-wrap;
        }

        .detail-user-agent {
            min-height: 80px;
            max-height: 160px;
            overflow-y: auto;
            font-family: monospace;
            font-size: 11px;
            font-weight: 500;
            color: #495057;
        }

        .activity-modal-footer {
            padding: 16px 24px;
            border-top: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: flex-end;
        }

        .btn-modal {
            min-height: 40px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
        }

        /* =====================================================
           TOAST
        ===================================================== */

        .toast-message {
            position: fixed;
            right: 25px;
            bottom: 25px;
            min-width: 320px;
            max-width: 450px;
            padding: 16px 18px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 99999;
            box-shadow:
                0 8px 25px
                rgba(0, 0, 0, 0.18);
            animation:
                toastSlideIn 0.35s ease forwards;
            font-size: 14px;
            font-weight: 500;
        }

        .toast-error {
            background: #ffffff;
            color: #dc3545;
            border-left: 5px solid #dc3545;
        }

        .toast-icon {
            width: 28px;
            height: 28px;
            min-width: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 15px;
            background: #dc3545;
            color: #ffffff;
        }

        .toast-text {
            flex: 1;
            line-height: 1.5;
        }

        .toast-close {
            border: none;
            background: transparent;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            padding: 0 2px;
            color: #777;
        }

        @keyframes toastSlideIn {

            from {
                opacity: 0;
                transform: translateX(100%);
            }

            to {
                opacity: 1;
                transform: translateX(0);
            }

        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .activity-toolbar {
                align-items: stretch;
            }

            .activity-toolbar-left {
                width: 100%;
            }

            .activity-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .activity-card .card-body {
                padding: 16px;
            }

            .activity-pagination-wrapper {
                justify-content: center;
            }

            .activity-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 576px) {

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
                max-width: none;
            }

        }

    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>

<body>

<!-- =====================================================
     HEADER
====================================================== -->

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>

    <div
        class="d-flex align-items-center justify-content-between"
    >

        <a
            href="dashboard.php"
            class="logo d-flex align-items-center"
        >

            <img
                src="../img/pita-optimized.png"
                alt="Polytechnic Institute of Tabaco Logo"
                width="60" height="60"
            >

            <span class="d-none d-lg-block">
                PITA - Smart Scheduler
            </span>

        </a>

        <i class="bi bi-list toggle-sidebar-btn"></i>

    </div>

</header>


<!-- =====================================================
     SIDEBAR
====================================================== -->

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
            Activity Logs
        </h1>

        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">

                    <a href="dashboard.php">
                        Home
                    </a>

                </li>

                <li class="breadcrumb-item">
                    System Management
                </li>

                <li class="breadcrumb-item active">
                    <a href="activity-logs.php">
                        Activity Logs
                    </a>
                    
                </li>

            </ol>

        </nav>

    </div>


    <!-- =================================================
         TOAST
    ================================================== -->

    <?php if ($message !== ''): ?>

        <div
            id="toastMessage"
            class="toast-message"
            role="alert"
        >

            <div class="toast-icon">
                !
            </div>

            <div class="toast-text">

                <?= htmlspecialchars($message) ?>

            </div>

            <button
                type="button"
                class="toast-close"
                onclick="closeToast()"
            >

                &times;

            </button>

        </div>

    <?php endif; ?>


    <!-- =================================================
         STATISTICS
    ================================================== -->

    <section class="section">

        <div class="row">

            <!-- TOTAL -->

            <div class="col-lg-3 col-md-6">

                <div class="card activity-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#eaf2ff;
                                    color:#0d6efd;
                                "
                            >

                                <i class="bi bi-journal-text"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Activities
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalLogs ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- TODAY -->

            <div class="col-lg-3 col-md-6">

                <div class="card activity-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#e9f8f0;
                                    color:#198754;
                                "
                            >

                                <i class="bi bi-calendar-check"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Today's Activities
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >

                                    <?= $todayLogs ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- LOGIN -->

            <div class="col-lg-3 col-md-6">

                <div class="card activity-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#f3eaff;
                                    color:#6f42c1;
                                "
                            >

                                <i class="bi bi-box-arrow-in-right"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Login Activities
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6f42c1;
                                    "
                                >

                                    <?= $loginLogs ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- USER MANAGEMENT -->

            <div class="col-lg-3 col-md-6">

                <div class="card activity-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#fff7df;
                                    color:#b58105;
                                "
                            >

                                <i class="bi bi-person-gear"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    User Activities
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#b58105;
                                    "
                                >

                                    <?= $userManagementLogs ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ACTIVITY LOG TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card activity-card">

                    <div class="card-body">

                        <!-- TOOLBAR -->

                        <div class="activity-toolbar">

                            <div class="activity-toolbar-left">

                                <!-- SEARCH -->

                                <div class="activity-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="activitySearch"
                                        class="form-control"
                                        placeholder="Search activity logs..."
                                    >

                                </div>


                                <!-- ACTION FILTER -->

                                <select
                                    id="actionFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Actions
                                    </option>

                                    <?php

                                    $uniqueActions = [];

                                    foreach ($activityLogs as $log) {

                                        $action =
                                            $log['action'] ?? '';

                                        if (
                                            $action !== '' &&
                                            !in_array(
                                                $action,
                                                $uniqueActions,
                                                true
                                            )
                                        ) {

                                            $uniqueActions[] =
                                                $action;
                                        }
                                    }

                                    usort(
                                        $uniqueActions,
                                        'strnatcasecmp'
                                    );

                                    ?>

                                    <?php foreach ($uniqueActions as $action): ?>

                                        <option
                                            value="<?= htmlspecialchars($action) ?>"
                                        >

                                            <?= htmlspecialchars(
                                                getActionDisplay($action)
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>


                                <!-- MODULE FILTER -->

                                <select
                                    id="moduleFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Modules
                                    </option>

                                    <?php

                                    $uniqueModules = [];

                                    foreach ($activityLogs as $log) {

                                        $module =
                                            $log['module'] ?? '';

                                        if (
                                            $module !== '' &&
                                            !in_array(
                                                $module,
                                                $uniqueModules,
                                                true
                                            )
                                        ) {

                                            $uniqueModules[] =
                                                $module;
                                        }
                                    }

                                    usort(
                                        $uniqueModules,
                                        'strnatcasecmp'
                                    );

                                    ?>

                                    <?php foreach ($uniqueModules as $module): ?>

                                        <option
                                            value="<?= htmlspecialchars($module) ?>"
                                        >

                                            <?= htmlspecialchars(
                                                getModuleDisplay($module)
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>


                            </div>

                        </div>


                        <!-- TABLE -->

                        <div class="activity-table-wrapper">

                            <table
                                class="table activity-table"
                                id="activityTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            User
                                        </th>

                                        <th>
                                            Action
                                        </th>

                                        <th>
                                            Module
                                        </th>

                                        <th>
                                            Description
                                        </th>

                                        <th>
                                            IP Address
                                        </th>

                                        <th>
                                            Date & Time
                                        </th>

                                        <th>
                                            Action
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="activityTableBody">

                                    <?php if (empty($activityLogs)): ?>

                                        <tr id="noLogsRow">

                                            <td
                                                colspan="7"
                                                class="text-center text-muted py-4"
                                            >

                                                No activity logs found.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($activityLogs as $log): ?>

                                            <?php

                                            $logAction =
                                                $log['action'] ?? '';

                                            $logModule =
                                                $log['module'] ?? '';

                                            $logDescription =
                                                $log['description'] ?? '';

                                            $logUser =
                                                $log['fullname'] ?? '';

                                            $logUsername =
                                                $log['username'] ?? '';

                                            $initial =
                                                strtoupper(
                                                    substr(
                                                        trim(
                                                            $logUser
                                                        ),
                                                        0,
                                                        1
                                                    )
                                                );

                                            if (
                                                $logUser === ''
                                            ) {

                                                $logUser =
                                                    'System';

                                                $initial =
                                                    'S';
                                            }

                                            $actionClass =
                                                getActionClass(
                                                    $logAction
                                                );

                                            $moduleClass =
                                                getModuleClass(
                                                    $logModule
                                                );

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
                                                            $log['fullname'] ?? '',
                                                            $log['username'] ?? '',
                                                            $logAction,
                                                            getActionDisplay($logAction),
                                                            $logModule,
                                                            getModuleDisplay($logModule),
                                                            $logDescription,
                                                            $log['ip_address'] ?? '',
                                                            $log['created_at'] ?? ''
                                                        ]
                                                    )
                                                );

                                            ?>

                                            <tr
                                                data-log-row="1"
                                                data-action="<?= htmlspecialchars($logAction) ?>"
                                                data-module="<?= htmlspecialchars($logModule) ?>"
                                                data-search="<?= htmlspecialchars($searchData) ?>"
                                            >

                                                <!-- USER -->

                                                <td>

                                                    <div class="activity-user">

                                                        <div class="activity-avatar">

                                                            <?= htmlspecialchars($initial) ?>

                                                        </div>

                                                        <div>

                                                            <div
                                                                class="activity-user-name <?= ($log['fullname'] ?? '') === '' ? 'system' : '' ?>"
                                                            >

                                                                <?= htmlspecialchars(
                                                                    $logUser
                                                                ) ?>

                                                            </div>

                                                            <?php if ($logUsername !== ''): ?>

                                                                <div class="activity-user-username">

                                                                    @<?= htmlspecialchars(
                                                                        $logUsername
                                                                    ) ?>

                                                                </div>

                                                            <?php else: ?>

                                                                <div class="activity-user-username">

                                                                    User ID:
                                                                    <?= $log['user_id'] !== null
                                                                        ? intval($log['user_id'])
                                                                        : 'System'
                                                                    ?>

                                                                </div>

                                                            <?php endif; ?>

                                                        </div>

                                                    </div>

                                                </td>


                                                <!-- ACTION -->

                                                <td>

                                                    <span
                                                        class="action-badge <?= htmlspecialchars($actionClass) ?>"
                                                    >

                                                        <?php

                                                        $actionIcon =
                                                            'bi-activity';

                                                        if (
                                                            $actionClass === 'login'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-box-arrow-in-right';

                                                        }
                                                        elseif (
                                                            $actionClass === 'create'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-plus-circle';

                                                        }
                                                        elseif (
                                                            $actionClass === 'update'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-pencil';

                                                        }
                                                        elseif (
                                                            $actionClass === 'delete'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-trash';

                                                        }
                                                        elseif (
                                                            $actionClass === 'lock'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-lock';

                                                        }
                                                        elseif (
                                                            $actionClass === 'logout'
                                                        ) {

                                                            $actionIcon =
                                                                'bi-box-arrow-right';

                                                        }

                                                        ?>

                                                        <i
                                                            class="bi <?= $actionIcon ?>"
                                                        ></i>

                                                        <?= htmlspecialchars(
                                                            getActionDisplay(
                                                                $logAction
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- MODULE -->

                                                <td>

                                                    <span
                                                        class="module-badge <?= htmlspecialchars($moduleClass) ?>"
                                                    >

                                                        <?= htmlspecialchars(
                                                            getModuleDisplay(
                                                                $logModule
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- DESCRIPTION -->

                                                <td>

                                                    <div
                                                        class="activity-description"
                                                    >

                                                        <div
                                                            class="activity-description-text"
                                                            title="<?= htmlspecialchars($logDescription) ?>"
                                                        >

                                                            <?= htmlspecialchars(
                                                                $logDescription !== ''
                                                                    ? $logDescription
                                                                    : 'No description provided.'
                                                            ) ?>

                                                        </div>

                                                    </div>

                                                </td>


                                                <!-- IP -->

                                                <td>

                                                    <?php if (!empty($log['ip_address'])): ?>

                                                        <span class="activity-ip">

                                                            <?= htmlspecialchars(
                                                                $log['ip_address']
                                                            ) ?>

                                                        </span>

                                                    <?php else: ?>

                                                        <span
                                                            class="text-muted"
                                                            style="font-size:11px;"
                                                        >
                                                            —
                                                        </span>

                                                    <?php endif; ?>

                                                </td>


                                                <!-- DATE -->

                                                <td>

                                                    <div class="activity-date">

                                                        <?= htmlspecialchars(
                                                            date(
                                                                'M d, Y',
                                                                strtotime(
                                                                    $log['created_at']
                                                                )
                                                            )
                                                        ) ?>

                                                        <br>

                                                        <?= htmlspecialchars(
                                                            date(
                                                                'h:i A',
                                                                strtotime(
                                                                    $log['created_at']
                                                                )
                                                            )
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <!-- VIEW -->

                                                <td>

                                                    <button
                                                        type="button"
                                                        class="activity-view-btn"
                                                        title="View Activity"
                                                        onclick='viewActivityLog(<?= json_encode(
                                                            $log,
                                                            JSON_HEX_TAG |
                                                            JSON_HEX_APOS |
                                                            JSON_HEX_QUOT |
                                                            JSON_HEX_AMP
                                                        ) ?>)'
                                                    >

                                                        <i class="bi bi-eye"></i>

                                                    </button>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>


                        <!-- EMPTY STATE -->

                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-journal-x"></i>

                            <h5>
                                No Activity Logs Found
                            </h5>

                            <p>
                                No activity logs match your current search or filters.
                            </p>

                        </div>


                        <!-- PAGINATION -->

                        <div class="activity-pagination-wrapper">

                            <div
                                id="activityPaginationInfo"
                                class="activity-pagination-info"
                            ></div>

                            <div
                                id="activityPagination"
                                class="activity-pagination"
                            ></div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     VIEW ACTIVITY MODAL
====================================================== -->

<div
    id="activityModalOverlay"
    class="activity-modal-overlay"
>

    <div class="activity-modal">

        <div class="activity-modal-header">

            <div>

                <h5 class="activity-modal-title">

                    Activity Details

                </h5>

                <p class="activity-modal-subtitle">

                    Detailed system activity information.

                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeActivityModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="activity-modal-body">

            <div class="row g-3">

                <!-- USER -->

                <div class="col-md-6">

                    <div class="detail-label">
                        User
                    </div>

                    <div
                        class="detail-value"
                        id="detailUser"
                    >
                        —
                    </div>

                </div>


                <!-- USERNAME -->

                <div class="col-md-6">

                    <div class="detail-label">
                        Username
                    </div>

                    <div
                        class="detail-value"
                        id="detailUsername"
                    >
                        —
                    </div>

                </div>


                <!-- ACTION -->

                <div class="col-md-6">

                    <div class="detail-label">
                        Action
                    </div>

                    <div
                        class="detail-value"
                        id="detailAction"
                    >
                        —
                    </div>

                </div>


                <!-- MODULE -->

                <div class="col-md-6">

                    <div class="detail-label">
                        Module
                    </div>

                    <div
                        class="detail-value"
                        id="detailModule"
                    >
                        —
                    </div>

                </div>


                <!-- IP -->

                <div class="col-md-6">

                    <div class="detail-label">
                        IP Address
                    </div>

                    <div
                        class="detail-value"
                        id="detailIp"
                    >
                        —
                    </div>

                </div>


                <!-- DATE -->

                <div class="col-md-6">

                    <div class="detail-label">
                        Date & Time
                    </div>

                    <div
                        class="detail-value"
                        id="detailDate"
                    >
                        —
                    </div>

                </div>


                <!-- DESCRIPTION -->

                <div class="col-12">

                    <div class="detail-label">
                        Description
                    </div>

                    <div
                        class="detail-value detail-description"
                        id="detailDescription"
                    >
                        —
                    </div>

                </div>


                <!-- USER AGENT -->

                <div class="col-12">

                    <div class="detail-label">
                        User Agent
                    </div>

                    <div
                        class="detail-value detail-user-agent"
                        id="detailUserAgent"
                    >
                        —
                    </div>

                </div>


                <!-- LOG ID -->

                <div class="col-12">

                    <div class="detail-label">
                        Log ID
                    </div>

                    <div
                        class="detail-value"
                        id="detailId"
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="activity-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeActivityModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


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

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/chart.js/chart.umd.js"></script>

<script src="../assets/vendor/echarts/echarts.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/vendor/tinymce/tinymce.min.js"></script>

<script src="../assets/vendor/php-email-form/validate.js"></script>

<script src="../js/main.min.js"></script>


<script>

// =====================================================
// CLOSE TOAST
// =====================================================

function closeToast() {

    const toast =
        document.getElementById(
            "toastMessage"
        );

    if (!toast) {

        return;

    }

    toast.remove();

}


// =====================================================
// ACTION DISPLAY
// =====================================================

function getActionDisplayJS(action) {

    if (!action) {

        return "Activity";

    }

    return action
        .replace(
            /[_-]/g,
            " "
        )
        .toLowerCase()
        .replace(
            /\b\w/g,
            function (letter) {

                return letter.toUpperCase();

            }
        );

}


// =====================================================
// MODULE DISPLAY
// =====================================================

function getModuleDisplayJS(module) {

    if (!module) {

        return "System";

    }

    return module
        .replace(
            /[_-]/g,
            " "
        )
        .toLowerCase()
        .replace(
            /\b\w/g,
            function (letter) {

                return letter.toUpperCase();

            }
        );

}


// =====================================================
// FORMAT DATE
// =====================================================

function formatActivityDate(value) {

    if (!value) {

        return "—";

    }

    const date =
        new Date(
            value.replace(
                " ",
                "T"
            )
        );


    if (
        isNaN(
            date.getTime()
        )
    ) {

        return value;

    }


    return date.toLocaleString(
        "en-US",
        {
            month: "short",
            day: "2-digit",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit"
        }
    );

}


// =====================================================
// VIEW ACTIVITY LOG
// =====================================================

function viewActivityLog(log) {

    document.getElementById(
        "detailUser"
    ).textContent =
        log.fullname ||
        "System";


    document.getElementById(
        "detailUsername"
    ).textContent =
        log.username
            ? "@" + log.username
            : "—";


    document.getElementById(
        "detailAction"
    ).textContent =
        getActionDisplayJS(
            log.action
        );


    document.getElementById(
        "detailModule"
    ).textContent =
        getModuleDisplayJS(
            log.module
        );


    document.getElementById(
        "detailIp"
    ).textContent =
        log.ip_address ||
        "—";


    document.getElementById(
        "detailDate"
    ).textContent =
        formatActivityDate(
            log.created_at
        );


    document.getElementById(
        "detailDescription"
    ).textContent =
        log.description ||
        "No description provided.";


    document.getElementById(
        "detailUserAgent"
    ).textContent =
        log.user_agent ||
        "No user agent information available.";


    document.getElementById(
        "detailId"
    ).textContent =
        log.id
            ? "#" + log.id
            : "—";


    document.getElementById(
        "activityModalOverlay"
    ).classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CLOSE ACTIVITY MODAL
// =====================================================

function closeActivityModal() {

    document.getElementById(
        "activityModalOverlay"
    ).classList.remove(
        "show"
    );


    document.body.style.overflow =
        "";

}


// =====================================================
// DOM READY
// =====================================================

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const searchInput =
            document.getElementById(
                "activitySearch"
            );


        const actionFilter =
            document.getElementById(
                "actionFilter"
            );


        const moduleFilter =
            document.getElementById(
                "moduleFilter"
            );


        const tableBody =
            document.getElementById(
                "activityTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        const pagination =
            document.getElementById(
                "activityPagination"
            );


        const paginationInfo =
            document.getElementById(
                "activityPaginationInfo"
            );


        const modalOverlay =
            document.getElementById(
                "activityModalOverlay"
            );


        const closeModalButton =
            document.getElementById(
                "closeActivityModal"
            );


        const closeModalBottom =
            document.getElementById(
                "closeActivityModalButton"
            );


        const ROWS_PER_PAGE =
            10;


        let currentPage =
            1;


        // =================================================
        // CLOSE MODAL
        // =================================================

        closeModalButton.addEventListener(
            "click",
            closeActivityModal
        );


        closeModalBottom.addEventListener(
            "click",
            closeActivityModal
        );


        modalOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    modalOverlay
                ) {

                    closeActivityModal();

                }

            }
        );


        // =================================================
        // ESCAPE
        // =================================================

        document.addEventListener(
            "keydown",
            function (event) {

                if (
                    event.key ===
                    "Escape"
                ) {

                    if (
                        modalOverlay.classList.contains(
                            "show"
                        )
                    ) {

                        closeActivityModal();

                    }

                }

            }
        );


        // =================================================
        // GET ROWS
        // =================================================

        function getRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-log-row="1"]'
                )
            );

        }


        // =================================================
        // FILTER ROWS
        // =================================================

        function getFilteredRows() {

            const search =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const action =
                actionFilter.value;


            const module =
                moduleFilter.value;


            return getRows().filter(
                function (row) {

                    const searchData =
                        (
                            row.dataset.search ||
                            ""
                        )
                        .toLowerCase();


                    const rowAction =
                        row.dataset.action ||
                        "";


                    const rowModule =
                        row.dataset.module ||
                        "";


                    const matchesSearch =
                        search === "" ||
                        searchData.includes(
                            search
                        );


                    const matchesAction =
                        action === "ALL" ||
                        rowAction === action;


                    const matchesModule =
                        module === "ALL" ||
                        rowModule === module;


                    return (
                        matchesSearch &&
                        matchesAction &&
                        matchesModule
                    );

                }
            );

        }


        // =================================================
        // PAGE BUTTON
        // =================================================

        function createPageButton(
            label,
            page,
            disabled = false,
            active = false
        ) {

            const button =
                document.createElement(
                    "button"
                );


            button.type =
                "button";


            button.className =
                "activity-page-btn";


            if (active) {

                button.classList.add(
                    "active"
                );

            }


            button.textContent =
                label;


            button.disabled =
                disabled;


            if (
                !disabled &&
                !active
            ) {

                button.addEventListener(
                    "click",
                    function () {

                        currentPage =
                            page;

                        renderLogs();

                    }
                );

            }


            return button;

        }


        // =================================================
        // ELLIPSIS
        // =================================================

        function addEllipsis() {

            const span =
                document.createElement(
                    "span"
                );


            span.className =
                "activity-page-ellipsis";


            span.textContent =
                "...";


            pagination.appendChild(
                span
            );

        }


        // =================================================
        // PAGINATION
        // =================================================

        function renderPagination(
            totalRows,
            totalPages,
            startIndex,
            endIndex
        ) {

            pagination.innerHTML =
                "";


            if (totalRows === 0) {

                paginationInfo.textContent =
                    "";

                return;

            }


            paginationInfo.textContent =
                "Showing " +
                (startIndex + 1) +
                " to " +
                endIndex +
                " of " +
                totalRows +
                " activities";


            if (totalPages <= 1) {

                return;

            }


            // PREVIOUS

            pagination.appendChild(
                createPageButton(
                    "‹",
                    currentPage - 1,
                    currentPage === 1
                )
            );


            // PAGE NUMBERS

            if (totalPages <= 7) {

                for (
                    let page = 1;
                    page <= totalPages;
                    page++
                ) {

                    pagination.appendChild(
                        createPageButton(
                            page,
                            page,
                            false,
                            page === currentPage
                        )
                    );

                }

            }
            else {

                pagination.appendChild(
                    createPageButton(
                        1,
                        1,
                        false,
                        currentPage === 1
                    )
                );


                if (
                    currentPage > 4
                ) {

                    addEllipsis();

                }


                const startPage =
                    Math.max(
                        2,
                        currentPage - 1
                    );


                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentPage + 1
                    );


                for (
                    let page = startPage;
                    page <= endPage;
                    page++
                ) {

                    pagination.appendChild(
                        createPageButton(
                            page,
                            page,
                            false,
                            page === currentPage
                        )
                    );

                }


                if (
                    currentPage <
                    totalPages - 3
                ) {

                    addEllipsis();

                }


                pagination.appendChild(
                    createPageButton(
                        totalPages,
                        totalPages,
                        false,
                        currentPage === totalPages
                    )
                );

            }


            // NEXT

            pagination.appendChild(
                createPageButton(
                    "›",
                    currentPage + 1,
                    currentPage === totalPages
                )
            );

        }


        // =================================================
        // RENDER LOGS
        // =================================================

        function renderLogs() {

            const allRows =
                getRows();


            const filteredRows =
                getFilteredRows();


            const totalRows =
                filteredRows.length;


            const totalPages =
                Math.max(
                    1,
                    Math.ceil(
                        totalRows /
                        ROWS_PER_PAGE
                    )
                );


            if (
                currentPage >
                totalPages
            ) {

                currentPage =
                    totalPages;

            }


            const startIndex =
                (
                    currentPage - 1
                ) *
                ROWS_PER_PAGE;


            const endIndex =
                Math.min(
                    startIndex +
                    ROWS_PER_PAGE,
                    totalRows
                );


            const visibleRows =
                filteredRows.slice(
                    startIndex,
                    endIndex
                );


            // HIDE ALL

            allRows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );


            // SHOW CURRENT PAGE

            visibleRows.forEach(
                function (row) {

                    row.style.display =
                        "";

                }
            );


            const noLogsRow =
                document.getElementById(
                    "noLogsRow"
                );


            if (noLogsRow) {

                noLogsRow.style.display =
                    "none";

            }


            // EMPTY STATE

            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            }
            else {

                emptyState.style.display =
                    "none";

            }


            // PAGINATION

            renderPagination(
                totalRows,
                totalPages,
                startIndex,
                endIndex
            );

        }


        // =================================================
        // SEARCH
        // =================================================

        searchInput.addEventListener(
            "input",
            function () {

                currentPage =
                    1;

                renderLogs();

            }
        );


        // =================================================
        // ACTION FILTER
        // =================================================

        actionFilter.addEventListener(
            "change",
            function () {

                currentPage =
                    1;

                renderLogs();

            }
        );


        // =================================================
        // MODULE FILTER
        // =================================================

        moduleFilter.addEventListener(
            "change",
            function () {

                currentPage =
                    1;

                renderLogs();

            }
        );


        // =================================================
        // INITIAL RENDER
        // =================================================

        renderLogs();

    }
);

</script>

</body>

</html>