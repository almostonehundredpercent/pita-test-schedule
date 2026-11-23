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
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}

$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;

require_once __DIR__ . '/../config/database.php';

$message = '';
$messageType = '';

if (isset($_SESSION['schedule_history_flash_message'])) {
    $message = $_SESSION['schedule_history_flash_message']['message'] ?? '';
    $messageType = $_SESSION['schedule_history_flash_message']['type'] ?? 'success';
    unset($_SESSION['schedule_history_flash_message']);
}

$history = [];

try {
    $stmt = adminPreparedQuery($pdo, "
        SELECT
            sh.id,
            sh.schedule_id,
            sh.action,
            sh.changed_by,
            sh.old_data,
            sh.new_data,
            sh.created_at,

            u.username,
            u.fullname,

            ay.academic_year,
            sem.semester_name,
            sec.section_name,
            sec.section_code,
            sub.subject_code,
            sub.subject_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name != ''
                    THEN CONCAT(LEFT(i.middle_name, 1), '. ')
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,
            r.room_name,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedule_history sh

        LEFT JOIN users u
            ON u.id = sh.changed_by

        LEFT JOIN schedules s
            ON s.id = sh.schedule_id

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

        ORDER BY sh.id DESC
    ");

    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $message = 'Unable to load schedule history: ' . $e->getMessage();
    $messageType = 'danger';
}

$totalHistory = count($history);
$createdHistory = 0;
$updatedHistory = 0;
$checkedHistory = 0;
$reviewedHistory = 0;

foreach ($history as $item) {
    switch (strtoupper($item['action'] ?? '')) {
        case 'CREATED':
            $createdHistory++;
            break;
        case 'UPDATED':
            $updatedHistory++;
            break;
        case 'CHECKED':
            $checkedHistory++;
            break;
        case 'REVIEWED':
            $reviewedHistory++;
            break;
    }
}

function historyFormatTime(?string $time): string
{
    if (!$time) {
        return '—';
    }

    return date('g:i A', strtotime($time));
}

function historyFormatDateTime(?string $dateTime): string
{
    if (!$dateTime) {
        return '—';
    }

    return date('M d, Y g:i A', strtotime($dateTime));
}

function historyActionClass(string $action): string
{
    switch (strtoupper($action)) {
        case 'CREATED':
            return 'created';
        case 'UPDATED':
            return 'updated';
        case 'CHECKED':
            return 'checked';
        case 'REVIEWED':
            return 'reviewed';
        default:
            return 'default';
    }
}

function historyActionText(string $action): string
{
    return ucwords(strtolower(str_replace('_', ' ', $action)));
}

function decodeHistoryData(?string $data): ?array
{
    if (!$data) {
        return null;
    }

    $decoded = json_decode($data, true);

    return is_array($decoded) ? $decoded : null;
}

function historyDisplayValue($value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    return (string)$value;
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
    Schedule History - PITA Smart Scheduler
</title>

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
    href="https://fonts.googleapis.com/css?family=Open+Sans:400,500,600,700|Nunito:400,500,600,700|Poppins:400,500,600,700&amp;display=swap"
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
    background:#f6f9ff;
}

.main {
    padding-top:90px;
}

.pagetitle h1 {
    font-weight:700;
    color:#012970;
}

.header {
    box-shadow:0 2px 12px rgba(1,41,112,.08);
}

.header .logo img {
    max-height:38px;
    margin-right:8px;
}

.header .logo span {
    font-size:18px;
    font-weight:700;
    color:#012970;
}

.sidebar {
    box-shadow:0 0 20px rgba(1,41,112,.05);
}

.sidebar-nav .nav-link {
    margin:5px 10px;
    border-radius:8px;
    font-weight:600;
}

.sidebar-nav .nav-link i {
    font-size:18px;
}

.history-card {
    border:0;
    border-radius:14px;
    box-shadow:0 4px 18px rgba(1,41,112,.06);
}

.history-card .card-body {
    padding:24px;
}

.history-toolbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    flex-wrap:wrap;
    margin-bottom:22px;
}

