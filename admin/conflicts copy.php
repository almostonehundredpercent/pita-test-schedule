<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role = $_SESSION['role'] ?? '';

switch ($role) {
    case 'SUPER_ADMIN':
        $roleDisplay = 'Super Administrator';
        break;

    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    case 'INSTRUCTOR':
        $roleDisplay = 'Instructor';
        break;

    case 'STUDENT':
        $roleDisplay = 'Student';
        break;

    default:
        $roleDisplay = $role;
        break;
}

$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';

$message = '';
$messageType = '';

if (isset($_SESSION['conflict_flash_message'])) {
    $message = $_SESSION['conflict_flash_message']['message'] ?? '';
    $messageType = $_SESSION['conflict_flash_message']['type'] ?? 'success';

    unset($_SESSION['conflict_flash_message']);
}

function setConflictFlash(
    string $message,
    string $type = 'success'
): void {
    $_SESSION['conflict_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

function h($value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function conflictTypeLabel(string $type): string
{
    switch ($type) {
        case 'INSTRUCTOR':
            return 'Instructor';

        case 'ROOM':
            return 'Room';

        case 'SECTION':
            return 'Section';

        case 'TIME_OVERLAP':
            return 'Time Overlap';

        default:
            return ucwords(
                strtolower(
                    str_replace('_', ' ', $type)
                )
            );
    }
}

function conflictTypeIcon(string $type): string
{
    switch ($type) {
        case 'INSTRUCTOR':
            return 'bi-person-badge';

        case 'ROOM':
            return 'bi-door-open';

        case 'SECTION':
            return 'bi-people';

        case 'TIME_OVERLAP':
            return 'bi-clock-history';

        default:
            return 'bi-exclamation-triangle';
    }
}

function severityBadge(string $severity): string
{
    if ($severity === 'CRITICAL') {
        return '
            <span class="conflict-badge critical">
                <span class="conflict-dot"></span>
                Critical
            </span>
        ';
    }

    return '
        <span class="conflict-badge warning">
            <span class="conflict-dot"></span>
            Warning
        </span>
    ';
}

function statusBadge(string $status): string
{
    switch ($status) {
        case 'OPEN':
            return '
                <span class="conflict-badge open">
                    <span class="conflict-dot"></span>
                    Open
                </span>
            ';

        case 'RESOLVED':
            return '
                <span class="conflict-badge resolved">
                    <span class="conflict-dot"></span>
                    Resolved
                </span>
            ';

        case 'IGNORED':
            return '
                <span class="conflict-badge ignored">
                    <span class="conflict-dot"></span>
                    Ignored
                </span>
            ';

        default:
            return '
                <span class="conflict-badge">
                    <span class="conflict-dot"></span>
                    ' . h($status) . '
                </span>
            ';
    }
}

function formatTime($time): string
{
    if (!$time) {
        return '—';
    }

    $timestamp = strtotime($time);

    if ($timestamp === false) {
        return '—';
    }

    return date('g:i A', $timestamp);
}

function formatDay($day): string
{
    if (!$day) {
        return '—';
    }

    return ucwords(
        strtolower(
            str_replace('_', ' ', $day)
        )
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'resolve') {
            $id = intval($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid conflict.');
            }

            $stmt = $pdo->prepare("
                UPDATE schedule_conflicts
                SET
                    status = 'RESOLVED',
                    resolved_by = ?,
                    resolved_at = NOW()
                WHERE id = ?
            ");

            $stmt->execute([
                $_SESSION['user_id'],
                $id
            ]);

            setConflictFlash(
                'Conflict successfully marked as resolved.',
                'success'
            );

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if ($action === 'ignore') {
            $id = intval($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid conflict.');
            }

            $stmt = $pdo->prepare("
                UPDATE schedule_conflicts
                SET
                    status = 'IGNORED',
                    resolved_by = ?,
                    resolved_at = NOW()
                WHERE id = ?
            ");

            $stmt->execute([
                $_SESSION['user_id'],
                $id
            ]);

            setConflictFlash(
                'Conflict successfully ignored.',
                'success'
            );

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if ($action === 'reopen') {
            $id = intval($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid conflict.');
            }

            $stmt = $pdo->prepare("
                UPDATE schedule_conflicts
                SET
                    status = 'OPEN',
                    resolved_by = NULL,
                    resolved_at = NULL
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            setConflictFlash(
                'Conflict successfully reopened.',
                'success'
            );

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if ($action === 'delete') {
            $id = intval($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Invalid conflict.');
            }

            $stmt = $pdo->prepare("
                DELETE FROM schedule_conflicts
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            setConflictFlash(
                'Conflict successfully deleted.',
                'success'
            );

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if ($action === 'scan') {
            $changes = syncScheduleConflicts($pdo);

            if ($changes > 0) {
                setConflictFlash(
                    $changes . ' conflict record(s) synchronized.',
                    'success'
                );
            } else {
                setConflictFlash(
                    'Conflict scan completed. No changes were detected.',
                    'success'
                );
            }

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    } catch (PDOException $e) {
        setConflictFlash(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    } catch (Exception $e) {
        setConflictFlash(
            $e->getMessage(),
            'danger'
        );

        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

$searchFilter = trim($_GET['search'] ?? '');
$typeFilter = strtoupper(trim($_GET['type'] ?? 'ALL'));
$severityFilter = strtoupper(trim($_GET['severity'] ?? 'ALL'));
$statusFilter = strtoupper(trim($_GET['status'] ?? 'ALL'));

$totalConflicts = 0;
$openConflicts = 0;
$criticalConflicts = 0;
$resolvedConflicts = 0;

try {
    $stmt = adminPreparedQuery($pdo, "
        SELECT
            COUNT(*) AS total_conflicts,
            SUM(
                CASE
                    WHEN status = 'OPEN'
                    THEN 1
                    ELSE 0
                END
            ) AS open_conflicts,
            SUM(
                CASE
                    WHEN status = 'OPEN'
                    AND severity = 'CRITICAL'
                    THEN 1
                    ELSE 0
                END
            ) AS critical_conflicts,
            SUM(
                CASE
                    WHEN status = 'RESOLVED'
                    THEN 1
                    ELSE 0
                END
            ) AS resolved_conflicts
        FROM schedule_conflicts
    ");

    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalConflicts =
        (int)($stats['total_conflicts'] ?? 0);

    $openConflicts =
        (int)($stats['open_conflicts'] ?? 0);

    $criticalConflicts =
        (int)($stats['critical_conflicts'] ?? 0);

    $resolvedConflicts =
        (int)($stats['resolved_conflicts'] ?? 0);
} catch (PDOException $e) {
    $message =
        'Unable to load conflict statistics: ' .
        $e->getMessage();

    $messageType = 'danger';
}

$conflicts = [];

try {
    $sql = "
        SELECT
            sc.id,
            sc.schedule_id,
            sc.conflict_type,
            sc.severity,
            sc.description,
            sc.status,
            sc.resolved_by,
            sc.resolved_at,
            sc.created_at,
            ay.academic_year AS academic_year_name,
            sem.semester_name AS semester_name,
            sec.section_code,
            sec.section_name,
            sub.subject_code,
            sub.subject_name,
            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name != ''
                    THEN CONCAT(
                        LEFT(i.middle_name, 1),
                        '. '
                    )
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,
            r.room_code,
            r.room_name,
            ts.day_of_week,
            ts.start_time,
            ts.end_time,
            ru.fullname AS resolved_by_name
        FROM schedule_conflicts sc
        LEFT JOIN schedules s
            ON s.id = sc.schedule_id
        LEFT JOIN academic_years ay
            ON ay.id = s.academic_year_id
        LEFT JOIN semesters sem
            ON sem.id = s.semester_id
        LEFT JOIN sections sec
            ON sec.id = s.section_id
        LEFT JOIN subjects sub
            ON sub.id = s.subject_id
        LEFT JOIN instructors i
            ON i.id = s.instructor_id
        LEFT JOIN rooms r
            ON r.id = s.room_id
        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id
        LEFT JOIN users ru
            ON ru.id = sc.resolved_by
        WHERE 1 = 1
    ";

    $params = [];

    if ($searchFilter !== '') {
        $sql .= "
            AND (
                sub.subject_code LIKE :search
                OR sub.subject_name LIKE :search
                OR sec.section_code LIKE :search
                OR sec.section_name LIKE :search
                OR CONCAT(
                    i.first_name,
                    ' ',
                    i.last_name
                ) LIKE :search
                OR r.room_code LIKE :search
                OR r.room_name LIKE :search
                OR ay.academic_year LIKE :search
                OR sem.semester_name LIKE :search
                OR sc.description LIKE :search
            )
        ";

        $params[':search'] =
            '%' . $searchFilter . '%';
    }

    if (
        $typeFilter !== '' &&
        $typeFilter !== 'ALL'
    ) {
        $sql .= "
            AND sc.conflict_type = :type
        ";

        $params[':type'] = $typeFilter;
    }

    if (
        $severityFilter !== '' &&
        $severityFilter !== 'ALL'
    ) {
        $sql .= "
            AND sc.severity = :severity
        ";

        $params[':severity'] =
            $severityFilter;
    }

    if (
        $statusFilter !== '' &&
        $statusFilter !== 'ALL'
    ) {
        $sql .= "
            AND sc.status = :status
        ";

        $params[':status'] =
            $statusFilter;
    }

    $sql .= "
        ORDER BY
            CASE
                WHEN sc.status = 'OPEN'
                THEN 1
                WHEN sc.status = 'IGNORED'
                THEN 2
                ELSE 3
            END,
            sc.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $conflicts =
        $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $message =
        'Unable to load conflicts: ' .
        $e->getMessage();

    $messageType = 'danger';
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

<title>Schedule Conflicts - PITA Smart Scheduler</title>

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
    href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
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
    box-shadow: 0 2px 12px rgba(1,41,112,.08);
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
    box-shadow: 0 0 20px rgba(1,41,112,.05);
}

.sidebar-nav .nav-link {
    margin: 5px 10px;
    border-radius: 8px;
    font-weight: 600;
}

.sidebar-nav .nav-link i {
    font-size: 18px;
}

.conflict-card {
    border: 0;
    border-radius: 14px;
    box-shadow: 0 4px 18px rgba(1,41,112,.06);
}

.conflict-card .card-body {
    padding: 24px;
}

.conflict-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.conflict-toolbar-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.conflict-search {
    position: relative;
    min-width: 280px;
}

.conflict-search i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #899bbd;
}

.conflict-search input {
    padding-left: 40px;
    height: 42px;
    border-radius: 8px;
    border: 1px solid #dce4ef;
    font-size: 13px;
}

.filter-select {
    height: 42px;
    border-radius: 8px;
    border: 1px solid #dce4ef;
    font-size: 13px;
    min-width: 140px;
}

.btn-scan {
    height: 42px;
    border-radius: 8px;
    padding: 0 17px;
    font-size: 13px;
    font-weight: 600;
}

.conflict-table {
    margin-bottom: 0;
}

.conflict-table thead th {
    background: #f8faff;
    color: #6c757d;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .3px;
    border-bottom: 1px solid #e5ebf3;
    padding: 14px 12px;
    white-space: nowrap;
}

.conflict-table tbody td {
    padding: 15px 12px;
    vertical-align: middle;
    border-bottom: 1px solid #edf1f6;
    font-size: 13px;
}

.conflict-table tbody tr:hover {
    background: #fafcff;
}

.conflict-type {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 9px;
    border-radius: 6px;
    background: #eaf2ff;
    color: #0d6efd;
    font-size: 11px;
    font-weight: 700;
}

.conflict-description {
    color: #012970;
    font-weight: 600;
    line-height: 1.5;
}

.subject-code {
    display: inline-flex;
    padding: 5px 9px;
    border-radius: 6px;
    background: #eaf2ff;
    color: #0d6efd;
    font-size: 11px;
    font-weight: 700;
}

.subject-name {
    font-weight: 700;
    color: #012970;
}

.section-name {
    font-weight: 700;
    color: #012970;
}

.small-text {
    color: #6c757d;
    font-size: 11px;
    margin-top: 2px;
}

.time-text {
    font-weight: 600;
    color: #012970;
    white-space: nowrap;
}

.conflict-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.conflict-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.conflict-badge.critical {
    background: #ffe9e9;
    color: #dc3545;
}

.conflict-badge.warning {
    background: #fff3cd;
    color: #b58100;
}

.conflict-badge.open {
    background: #ffe9e9;
    color: #dc3545;
}

.conflict-badge.resolved {
    background: #e9f8f0;
    color: #198754;
}

.conflict-badge.ignored {
    background: #f1f3f5;
    color: #6c757d;
}

.conflict-actions {
    display: flex;
    gap: 5px;
}

.conflict-action-btn {
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f4f7fb;
    color: #6c757d;
}

.conflict-action-btn.view:hover {
    background: #eaf2ff;
    color: #0d6efd;
}

.conflict-action-btn.resolve:hover {
    background: #e9f8f0;
    color: #198754;
}

.conflict-action-btn.ignore:hover {
    background: #fff7df;
    color: #f6b900;
}

.conflict-action-btn.reopen:hover {
    background: #eaf2ff;
    color: #0d6efd;
}

.conflict-action-btn.delete:hover {
    background: #ffe9e9;
    color: #dc3545;
}

.conflict-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(1,41,112,.35);
    backdrop-filter: blur(2px);
    z-index: 2000;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.conflict-modal-overlay.show {
    display: flex;
}

.conflict-modal {
    width: 100%;
    max-width: 800px;
    max-height: 90vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 15px 50px rgba(1,41,112,.20);
}

.conflict-modal-header,
.conflict-modal-footer {
    padding: 20px 24px;
    border-bottom: 1px solid #edf1f6;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.conflict-modal-footer {
    border-top: 1px solid #edf1f6;
    border-bottom: 0;
    justify-content: flex-end;
    gap: 8px;
}

.conflict-modal-body {
    padding: 24px;
}

.conflict-modal-title {
    margin: 0;
    color: #012970;
    font-size: 18px;
    font-weight: 700;
}

.conflict-modal-subtitle {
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
}

.view-value {
    min-height: 42px;
    padding: 11px 13px;
    border: 1px solid #dce4ef;
    border-radius: 8px;
    background: #f8faff;
    color: #012970;
    font-size: 13px;
    font-weight: 600;
}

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
    box-shadow: 0 8px 25px rgba(0,0,0,.18);
    animation: toastSlideIn .25s ease;
}

.toast-success {
    background: #fff;
    color: #198754;
    border-left: 5px solid #198754;
}

.toast-error {
    background: #fff;
    color: #dc3545;
    border-left: 5px solid #dc3545;
}

.toast-message span {
    color: #495057;
    flex: 1;
}

@keyframes toastSlideIn {
    from {
        opacity: 0;
        transform: translateY(20px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media(max-width:767px) {
    .main {
        padding-top: 80px;
    }

    .conflict-toolbar-left {
        width: 100%;
    }

    .conflict-search {
        width: 100%;
        min-width: 0;
    }

    .filter-select {
        flex: 1;
    }

    .btn-scan {
        width: 100%;
    }

    .conflict-table-wrapper {
        overflow-x: auto;
    }

    .conflict-table {
        min-width: 1200px;
    }

    .toast-message {
        right: 15px;
        bottom: 15px;
        min-width: 0;
        width: calc(100vw - 30px);
    }
}

</style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>

<body>

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>

    <div class="d-flex align-items-center justify-content-between">

        <a
            href="dashboard.php"
            class="logo d-flex align-items-center"
        >

            <img
                src="../img/pita-optimized.png"
                alt="PITA Logo"
                width="60" height="60"
            >

            <span class="d-none d-lg-block">
                PITA - Smart Scheduler
            </span>

        </a>

        <i class="bi bi-list toggle-sidebar-btn"></i>

    </div>

</header>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">

<div class="pagetitle">

    <h1>Schedule Conflicts</h1>

    <nav>

        <ol class="breadcrumb">

            <li class="breadcrumb-item">
                <a href="dashboard.php">
                    Home
                </a>
            </li>

            <li class="breadcrumb-item">
                Scheduling
            </li>

            <li class="breadcrumb-item active">
                <a href="conflicts.php">
                    Schedule Conflicts
                </a>
            </li>

        </ol>

    </nav>

</div>

<?php if ($message !== ''): ?>

<div
    id="toastMessage"
    class="toast-message
        <?= $messageType === 'success'
            ? 'toast-success'
            : 'toast-error'
        ?>"
>

    <strong>
        <?= $messageType === 'success' ? '✓' : '!' ?>
    </strong>

    <span>
        <?= h($message) ?>
    </span>

    <button
        type="button"
        class="btn-close"
        onclick="closeToast()"
    ></button>

</div>

<?php endif; ?>

<section class="section">

<div class="row">

<div class="col-lg-3 col-md-6">

<div class="card conflict-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="
        width:45px;
        height:45px;
        background:#eaf2ff;
        color:#0d6efd;
    "
>

<i class="bi bi-exclamation-triangle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Total Conflicts
</div>

<div
    class="fw-bold"
    style="
        font-size:22px;
        color:#012970;
    "
>
    <?= $totalConflicts ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card conflict-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="
        width:45px;
        height:45px;
        background:#ffe9e9;
        color:#dc3545;
    "
>

<i class="bi bi-exclamation-circle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Open
</div>

<div
    class="fw-bold"
    style="
        font-size:22px;
        color:#dc3545;
    "
>
    <?= $openConflicts ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card conflict-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="
        width:45px;
        height:45px;
        background:#fff3cd;
        color:#b58100;
    "
>

<i class="bi bi-shield-exclamation"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Critical Open
</div>

<div
    class="fw-bold"
    style="
        font-size:22px;
        color:#b58100;
    "
>
    <?= $criticalConflicts ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card conflict-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="
        width:45px;
        height:45px;
        background:#e9f8f0;
        color:#198754;
    "
>

<i class="bi bi-check-circle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Resolved
</div>

<div
    class="fw-bold"
    style="
        font-size:22px;
        color:#198754;
    "
>
    <?= $resolvedConflicts ?>
</div>

</div>

</div>

</div>

</div>

</div>

</section>

<section class="section">

<div class="card conflict-card">

<div class="card-body">

<div class="conflict-toolbar">

<div class="conflict-toolbar-left">

<div class="conflict-search">

<i class="bi bi-search"></i>

<input
    type="text"
    id="conflictSearch"
    class="form-control"
    placeholder="Search conflicts..."
    value="<?= h($searchFilter) ?>"
>

</div>

<select
    id="typeFilter"
    class="form-select filter-select"
>

<option value="ALL">
    All Types
</option>

<option
    value="INSTRUCTOR"
    <?= $typeFilter === 'INSTRUCTOR' ? 'selected' : '' ?>
>
    Instructor
</option>

<option
    value="ROOM"
    <?= $typeFilter === 'ROOM' ? 'selected' : '' ?>
>
    Room
</option>

<option
    value="SECTION"
    <?= $typeFilter === 'SECTION' ? 'selected' : '' ?>
>
    Section
</option>

<option
    value="TIME_OVERLAP"
    <?= $typeFilter === 'TIME_OVERLAP' ? 'selected' : '' ?>
>
    Time Overlap
</option>

</select>

<select
    id="severityFilter"
    class="form-select filter-select"
>

<option value="ALL">
    All Severity
</option>

<option
    value="CRITICAL"
    <?= $severityFilter === 'CRITICAL' ? 'selected' : '' ?>
>
    Critical
</option>

<option
    value="WARNING"
    <?= $severityFilter === 'WARNING' ? 'selected' : '' ?>
>
    Warning
</option>

</select>

<select
    id="statusFilter"
    class="form-select filter-select"
>

<option value="ALL">
    All Status
</option>

<option
    value="OPEN"
    <?= $statusFilter === 'OPEN' ? 'selected' : '' ?>
>
    Open
</option>

<option
    value="RESOLVED"
    <?= $statusFilter === 'RESOLVED' ? 'selected' : '' ?>
>
    Resolved
</option>

<option
    value="IGNORED"
    <?= $statusFilter === 'IGNORED' ? 'selected' : '' ?>
>
    Ignored
</option>

</select>

</div>

<form
    method="POST"
    style="margin:0;"
>

<input
    type="hidden"
    name="action"
    value="scan"
>

<button
    type="submit"
    class="btn btn-primary btn-scan"
>

<i class="bi bi-search me-1"></i>

Scan Conflicts

</button>

</form>

</div>

<div class="conflict-table-wrapper">

<table class="table conflict-table">

<thead>

<tr>

<th>Type</th>

<th>Schedule</th>

<th>Conflict Details</th>

<th>Day / Time</th>

<th>Academic Year</th>

<th>Semester</th>

<th>Severity</th>

<th>Status</th>

<th>Actions</th>

</tr>

</thead>

<tbody id="conflictTableBody">

<?php foreach ($conflicts as $conflict): ?>

<?php

$searchText = strtolower(
    implode(' ', [
        $conflict['conflict_type'] ?? '',
        $conflict['subject_code'] ?? '',
        $conflict['subject_name'] ?? '',
        $conflict['section_code'] ?? '',
        $conflict['section_name'] ?? '',
        $conflict['instructor_name'] ?? '',
        $conflict['room_code'] ?? '',
        $conflict['room_name'] ?? '',
        $conflict['academic_year_name'] ?? '',
        $conflict['semester_name'] ?? '',
        $conflict['description'] ?? '',
        $conflict['severity'] ?? '',
        $conflict['status'] ?? ''
    ])
);

?>

<tr
    data-search="<?= h($searchText) ?>"
    data-type="<?= h($conflict['conflict_type']) ?>"
    data-severity="<?= h($conflict['severity']) ?>"
    data-status="<?= h($conflict['status']) ?>"
>

<td>

<span class="conflict-type">

<i
    class="bi <?= h(
        conflictTypeIcon(
            $conflict['conflict_type']
        )
    ) ?>"
></i>

<?= h(
    conflictTypeLabel(
        $conflict['conflict_type']
    )
) ?>

</span>

</td>

<td>

<span class="subject-code">

<?= h(
    $conflict['subject_code']
)
?>

</span>

<div class="subject-name">

<?= h(
    $conflict['subject_name']
)
?>

</div>

<div class="small-text">

Schedule #<?= intval($conflict['schedule_id']) ?>

</div>

</td>

<td>

<div class="conflict-description">

<?= h(
    $conflict['description']
) ?>

</div>

<div class="small-text">

<strong>
Section:
</strong>

<?= h(
    $conflict['section_code']
) ?>

&nbsp; | &nbsp;

<strong>
Room:
</strong>

<?= h(
    $conflict['room_code']
) ?>

&nbsp; | &nbsp;

<strong>
Instructor:
</strong>

<?= h(
    $conflict['instructor_name']
) ?>

</div>

</td>

<td>

<div class="time-text">

<?= h(
    formatDay(
        $conflict['day_of_week']
    )
) ?>

</div>

<div class="small-text">

<?= h(
    formatTime(
        $conflict['start_time']
    )
) ?>

-

<?= h(
    formatTime(
        $conflict['end_time']
    )
) ?>

</div>

</td>

<td>

<?= h(
    $conflict['academic_year_name']
) ?>

</td>

<td>

<?= h(
    $conflict['semester_name']
) ?>

</td>

<td>

<?= severityBadge(
    $conflict['severity']
) ?>

</td>

<td>

<?= statusBadge(
    $conflict['status']
) ?>

</td>

<td>

<div class="conflict-actions">

<button
    type="button"
    class="conflict-action-btn view"
    title="View"
    onclick='viewConflict(<?= json_encode(
        $conflict,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

<i class="bi bi-eye"></i>

</button>

<?php if ($conflict['status'] === 'OPEN'): ?>

<button
    type="button"
    class="conflict-action-btn resolve"
    title="Resolve"
    onclick="resolveConflict(<?= intval($conflict['id']) ?>)"
>

<i class="bi bi-check-lg"></i>

</button>

<button
    type="button"
    class="conflict-action-btn ignore"
    title="Ignore"
    onclick="ignoreConflict(<?= intval($conflict['id']) ?>)"
>

<i class="bi bi-eye-slash"></i>

</button>

<?php else: ?>

<button
    type="button"
    class="conflict-action-btn reopen"
    title="Reopen"
    onclick="reopenConflict(<?= intval($conflict['id']) ?>)"
>

<i class="bi bi-arrow-counterclockwise"></i>

</button>

<?php endif; ?>

<button
    type="button"
    class="conflict-action-btn delete"
    title="Delete"
    onclick="deleteConflict(<?= intval($conflict['id']) ?>)"
>

<i class="bi bi-trash"></i>

</button>

</div>

</td>

</tr>

<?php endforeach; ?>

<?php if (empty($conflicts)): ?>

<tr>

<td
    colspan="9"
    class="text-center text-muted py-5"
>

<i
    class="bi bi-check-circle fs-2 d-block mb-2"
></i>

No schedule conflicts found.

</td>

</tr>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

</section>

</main>

<div
    id="viewConflictOverlay"
    class="conflict-modal-overlay"
>

<div class="conflict-modal">

<div class="conflict-modal-header">

<div>

<h5 class="conflict-modal-title">
Conflict Information
</h5>

<p class="conflict-modal-subtitle">
View complete conflict details.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    onclick="closeViewConflict()"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="conflict-modal-body">

<div class="row g-3">

<div class="col-md-6">

<label class="form-label">
Conflict Type
</label>

<div
    class="view-value"
    id="viewConflictType"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Severity
</label>

<div
    class="view-value"
    id="viewConflictSeverity"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Subject
</label>

<div
    class="view-value"
    id="viewConflictSubject"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Schedule ID
</label>

<div
    class="view-value"
    id="viewConflictSchedule"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Section
</label>

<div
    class="view-value"
    id="viewConflictSection"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Instructor
</label>

<div
    class="view-value"
    id="viewConflictInstructor"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Room
</label>

<div
    class="view-value"
    id="viewConflictRoom"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Day / Time
</label>

<div
    class="view-value"
    id="viewConflictTime"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Academic Year
</label>

<div
    class="view-value"
    id="viewConflictAcademicYear"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Semester
</label>

<div
    class="view-value"
    id="viewConflictSemester"
>
—
</div>

</div>

<div class="col-md-12">

<label class="form-label">
Description
</label>

<div
    class="view-value"
    id="viewConflictDescription"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Status
</label>

<div
    class="view-value"
    id="viewConflictStatus"
>
—
</div>

</div>

<div class="col-md-6">

<label class="form-label">
Resolved By
</label>

<div
    class="view-value"
    id="viewResolvedBy"
>
—
</div>

</div>

</div>

</div>

<div class="conflict-modal-footer">

<button
    type="button"
    class="btn btn-light"
    onclick="closeViewConflict()"
>
Close
</button>

</div>

</div>

</div>

<div
    id="deleteConflictOverlay"
    class="conflict-modal-overlay"
>

<div
    class="conflict-modal"
    style="max-width:500px;"
>

<div class="conflict-modal-header">

<div>

<h5 class="conflict-modal-title">
Delete Conflict
</h5>

<p class="conflict-modal-subtitle">
Confirm conflict deletion.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    onclick="closeDeleteConflict()"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="conflict-modal-body">

<div class="d-flex gap-3">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="
        width:50px;
        height:50px;
        min-width:50px;
        background:#ffe9e9;
        color:#dc3545;
    "
>

<i class="bi bi-exclamation-triangle"></i>

</div>

<div>

<h5
    style="
        color:#012970;
        font-size:16px;
        font-weight:700;
    "
>
Delete this conflict?
</h5>

<p
    class="text-muted"
    style="font-size:13px;"
>
This conflict record will be permanently removed.
</p>

<div
    id="deleteConflictName"
    style="
        font-weight:700;
        color:#012970;
    "
>
—
</div>

</div>

</div>

</div>

<div class="conflict-modal-footer">

<button
    type="button"
    class="btn btn-light"
    onclick="closeDeleteConflict()"
>
Cancel
</button>

<button
    type="button"
    class="btn btn-danger"
    onclick="confirmDeleteConflict()"
>

<i class="bi bi-trash me-1"></i>

Delete

</button>

</div>

</div>

</div>

<footer id="footer" class="footer">

<div class="copyright">

<strong>
Smart Class Scheduling and Conflict Detection System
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

<script
    src="../bootstrap/js/bootstrap.bundle.min.js"
></script>

<script
    src="../assets/vendor/simple-datatables/simple-datatables.js"
></script>

<script
    src="../js/main.min.js"
></script>

<script>

let conflictToDelete = 0;

function closeToast()
{
    const toast =
        document.getElementById('toastMessage');

    if (toast) {
        toast.remove();
    }
}

function viewConflict(conflict)
{
    document.getElementById(
        'viewConflictType'
    ).textContent =
        conflict.conflict_type
            ? conflict.conflict_type.replaceAll('_', ' ')
            : '—';

    document.getElementById(
        'viewConflictSeverity'
    ).textContent =
        conflict.severity || '—';

    document.getElementById(
        'viewConflictSubject'
    ).textContent =
        (
            conflict.subject_code || ''
        ) +
        (
            conflict.subject_name
                ? ' - ' + conflict.subject_name
                : ''
        );

    document.getElementById(
        'viewConflictSchedule'
    ).textContent =
        conflict.schedule_id
            ? 'Schedule #' + conflict.schedule_id
            : '—';

    document.getElementById(
        'viewConflictSection'
    ).textContent =
        (
            conflict.section_code || ''
        ) +
        (
            conflict.section_name
                ? ' - ' + conflict.section_name
                : ''
        );

    document.getElementById(
        'viewConflictInstructor'
    ).textContent =
        conflict.instructor_name || '—';

    document.getElementById(
        'viewConflictRoom'
    ).textContent =
        (
            conflict.room_code || ''
        ) +
        (
            conflict.room_name
                ? ' - ' + conflict.room_name
                : ''
        );

    document.getElementById(
        'viewConflictTime'
    ).textContent =
        (
            conflict.day_of_week || '—'
        ) +
        ' | ' +
        formatTime(conflict.start_time) +
        ' - ' +
        formatTime(conflict.end_time);

    document.getElementById(
        'viewConflictAcademicYear'
    ).textContent =
        conflict.academic_year_name || '—';

    document.getElementById(
        'viewConflictSemester'
    ).textContent =
        conflict.semester_name || '—';

    document.getElementById(
        'viewConflictDescription'
    ).textContent =
        conflict.description || '—';

    document.getElementById(
        'viewConflictStatus'
    ).textContent =
        conflict.status || '—';

    document.getElementById(
        'viewResolvedBy'
    ).textContent =
        conflict.resolved_by_name || '—';

    document.getElementById(
        'viewConflictOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

function closeViewConflict()
{
    document.getElementById(
        'viewConflictOverlay'
    ).classList.remove('show');

    document.body.style.overflow = '';
}

function submitConflictAction(action, id)
{
    const form =
        document.createElement('form');

    form.method = 'POST';

    form.innerHTML = `
        <input
            type="hidden"
            name="action"
            value="${action}"
        >

        <input
            type="hidden"
            name="id"
            value="${id}"
        >
    `;

    document.body.appendChild(form);

    form.submit();
}

function resolveConflict(id)
{
    submitConflictAction('resolve', id);
}

function ignoreConflict(id)
{
    submitConflictAction('ignore', id);
}

function reopenConflict(id)
{
    submitConflictAction('reopen', id);
}

function deleteConflict(id)
{
    conflictToDelete = id;

    const button =
        document.querySelector(
            'button[onclick="deleteConflict(' +
            id +
            ')"]'
        );

    const row =
        button
            ? button.closest('tr')
            : null;

    if (row) {
        const subject =
            row
                .querySelector('.subject-name')
                ?.textContent
                .trim();

        document.getElementById(
            'deleteConflictName'
        ).textContent =
            subject
                ? subject + ' - Conflict'
                : 'Schedule Conflict';
    }

    document.getElementById(
        'deleteConflictOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

function closeDeleteConflict()
{
    conflictToDelete = 0;

    document.getElementById(
        'deleteConflictOverlay'
    ).classList.remove('show');

    document.body.style.overflow = '';
}

function confirmDeleteConflict()
{
    if (!conflictToDelete) {
        return;
    }

    submitConflictAction(
        'delete',
        conflictToDelete
    );
}

function formatTime(time)
{
    if (!time) {
        return '—';
    }

    const parts = time.split(':');

    let hour = parseInt(parts[0], 10);

    const minute = parts[1];

    const ampm =
        hour >= 12
            ? 'PM'
            : 'AM';

    hour = hour % 12 || 12;

    return (
        hour +
        ':' +
        minute +
        ' ' +
        ampm
    );
}

document.addEventListener(
    'DOMContentLoaded',
    function () {

        const search =
            document.getElementById(
                'conflictSearch'
            );

        const type =
            document.getElementById(
                'typeFilter'
            );

        const severity =
            document.getElementById(
                'severityFilter'
            );

        const status =
            document.getElementById(
                'statusFilter'
            );

        const rows =
            document.querySelectorAll(
                '#conflictTableBody tr[data-search]'
            );

        function filterConflicts()
        {
            const keyword =
                search.value
                    .toLowerCase()
                    .trim();

            const selectedType =
                type.value;

            const selectedSeverity =
                severity.value;

            const selectedStatus =
                status.value;

            rows.forEach(
                function (row) {

                    const text =
                        row.dataset.search || '';

                    const rowType =
                        row.dataset.type || '';

                    const rowSeverity =
                        row.dataset.severity || '';

                    const rowStatus =
                        row.dataset.status || '';

                    const matchesSearch =
                        !keyword ||
                        text.includes(keyword);

                    const matchesType =
                        selectedType === 'ALL' ||
                        rowType === selectedType;

                    const matchesSeverity =
                        selectedSeverity === 'ALL' ||
                        rowSeverity === selectedSeverity;

                    const matchesStatus =
                        selectedStatus === 'ALL' ||
                        rowStatus === selectedStatus;

                    row.style.display =
                        matchesSearch &&
                        matchesType &&
                        matchesSeverity &&
                        matchesStatus
                            ? ''
                            : 'none';
                }
            );
        }

        search.addEventListener(
            'input',
            filterConflicts
        );

        type.addEventListener(
            'change',
            filterConflicts
        );

        severity.addEventListener(
            'change',
            filterConflicts
        );

        status.addEventListener(
            'change',
            filterConflicts
        );

        const toast =
            document.getElementById(
                'toastMessage'
            );

        if (toast) {
            setTimeout(
                closeToast,
                4000
            );
        }

        document
            .getElementById(
                'viewConflictOverlay'
            )
            .addEventListener(
                'click',
                function (e) {
                    if (e.target === this) {
                        closeViewConflict();
                    }
                }
            );

        document
            .getElementById(
                'deleteConflictOverlay'
            )
            .addEventListener(
                'click',
                function (e) {
                    if (e.target === this) {
                        closeDeleteConflict();
                    }
                }
            );

        document.addEventListener(
            'keydown',
            function (e) {

                if (e.key !== 'Escape') {
                    return;
                }

                closeViewConflict();

                closeDeleteConflict();
            }
        );

    }
);

</script>

</body>

</html>