.history-toolbar-left {
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
}

.history-search {
    position:relative;
    min-width:280px;
}

.history-search i {
    position:absolute;
    left:13px;
    top:50%;
    transform:translateY(-50%);
    color:#899bbd;
}

.history-search input {
    padding-left:40px;
    height:42px;
    border-radius:8px;
    border:1px solid #dce4ef;
    font-size:13px;
}

.filter-select {
    height:42px;
    border-radius:8px;
    border:1px solid #dce4ef;
    font-size:13px;
    min-width:150px;
}

.history-table {
    margin-bottom:0;
}

.history-table thead th {
    background:#f8faff;
    color:#6c757d;
    font-size:11px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.3px;
    border-bottom:1px solid #e5ebf3;
    padding:14px 12px;
    white-space:nowrap;
}

.history-table tbody td {
    padding:15px 12px;
    vertical-align:middle;
    border-bottom:1px solid #edf1f6;
    font-size:13px;
}

.history-table tbody tr:hover {
    background:#fafcff;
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

.subject-code {
    display:inline-flex;
    padding:5px 9px;
    border-radius:6px;
    background:#eaf2ff;
    color:#0d6efd;
    font-size:11px;
    font-weight:700;
}

.subject-name,
.section-name {
    font-weight:700;
    color:#012970;
}

.small-text {
    color:#6c757d;
    font-size:11px;
    margin-top:2px;
}

.time-text {
    font-weight:600;
    color:#012970;
    white-space:nowrap;
}

.history-action {
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:5px 9px;
    border-radius:20px;
    font-size:11px;
    font-weight:700;
}

.history-action-dot {
    width:6px;
    height:6px;
    border-radius:50%;
    background:currentColor;
}

.history-action.created {
    background:#e9f8f0;
    color:#198754;
}

.history-action.updated {
    background:#fff3cd;
    color:#b58100;
}

.history-action.checked {
    background:#eaf2ff;
    color:#0d6efd;
}

.history-action.reviewed {
    background:#f0eaff;
    color:#6f42c1;
}

.history-action.default {
    background:#f1f3f5;
    color:#6c757d;
}

.history-user {
    font-weight:700;
    color:#012970;
}

.history-date {
    white-space:nowrap;
    color:#495057;
    font-size:12px;
}

.history-actions {
    display:flex;
    gap:5px;
}

.history-action-btn {
    width:34px;
    height:34px;
    border:0;
    border-radius:7px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:#f4f7fb;
    color:#6c757d;
}

.history-action-btn.view:hover {
    background:#eaf2ff;
    color:#0d6efd;
}

.history-modal-overlay {
    position:fixed;
    inset:0;
    background:rgba(1,41,112,.35);
    backdrop-filter:blur(2px);
    z-index:2000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:20px;
}

.history-modal-overlay.show {
    display:flex;
}

.history-modal {
    width:100%;
    max-width:850px;
    max-height:90vh;
    overflow-y:auto;
    background:#fff;
    border-radius:14px;
    box-shadow:0 15px 50px rgba(1,41,112,.20);
}

.history-modal-header,
.history-modal-footer {
    padding:20px 24px;
    border-bottom:1px solid #edf1f6;
    display:flex;
    align-items:center;
    justify-content:space-between;
}

.history-modal-footer {
    border-top:1px solid #edf1f6;
    border-bottom:0;
    justify-content:flex-end;
    gap:8px;
}

.history-modal-body {
    padding:24px;
}

.history-modal-title {
    margin:0;
    color:#012970;
    font-size:18px;
    font-weight:700;
}

.history-modal-subtitle {
    margin:3px 0 0;
    color:#899bbd;
    font-size:11px;
}

.history-modal .form-label {
    margin-bottom:6px;
    color:#495057;
    font-size:12px;
    font-weight:600;
}

.history-value {
    min-height:42px;
    padding:11px 13px;
    border:1px solid #dce4ef;
    border-radius:8px;
    background:#f8faff;
    color:#012970;
    font-size:13px;
    font-weight:600;
}

.history-change-box {
    border:1px solid #dce4ef;
    border-radius:8px;
    background:#f8faff;
    overflow:hidden;
}

.history-change-header {
    padding:11px 13px;
    background:#eef4ff;
    color:#012970;
    font-size:12px;
    font-weight:700;
    border-bottom:1px solid #dce4ef;
}

.history-change-body {
    padding:14px;
}

.history-old {
    color:#dc3545;
}

.history-new {
    color:#198754;
}

.history-json {
    margin:0;
    padding:14px;
    max-height:280px;
    overflow:auto;
    background:#f8faff;
    border:1px solid #dce4ef;
    border-radius:8px;
    font-family:inherit;
    font-size:13px;
    line-height:1.55;
    color:#495057;
    white-space:pre-wrap;
    word-break:break-word;
}

.toast-message {
    position:fixed;
    right:25px;
    bottom:25px;
    min-width:320px;
    max-width:450px;
    padding:16px 18px;
    border-radius:10px;
    display:flex;
    align-items:center;
    gap:12px;
    z-index:99999;
    box-shadow:0 8px 25px rgba(0,0,0,.18);
}

.toast-success {
    background:#fff;
    color:#198754;
    border-left:5px solid #198754;
}

.toast-error {
    background:#fff;
    color:#dc3545;
    border-left:5px solid #dc3545;
}

@media(max-width:767px) {

    .main {
        padding-top:80px;
    }

    .history-toolbar-left {
        width:100%;
    }

    .history-search {
        width:100%;
        min-width:0;
    }

    .filter-select {
        flex:1;
    }

    .history-table-wrapper {
        overflow-x:auto;
    }

    .history-table {
        min-width:1250px;
    }
}

</style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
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

<h1>Schedule History</h1>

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

<a href="schedule-history.php">
    Schedule History
</a>

</li>

</ol>

</nav>

</div>

<?php if ($message !== ''): ?>

<div
    id="toastMessage"
    class="toast-message <?= $messageType === 'success' ? 'toast-success' : 'toast-error' ?>"
>

<strong>
    <?= $messageType === 'success' ? '✓' : '!' ?>
</strong>

<span>
    <?= htmlspecialchars($message) ?>
</span>

<button
type="button"
class="btn-close"
onclick="closeToast()"

> </button>

</div>

<?php endif; ?>

<section class="section">

<div class="row">

<div class="col-lg-3 col-md-6">

<div class="card history-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#eaf2ff;color:#0d6efd;"
>

<i class="bi bi-clock-history"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Total History
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#012970;"
>
    <?= $totalHistory ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card history-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#e9f8f0;color:#198754;"
>

<i class="bi bi-plus-circle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Created
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#198754;"
>
    <?= $createdHistory ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card history-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#fff3cd;color:#b58100;"
>

<i class="bi bi-pencil-square"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Updated
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#b58100;"
>
    <?= $updatedHistory ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card history-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#f0eaff;color:#6f42c1;"
>

<i class="bi bi-check2-circle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Reviewed
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#6f42c1;"
>
    <?= $reviewedHistory ?>
</div>

</div>

</div>

</div>

</div>

</div>

</section>

<section class="section">

<div class="card history-card">

<div class="card-body">

<div class="history-toolbar">

<div class="history-toolbar-left">

<div class="history-search">

<i class="bi bi-search"></i>

<input
type="text"
id="historySearch"
class="form-control"
placeholder="Search history..."

>

</div>

<select
id="actionFilter"
class="form-select filter-select"

>

<option value="ALL">
    All Actions
</option>

<option value="CREATED">
    Created
</option>

<option value="UPDATED">
    Updated
</option>

<option value="CHECKED">
    Checked
</option>

<option value="REVIEWED">
    Reviewed
</option>

</select>

</div>

</div>

<div class="history-table-wrapper">

<table class="table history-table">

<thead>

<tr>

<th>Action</th>

<th>Schedule</th>

<th>Section</th>

<th>Instructor</th>

<th>Room</th>

<th>Day / Time</th>

<th>Academic Year</th>

<th>Semester</th>

<th>Changed By</th>

<th>Date / Time</th>

<th>Details</th>

</tr>

</thead>

<tbody id="historyTableBody">

<?php foreach ($history as $index => $item): ?>

<?php

$action = strtoupper($item['action'] ?? '');

$actionClass = historyActionClass($action);

$actionText = historyActionText($action);

$subjectCode = $item['subject_code'] ?? '—';
$subjectName = $item['subject_name'] ?? '—';

$sectionCode = $item['section_code'] ?? '—';
$sectionName = $item['section_name'] ?? '—';

$instructorName = $item['instructor_name'] ?? '—';

$roomCode = $item['room_code'] ?? '—';
$roomName = $item['room_name'] ?? '—';

$day = $item['day_of_week'] ?? '—';

$time = historyFormatTime($item['start_time'] ?? null)
    . ' - '
    . historyFormatTime($item['end_time'] ?? null);

$academicYear = $item['academic_year'] ?? '—';
$semester = $item['semester_name'] ?? '—';

$changedBy = $item['fullname']
    ?? $item['username']
    ?? 'System';

$dateTime = historyFormatDateTime($item['created_at'] ?? null);

$oldData = decodeHistoryData($item['old_data'] ?? null);
$newData = decodeHistoryData($item['new_data'] ?? null);

$searchText = strtolower(
    implode(' ', [
        $action,
        $subjectCode,
        $subjectName,
        $sectionCode,
        $sectionName,
        $instructorName,
        $roomCode,
        $roomName,
        $day,
        $academicYear,
        $semester,
        $changedBy,
        $dateTime,
        (string)$item['schedule_id']
    ])
);

$historyPayload = [
    'id' => $item['id'],
    'schedule_id' => $item['schedule_id'],
    'action' => $actionText,
    'subject_code' => $subjectCode,
    'subject_name' => $subjectName,
    'section_code' => $sectionCode,
    'section_name' => $sectionName,
    'instructor_name' => $instructorName,
    'room_code' => $roomCode,
    'room_name' => $roomName,
    'day_of_week' => $day,
    'start_time' => $item['start_time'] ?? '',
    'end_time' => $item['end_time'] ?? '',
    'academic_year' => $academicYear,
    'semester_name' => $semester,
    'changed_by' => $changedBy,
    'created_at' => $dateTime,
    'old_data' => $oldData,
    'new_data' => $newData
];

?>

<tr
    data-action="<?= htmlspecialchars($action) ?>"
    data-search="<?= htmlspecialchars($searchText) ?>"
>

<td>

<span class="history-action <?= htmlspecialchars($actionClass) ?>">

<span class="history-action-dot"></span>

<?= htmlspecialchars($actionText) ?>

</span>

</td>

<td>

<span class="subject-code">
    <?= htmlspecialchars($subjectCode) ?>
</span>

<div class="subject-name">
    <?= htmlspecialchars($subjectName) ?>
</div>

<div class="small-text">
    Schedule #<?= intval($item['schedule_id']) ?>
</div>

</td>

<td>

<div class="section-name">
    <?= htmlspecialchars($sectionCode) ?>
</div>

<div class="small-text">
    <?= htmlspecialchars($sectionName) ?>
</div>

</td>

<td>

<?= htmlspecialchars($instructorName) ?>

</td>

<td>

<strong>
    <?= htmlspecialchars($roomCode) ?>
</strong>

<div class="small-text">
    <?= htmlspecialchars($roomName) ?>
</div>

</td>

<td>

<div class="time-text">
    <?= htmlspecialchars($day) ?>
</div>

<div class="small-text">
    <?= htmlspecialchars($time) ?>
</div>

</td>

<td>

<?= htmlspecialchars($academicYear) ?>

</td>

<td>

<?= htmlspecialchars($semester) ?>

</td>

<td>

<div class="history-user">
    <?= htmlspecialchars($changedBy) ?>
</div>

<?php if (!empty($item['username'])): ?>

<div class="small-text">
    @<?= htmlspecialchars($item['username']) ?>
</div>

<?php endif; ?>

</td>

<td>

<div class="history-date">
    <?= htmlspecialchars($dateTime) ?>
</div>

</td>

<td>

<div class="history-actions">

<button
type="button"
class="history-action-btn view"
title="View Details"
onclick='viewHistory(<?= json_encode(
     $historyPayload,
     JSON_HEX_TAG |
     JSON_HEX_APOS |
     JSON_HEX_QUOT |
     JSON_HEX_AMP
 ) ?>)'

>

<i class="bi bi-eye"></i>

</button>

</div>

</td>

</tr>

<?php endforeach; ?>

<?php if (empty($history)): ?>

<tr>

<td
    colspan="11"
    class="text-center text-muted py-5"
>

<i class="bi bi-clock-history fs-2 d-block mb-2"></i>

No schedule history has been recorded yet.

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
    id="historyModalOverlay"
    class="history-modal-overlay"
>

<div class="history-modal">

<div class="history-modal-header">

<div>

<h5 class="history-modal-title">
    Schedule History Details
</h5>

<p class="history-modal-subtitle">
    View the recorded schedule change information.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closeUserModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="history-modal-body">

<div class="row g-3">

<div class="col-md-6">

<label class="form-label">
    Action
</label>

<div
    class="history-value"
    id="historyAction"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Schedule ID
</label>

<div
    class="history-value"
    id="historyScheduleId"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Subject
</label>

<div
    class="history-value"
    id="historySubject"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Section
</label>

<div
    class="history-value"
    id="historySection"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Instructor
</label>

<div
    class="history-value"
    id="historyInstructor"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Room
</label>

<div
    class="history-value"
    id="historyRoom"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Day / Time
</label>

<div
    class="history-value"
    id="historyTime"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Academic Year
</label>

<div
    class="history-value"
    id="historyAcademicYear"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Semester
</label>

<div
    class="history-value"
    id="historySemester"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Changed By
</label>

<div
    class="history-value"
    id="historyChangedBy"
>
    —
</div>

</div>

<div class="col-12">

<label class="form-label">
    Date / Time
</label>

<div
    class="history-value"
    id="historyCreatedAt"
>
    —
</div>

</div>

<div
    class="col-12"
    id="historyChangesSection"
>

<label class="form-label">
    Recorded Data
</label>

<div class="history-change-box">

<div class="history-change-header">
    Previous Data
</div>

<div class="history-change-body">

<pre
    class="history-json history-old"
    id="historyOldData"
>—</pre>

</div>

</div>

<div
    class="history-change-box mt-3"
>

<div class="history-change-header">
    New Data
</div>

<div class="history-change-body">

<pre
    class="history-json history-new"
    id="historyNewData"
>—</pre>

</div>

</div>

</div>

</div>

</div>

<div class="history-modal-footer">

<button
type="button"
class="btn btn-light"
onclick="closeHistoryModal()"

>

Close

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

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../js/main.min.js?v=2"></script>

<script>

function closeToast()
{
    const toast = document.getElementById('toastMessage');

    if (toast) {
        toast.remove();
    }
}

function formatHistoryTime(time)
{
    if (!time) {
        return '—';
    }

    const parts = time.split(':');

    let hour = parseInt(parts[0], 10);

    const minute = parts[1];

    const ampm = hour >= 12 ? 'PM' : 'AM';

    hour = hour % 12 || 12;

    return hour + ':' + minute + ' ' + ampm;
}

function formatHistoryJson(data)
{
    if (!data) {
        return 'No data recorded.';
    }

    if (typeof data !== 'object') {
        return String(data);
    }

    const entries = Object.entries(data);
    if (entries.length === 0) {
        return 'No changes recorded.';
    }

    return entries.map(function ([key, value]) {
        const label = key
            .replace(/[_-]+/g, ' ')
            .replace(/\b[a-z]/g, function (letter) {
                return letter.toUpperCase();
            });

        let displayValue;
        if (value === null || value === '') {
            displayValue = '—';
        } else if (typeof value === 'object') {
            displayValue = JSON.stringify(value);
        } else {
            displayValue = String(value);
            if (/(^|_)status$/i.test(key)) {
                displayValue = displayValue
                    .toLowerCase()
                    .replace(/[_-]+/g, ' ')
                    .replace(/\b[a-z]/g, function (letter) {
                        return letter.toUpperCase();
                    });
            }
        }

        return label + ': ' + displayValue;
    }).join('\n');
}

function viewHistory(history)
{
    document.getElementById('historyAction').textContent =
        history.action || '—';

    document.getElementById('historyScheduleId').textContent =
        history.schedule_id
            ? 'Schedule #' + history.schedule_id
            : '—';

    document.getElementById('historySubject').textContent =
        (history.subject_code || '—') +
        ' - ' +
        (history.subject_name || '—');

    document.getElementById('historySection').textContent =
        (history.section_code || '—') +
        ' - ' +
        (history.section_name || '—');

    document.getElementById('historyInstructor').textContent =
        history.instructor_name || '—';

    document.getElementById('historyRoom').textContent =
        (history.room_code || '—') +
        ' - ' +
        (history.room_name || '—');

    document.getElementById('historyTime').textContent =
        (history.day_of_week || '—') +
        ' | ' +
        formatHistoryTime(history.start_time) +
        ' - ' +
        formatHistoryTime(history.end_time);

    document.getElementById('historyAcademicYear').textContent =
        history.academic_year || '—';

    document.getElementById('historySemester').textContent =
        history.semester_name || '—';

    document.getElementById('historyChangedBy').textContent =
        history.changed_by || '—';

    document.getElementById('historyCreatedAt').textContent =
        history.created_at || '—';

    document.getElementById('historyOldData').textContent =
        formatHistoryJson(history.old_data);

    document.getElementById('historyNewData').textContent =
        formatHistoryJson(history.new_data);

    document
        .getElementById('historyModalOverlay')
        .classList.add('show');

    document.body.style.overflow = 'hidden';
}

function closeHistoryModal()
{
    document
        .getElementById('historyModalOverlay')
        .classList.remove('show');

    document.body.style.overflow = '';
}

document.addEventListener(
    'DOMContentLoaded',
    function () {

        const search =
            document.getElementById('historySearch');

        const action =
            document.getElementById('actionFilter');

        const rows =
            document.querySelectorAll(
                '#historyTableBody tr'
            );

        function filterHistory()
        {
            const keyword =
                search.value
                    .toLowerCase()
                    .trim();

            const selectedAction =
                action.value;

            rows.forEach(function (row) {

                const text =
                    row.dataset.search || '';

                const rowAction =
                    row.dataset.action || '';

                const matchesSearch =
                    !keyword ||
                    text.includes(keyword);

                const matchesAction =
                    selectedAction === 'ALL' ||
                    rowAction === selectedAction;

                row.style.display =
                    matchesSearch &&
                    matchesAction
                        ? ''
                        : 'none';
            });
        }

        search.addEventListener(
            'input',
            filterHistory
        );

        action.addEventListener(
            'change',
            filterHistory
        );

        const toast =
            document.getElementById('toastMessage');

        if (toast) {
            setTimeout(
                closeToast,
                4000
            );
        }

        document
            .getElementById('historyModalOverlay')
            .addEventListener(
                'click',
                function (e) {

                    if (e.target === this) {
                        closeHistoryModal();
                    }

                }
            );

        document.addEventListener(
            'keydown',
            function (e) {

                if (e.key !== 'Escape') {
                    return;
                }

                closeHistoryModal();

            }
        );

    }
);

</script>

</body>

</html>
