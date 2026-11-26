<?php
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
require_once __DIR__ . '/schedule_conflict_helper.php';

$message = '';
$messageType = '';

if (isset($_SESSION['conflict_flash_message'])) {
    $message =
        $_SESSION['conflict_flash_message']['message']
        ?? '';

    $messageType =
        $_SESSION['conflict_flash_message']['type']
        ?? 'success';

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

function conflictTypeLabel(
    string $type
): string {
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
                    str_replace(
                        '_',
                        ' ',
                        $type
                    )
                )
            );
    }
}

function conflictTypeIcon(
    string $type
): string {
    switch ($type) {
        case 'INSTRUCTOR':
            return 'bi-person-badge';

        case 'ROOM':
            return 'bi-door-open';

        case 'SECTION':
            return 'bi-people';

        case 'TIME_OVERLAP':
            return 'bi-clock';

        default:
            return 'bi-exclamation-triangle';
    }
}

function severityBadge(
    string $severity
): string {
    $severity = strtoupper($severity);

    if ($severity === 'CRITICAL') {
        return '<span class="severity-badge critical">Critical</span>';
    }

    return '<span class="severity-badge warning">Warning</span>';
}

function statusBadge(
    string $status
): string {
    switch (strtoupper($status)) {
        case 'OPEN':
            return '<span class="conflict-status open">Open</span>';

        case 'RESOLVED':
            return '<span class="conflict-status resolved">Resolved</span>';

        case 'IGNORED':
            return '<span class="conflict-status ignored">Ignored</span>';

        default:
            return '<span class="conflict-status">' .
                h($status) .
                '</span>';
    }
}

function formatTime(
    ?string $time
): string {
    return scheduleConflictFormatTime($time);
}

function formatDay(
    ?string $day
): string {
    return scheduleConflictFormatDay($day);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = intval($_POST['id'] ?? 0);

    try {
        if (
            in_array(
                $action,
                [
                    'resolve',
                    'ignore',
                    'reopen',
                    'delete'
                ],
                true
            )
            &&
            $id <= 0
        ) {
            throw new Exception(
                'Invalid conflict.'
            );
        }

        if ($action === 'resolve') {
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
                'Conflict marked as resolved.',
                'success'
            );
        }

        if ($action === 'ignore') {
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
                'Conflict has been ignored.',
                'success'
            );
        }

        if ($action === 'reopen') {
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
                'Conflict has been reopened.',
                'success'
            );
        }

        if ($action === 'delete') {
            $stmt = $pdo->prepare("
                DELETE FROM schedule_conflicts
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            setConflictFlash(
                'Conflict record deleted.',
                'success'
            );
        }

        if ($action === 'scan') {
            $changes =
                syncScheduleConflicts($pdo);

            if ($changes > 0) {
                setConflictFlash(
                    $changes .
                    ' conflict record(s) synchronized.',
                    'success'
                );
            } else {
                setConflictFlash(
                    'Conflict scan completed. No changes were detected.',
                    'success'
                );
            }
        }

        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;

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

$scanVersion = (string)(getenv('RENDER_GIT_COMMIT') ?: 'local');
if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && ($_SESSION['conflicts_scanned_commit'] ?? '') !== $scanVersion
) {
    try {
        syncScheduleConflicts($pdo);
        $_SESSION['conflicts_scanned_commit'] = $scanVersion;
    } catch (Throwable $e) {
        $message = 'Unable to check current schedule conflicts: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

try {
    $statsStmt = $pdo->query("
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
            ) AS critical_open,
            SUM(
                CASE
                    WHEN status = 'RESOLVED'
                    THEN 1
                    ELSE 0
                END
            ) AS resolved_conflicts
        FROM schedule_conflicts
    ");

    $stats =
        $statsStmt->fetch(PDO::FETCH_ASSOC)
        ?: [];

} catch (PDOException $e) {
    $stats = [
        'total_conflicts' => 0,
        'open_conflicts' => 0,
        'critical_open' => 0,
        'resolved_conflicts' => 0
    ];

    $message =
        'Unable to load conflict statistics: ' .
        $e->getMessage();

    $messageType = 'danger';
}

$totalConflicts =
    (int)($stats['total_conflicts'] ?? 0);

$openConflicts =
    (int)($stats['open_conflicts'] ?? 0);

$criticalOpen =
    (int)($stats['critical_open'] ?? 0);

$resolvedConflicts =
    (int)($stats['resolved_conflicts'] ?? 0);

$searchFilter =
    trim($_GET['search'] ?? '');

$typeFilter =
    strtoupper(
        trim($_GET['type'] ?? 'ALL')
    );

$severityFilter =
    strtoupper(
        trim($_GET['severity'] ?? 'ALL')
    );

$statusFilter =
    strtoupper(
        trim($_GET['status'] ?? 'ALL')
    );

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

        s.academic_year_id,
        s.semester_id,
        s.section_id,
        s.subject_id,
        s.instructor_id,
        s.room_id,
        s.time_slot_id,

        ay.academic_year,
        sem.semester_name,

        sec.section_code,
        sec.section_name,

        sub.subject_code,
        sub.subject_name,

        CONCAT(
            i.first_name,
            ' ',
            CASE
                WHEN i.middle_name IS NOT NULL
                AND i.middle_name <> ''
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
            OR ts.day_of_week LIKE :search
            OR ay.academic_year LIKE :search
            OR sem.semester_name LIKE :search
            OR sc.description LIKE :search
            OR CAST(sc.schedule_id AS CHAR) LIKE :search
        )
    ";

    $params['search'] =
        '%' . $searchFilter . '%';
}

if (
    $typeFilter !== ''
    &&
    $typeFilter !== 'ALL'
) {
    $sql .= "
        AND sc.conflict_type = :type
    ";

    $params['type'] =
        $typeFilter;
}

if (
    $severityFilter !== ''
    &&
    $severityFilter !== 'ALL'
) {
    $sql .= "
        AND sc.severity = :severity
    ";

    $params['severity'] =
        $severityFilter;
}

if (
    $statusFilter !== ''
    &&
    $statusFilter !== 'ALL'
) {
    $sql .= "
        AND sc.status = :status
    ";

    $params['status'] =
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
        CASE
            WHEN sc.severity = 'CRITICAL'
            THEN 1
            ELSE 2
        END,
        sc.id DESC
";

try {
    if ($params === []) {
        $stmt = $pdo->query($sql);
    } else {
        $options = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
            : [];
        $stmt = $pdo->prepare($sql, $options);
        $stmt->execute($params);
    }

    $conflicts =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $conflicts = [];

    $message =
        'Unable to load conflicts: ' .
        $e->getMessage();

    $messageType = 'danger';
}

// Pairwise conflicts store the other meeting ID in their recorded description.
$otherMeetingByConflict = [];
foreach ($conflicts as $conflict) {
    if (!in_array($conflict['conflict_type'], ['ROOM', 'INSTRUCTOR', 'SECTION'], true)) {
        continue;
    }
    preg_match_all('/Schedule #(\d+)/', (string)$conflict['description'], $matches);
    foreach ($matches[1] as $id) {
        if ((int)$id !== (int)$conflict['schedule_id']) {
            $otherMeetingByConflict[(int)$conflict['id']] = (int)$id;
            break;
        }
    }
}
$otherMeetings = [];
foreach (array_chunk(array_values(array_unique($otherMeetingByConflict)), 500) as $ids) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare("
        SELECT s.id, sub.subject_code, sec.section_code, r.room_code,
               ts.day_of_week, ts.start_time, ts.end_time
        FROM schedules s
        JOIN subjects sub ON sub.id = s.subject_id
        JOIN sections sec ON sec.id = s.section_id
        JOIN rooms r ON r.id = s.room_id
        JOIN time_slots ts ON ts.id = s.time_slot_id
        WHERE s.id IN ($marks)
    ");
    $statement->execute($ids);
    $otherMeetings += $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

$availabilityInstructors = [];
foreach ($conflicts as $conflict) {
    if ($conflict['conflict_type'] === 'INSTRUCTOR_AVAILABILITY' && $conflict['status'] === 'OPEN' && $conflict['instructor_id']) {
        $availabilityInstructors[(int)$conflict['instructor_id']] = true;
    }
}
$availableHours = [];
foreach (array_chunk(array_keys($availabilityInstructors), 500) as $ids) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare("
        SELECT instructor_id, day_of_week, start_time, end_time
        FROM instructor_availability
        WHERE UPPER(availability) = 'AVAILABLE' AND instructor_id IN ($marks)
        ORDER BY start_time, end_time
    ");
    $statement->execute($ids);
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $window) {
        $availableHours[(int)$window['instructor_id']][strtoupper($window['day_of_week'])][] =
            formatTime($window['start_time']) . '–' . formatTime($window['end_time']);
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="utf-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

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

.conflict-card {
    border:0;
    border-radius:14px;
    box-shadow:0 4px 18px rgba(1,41,112,.06);
}

.conflict-card .card-body {
    padding:24px;
}

.conflict-toolbar {
    display:grid;
    grid-template-columns:minmax(0,1fr) auto;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    margin-bottom:22px;
}

.conflict-toolbar-left {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(min(100%,155px),1fr));
    align-items:center;
    gap:10px;
}

.conflict-search {
    position:relative;
    min-width:0;
}

.conflict-search i {
    position:absolute;
    left:13px;
    top:50%;
    transform:translateY(-50%);
    color:#899bbd;
}

.conflict-search input {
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
    min-width:0;
}

.btn-scan {
    height:42px;
    border-radius:8px;
    padding:0 17px;
    font-size:13px;
    font-weight:600;
}

.conflict-table-wrapper {
    overflow-x:auto;
}

.conflict-table {
    margin-bottom:0;
}

.conflict-table thead th {
    background:#f8faff;
    color:#6c757d;
    font-size:12px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.3px;
    border-bottom:1px solid #e5ebf3;
    padding:14px 12px;
    white-space:nowrap;
}

.conflict-table tbody td {
    padding:15px 12px;
    vertical-align:middle;
    border-bottom:1px solid #edf1f6;
    font-size:13px;
}

.conflict-table tbody tr:hover {
    background:#fafcff;
}

.conflict-type-badge {
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:6px 9px;
    border-radius:7px;
    background:#eaf2ff;
    color:#144589;
    font-size:12px;
    font-weight:700;
}

.conflict-state {
    display:flex;
    flex-wrap:wrap;
    gap:5px;
    margin-top:6px;
}

.conflict-affected {
    margin-top:5px;
    overflow-wrap:anywhere;
}

.conflict-subject {
    font-size:15px;
    font-weight:700;
    color:#012970;
}

.conflict-section {
    color:#6c757d;
    font-size:11px;
    margin-top:2px;
}

.conflict-time {
    color:#012970;
    font-weight:700;
    white-space:nowrap;
}

.conflict-day {
    color:#6c757d;
    font-size:11px;
    margin-top:2px;
}

.severity-badge,
.conflict-status {
    display:inline-flex;
    align-items:center;
    padding:5px 9px;
    border-radius:20px;
    font-size:11px;
    font-weight:700;
}

.severity-badge.critical {
    background:#ffe9e9;
    color:#982537;
}

.severity-badge.warning {
    background:#fff3cd;
    color:#674700;
}

.conflict-status.open {
    background:#fff3cd;
    color:#674700;
}

.conflict-status.resolved {
    background:#e9f8f0;
    color:#116342;
}

.conflict-status.ignored {
    background:#f1f3f5;
    color:#6c757d;
}

.conflict-actions {
    display:flex;
    flex-wrap:wrap;
    gap:6px;
}

.conflict-action-btn {
    min-height:34px;
    padding:5px 9px;
    border:0;
    border-radius:7px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:5px;
    background:#f4f7fb;
    color:#344963;
    font-size:13px;
    font-weight:600;
    white-space:nowrap;
}

.conflict-action-btn.view {
    background:#eaf2ff;
    color:#144589;
}

.conflict-action-btn.delete {
    color:#982537;
}

.conflict-action-btn.view:hover {
    background:#eaf2ff;
    color:#0d6efd;
}

.conflict-action-btn.resolve:hover {
    background:#e9f8f0;
    color:#198754;
}

.conflict-action-btn.ignore:hover {
    background:#fff3cd;
    color:#b58100;
}

.conflict-action-btn.reopen:hover {
    background:#eaf2ff;
    color:#0d6efd;
}

.conflict-action-btn.delete:hover {
    background:#ffe9e9;
    color:#dc3545;
}

.conflict-modal-overlay {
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

.conflict-modal-overlay.show {
    display:flex;
}

.conflict-modal {
    width:100%;
    max-width:800px;
    max-height:90vh;
    overflow-y:auto;
    background:#fff;
    border-radius:14px;
    box-shadow:0 15px 50px rgba(1,41,112,.20);
}

.conflict-modal-header,
.conflict-modal-footer {
    padding:20px 24px;
    border-bottom:1px solid #edf1f6;
    display:flex;
    align-items:center;
    justify-content:space-between;
}

.conflict-modal-footer {
    border-top:1px solid #edf1f6;
    border-bottom:0;
    justify-content:flex-end;
    gap:8px;
}

.conflict-modal-body {
    padding:24px;
}

.conflict-modal-title {
    margin:0;
    color:#012970;
    font-size:18px;
    font-weight:700;
}

.conflict-modal-subtitle {
    margin:3px 0 0;
    color:#899bbd;
    font-size:11px;
}

.modal-close-btn {
    width:35px;
    height:35px;
    border:0;
    border-radius:7px;
    background:#f4f7fb;
    color:#6c757d;
}

.view-label {
    margin-bottom:6px;
    color:#495057;
    font-size:12px;
    font-weight:600;
}

.view-value {
    min-height:42px;
    padding:11px 13px;
    border:1px solid #dce4ef;
    border-radius:8px;
    background:#f8faff;
    color:#012970;
    font-size:13px;
    font-weight:600;
}

.view-description {
    min-height:80px;
    line-height:1.6;
    font-weight:500;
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

.conflict-results { margin:0 0 10px; color:#49566b; font-size:14px; }

html[data-theme="dark"] body.conflicts-page .conflict-type-badge {
    background:#1b3554 !important;
    color:#e6f0ff !important;
}

html[data-theme="dark"] body.conflicts-page .conflict-action-btn,
html[data-theme="dark"] body.conflicts-page .modal-close-btn {
    background:#21324a;
    color:#e6f0ff;
    border:1px solid #7389a6;
}

html[data-theme="dark"] body.conflicts-page .conflict-action-btn:hover,
html[data-theme="dark"] body.conflicts-page .modal-close-btn:hover { background:#304968; }

html[data-theme="dark"] body.conflicts-page .conflict-action-btn.view { background:#29466c; }
html[data-theme="dark"] body.conflicts-page .conflict-action-btn.delete { color:#ffbaca; }

.conflicts-page :is(.conflict-action-btn,.modal-close-btn,.btn-scan,.filter-select,.conflict-search input):focus-visible {
    outline:2px solid #0750c0;
    outline-offset:2px;
}

html[data-theme="dark"] body.conflicts-page :is(.conflict-action-btn,.modal-close-btn,.btn-scan,.filter-select,.conflict-search input):focus-visible {
    outline-color:#9fc7ff;
}

html[data-theme="dark"] body.conflicts-page :is(.conflict-modal,.view-value) {
    background:#141f30;
    color:#edf3fc;
    border-color:#7389a6;
}

html[data-theme="dark"] body.conflicts-page :is(.view-label,.conflict-modal-subtitle) { color:#c8d7eb; }
html[data-theme="dark"] body.conflicts-page :is(.conflict-modal-header,.conflict-modal-footer) { border-color:#52647c; }

@media(max-width:767px) {

    .main {
        padding-top:80px;
    }

    .conflict-card .card-body { padding:14px; }

    .conflict-toolbar {
        grid-template-columns:minmax(0,1fr);
        gap:10px;
        margin-bottom:16px;
    }

    .conflict-toolbar-left { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .conflict-search { grid-column:1 / -1; }
    .btn-scan { width:100%; min-height:44px; }

    .conflict-table, .conflict-table tbody { display:block; }
    .conflict-table thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }

    .conflict-table tbody tr[data-type] {
        display:grid;
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:8px 12px;
        padding:12px;
        margin-bottom:10px;
        border:1px solid var(--theme-border,#dce4ef);
        border-radius:10px;
    }

    #main .conflict-table tbody tr[data-type] > td {
        display:block;
        padding:0;
        border:0;
        min-width:0;
        font-size:14px;
    }

    .conflict-table tbody tr[data-type] > td:first-child,
    .conflict-table tbody tr[data-type] > td:last-child { grid-column:1 / -1; }
    .conflict-time { white-space:normal; }
    .conflict-action-btn { min-height:44px; }
}

.conflict-evidence {
    display: grid;
    gap: 2px;
    margin-block: 5px 8px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}
.conflict-evidence:empty { display: none; }
.conflict-evidence span { color: var(--theme-muted, #53657f); }
</style>

    <link href="/css/ibm-plex-sans-v23.css" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>

<body class="conflicts-page">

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
    <a href="dashboard.php">Home</a>
</li>

<li class="breadcrumb-item">
    Scheduling
</li>

<li class="breadcrumb-item active">
    Schedule Conflicts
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
    style="width:45px;height:45px;background:#eaf2ff;color:#0d6efd;"
>

<i class="bi bi-exclamation-diamond"></i>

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
    style="font-size:22px;color:#012970;"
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
    style="width:45px;height:45px;background:#fff3cd;color:#b58100;"
>

<i class="bi bi-exclamation-triangle"></i>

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
    style="font-size:22px;color:#b58100;"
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
    style="width:45px;height:45px;background:#ffe9e9;color:#dc3545;"
>

<i class="bi bi-exclamation-octagon"></i>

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
    style="font-size:22px;color:#dc3545;"
>
    <?= $criticalOpen ?>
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
    style="width:45px;height:45px;background:#e9f8f0;color:#198754;"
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
    style="font-size:22px;color:#198754;"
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
    aria-label="Search conflicts"
    class="form-control"
    placeholder="Search conflicts..."
    value="<?= h($searchFilter) ?>"
>

</div>

<select
    id="conflictTypeFilter"
    aria-label="Filter by conflict type"
    class="form-select filter-select"
>

<option value="ALL"
    <?= $typeFilter === 'ALL' ? 'selected' : '' ?>
>
    All Types
</option>

<option value="INSTRUCTOR"
    <?= $typeFilter === 'INSTRUCTOR' ? 'selected' : '' ?>
>
    Instructor
</option>

<option value="ROOM"
    <?= $typeFilter === 'ROOM' ? 'selected' : '' ?>
>
    Room
</option>

<option value="SECTION"
    <?= $typeFilter === 'SECTION' ? 'selected' : '' ?>
>
    Section
</option>

<option value="TIME_OVERLAP"
    <?= $typeFilter === 'TIME_OVERLAP' ? 'selected' : '' ?>
>
    Time Overlap
</option>

</select>

<select
    id="severityFilter"
    aria-label="Filter by severity"
    class="form-select filter-select"
>

<option value="ALL"
    <?= $severityFilter === 'ALL' ? 'selected' : '' ?>
>
    All Severity
</option>

<option value="CRITICAL"
    <?= $severityFilter === 'CRITICAL' ? 'selected' : '' ?>
>
    Critical
</option>

<option value="WARNING"
    <?= $severityFilter === 'WARNING' ? 'selected' : '' ?>
>
    Warning
</option>

</select>

<select
    id="statusFilter"
    aria-label="Filter by status"
    class="form-select filter-select"
>

<option value="ALL"
    <?= $statusFilter === 'ALL' ? 'selected' : '' ?>
>
    All Status
</option>

<option value="OPEN"
    <?= $statusFilter === 'OPEN' ? 'selected' : '' ?>
>
    Open
</option>

<option value="RESOLVED"
    <?= $statusFilter === 'RESOLVED' ? 'selected' : '' ?>
>
    Resolved
</option>

<option value="IGNORED"
    <?= $statusFilter === 'IGNORED' ? 'selected' : '' ?>
>
    Ignored
</option>

</select>

</div>

<form method="POST">

<input
    type="hidden"
    name="action"
    value="scan"
>

<button
    type="submit"
    class="btn btn-primary btn-scan"
>

<i class="bi bi-arrow-repeat me-1"></i>

Scan Conflicts

</button>

</form>

</div>

<div class="conflict-table-wrapper">

<p class="conflict-results" id="conflictResults" role="status"><?= count($conflicts) ?> conflicts shown</p>

<table class="table conflict-table" role="table" aria-label="Schedule conflicts">

<thead>

<tr>

<th scope="col">Schedule</th>
<th scope="col">Conflict</th>
<th scope="col">Day / Time</th>
<th scope="col">Actions</th>

</tr>

</thead>

<tbody id="conflictTableBody">

<?php foreach ($conflicts as $conflict): ?>

<?php

$searchData = strtolower(
    implode(' ', [
        $conflict['subject_code'] ?? '',
        $conflict['subject_name'] ?? '',
        $conflict['section_code'] ?? '',
        $conflict['section_name'] ?? '',
        $conflict['instructor_name'] ?? '',
        $conflict['room_code'] ?? '',
        $conflict['room_name'] ?? '',
        $conflict['day_of_week'] ?? '',
        $conflict['academic_year'] ?? '',
        $conflict['semester_name'] ?? '',
        $conflict['conflict_type'] ?? '',
        $conflict['severity'] ?? '',
        $conflict['status'] ?? '',
        $conflict['description'] ?? ''
    ])
);

$conflictJson = json_encode(
    $conflict,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
);

?>

<tr
    data-search="<?= h($searchData) ?>"
    data-type="<?= h($conflict['conflict_type']) ?>"
    data-severity="<?= h($conflict['severity']) ?>"
    data-status="<?= h($conflict['status']) ?>"
>

<td>
    <div class="conflict-subject">
        <?= h(trim(($conflict['subject_code'] ?? '') . ' ' . ($conflict['subject_name'] ?? ''))) ?>
    </div>
    <div class="conflict-section">Schedule #<?= (int)$conflict['schedule_id'] ?></div>
</td>
<td>
    <span class="conflict-type-badge">
        <i class="bi <?= h(conflictTypeIcon($conflict['conflict_type'])) ?>" aria-hidden="true"></i>
        <?= h(conflictTypeLabel($conflict['conflict_type'])) ?>
    </span>
    <?php
    $affected = match (true) {
        str_starts_with($conflict['conflict_type'], 'INSTRUCTOR') => $conflict['instructor_name'] ?? '',
        str_starts_with($conflict['conflict_type'], 'ROOM') => $conflict['room_code'] ?? '',
        str_starts_with($conflict['conflict_type'], 'SECTION') => $conflict['section_code'] ?? '',
        default => '',
    };
    ?>
    <?php if ($affected !== ''): ?>
        <div class="conflict-affected"><?= h($affected) ?></div>
    <?php endif; ?>
    <?php
    $otherId = $otherMeetingByConflict[(int)$conflict['id']] ?? 0;
    $other = $otherMeetings[$otherId] ?? null;
    $description = (string)$conflict['description'];
    ?>
    <div class="conflict-evidence">
        <?php if ($other && $conflict['status'] === 'OPEN'): ?>
            <strong>Overlaps with <?= h($other['subject_code'] . ' · ' . $other['section_code']) ?></strong>
            <span><?= h(formatDay($other['day_of_week'])) ?> · <?= h(formatTime($other['start_time'])) ?>–<?= h(formatTime($other['end_time'])) ?> · Room <?= h($other['room_code']) ?> · #<?= $otherId ?></span>
        <?php elseif ($conflict['conflict_type'] === 'INSTRUCTOR_AVAILABILITY' && preg_match('/marked UNAVAILABLE from (.+?) to (.+?)\.$/i', $description, $blocked)): ?>
            <strong>Unavailable <?= h($blocked[1]) ?>–<?= h($blocked[2]) ?></strong>
        <?php elseif ($conflict['conflict_type'] === 'INSTRUCTOR_AVAILABILITY' && str_contains($description, 'no single AVAILABLE period')): ?>
            <strong>Available hours do not cover this class.</strong>
            <?php if ($conflict['status'] === 'OPEN'):
                $hours = $availableHours[(int)$conflict['instructor_id']][strtoupper((string)$conflict['day_of_week'])] ?? [];
            ?>
                <span><?= $hours ? 'Available: ' . h(implode(', ', $hours)) : 'No available hours recorded that day.' ?></span>
            <?php endif; ?>
        <?php elseif ($description !== ''): ?>
            <span><?= h($description) ?></span>
        <?php endif; ?>
    </div>
    <div class="conflict-state">
        <?= severityBadge($conflict['severity']) ?>
        <?= statusBadge($conflict['status']) ?>
    </div>
</td>
<td>
    <div class="conflict-day"><?= h(formatDay($conflict['day_of_week'])) ?></div>
    <div class="conflict-time"><?= h(formatTime($conflict['start_time'])) ?> &ndash; <?= h(formatTime($conflict['end_time'])) ?></div>
</td>
<td>

<div class="conflict-actions">

<button
    type="button"
    class="conflict-action-btn view"
    title="View conflict details"
    onclick='viewConflict(<?= $conflictJson ?>)'
>
    <i class="bi bi-eye" aria-hidden="true"></i> Details
</button>

<?php if ($conflict['status'] === 'OPEN'): ?>

<button
    type="button"
    class="conflict-action-btn resolve"
    title="Mark conflict resolved"
    onclick="resolveConflict(<?= (int)$conflict['id'] ?>)"
>
    <i class="bi bi-check-lg" aria-hidden="true"></i> Mark resolved
</button>

<button
    type="button"
    class="conflict-action-btn ignore"
    title="Ignore"
    onclick="ignoreConflict(<?= (int)$conflict['id'] ?>)"
>
    <i class="bi bi-eye-slash" aria-hidden="true"></i> Ignore
</button>

<?php else: ?>

<button
    type="button"
    class="conflict-action-btn reopen"
    title="Reopen"
    onclick="reopenConflict(<?= (int)$conflict['id'] ?>)"
>
    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reopen
</button>

<?php endif; ?>

<button
    type="button"
    class="conflict-action-btn delete"
    title="Delete"
    onclick="deleteConflict(
        <?= (int)$conflict['id'] ?>,
        <?= htmlspecialchars(
            json_encode(
                $conflict['subject_name']
                ?? 'Schedule',
                JSON_HEX_TAG |
                JSON_HEX_APOS |
                JSON_HEX_QUOT |
                JSON_HEX_AMP
            ),
            ENT_QUOTES,
            'UTF-8'
        ) ?>
    )"
>
    <i class="bi bi-trash" aria-hidden="true"></i> Delete
</button>

</div>

</td>

</tr>

<?php endforeach; ?>

<?php if (empty($conflicts)): ?>

<tr>

<td
    colspan="4"
    class="text-center text-muted py-5"
>

<i class="bi bi-shield-check fs-2 d-block mb-2"></i>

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
    View complete schedule conflict details.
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

<div class="view-label">
    Conflict Type
</div>

<div
    class="view-value"
    id="viewConflictType"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Severity
</div>

<div
    class="view-value"
    id="viewConflictSeverity"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Subject
</div>

<div
    class="view-value"
    id="viewConflictSubject"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Schedule ID
</div>

<div
    class="view-value"
    id="viewConflictSchedule"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Section
</div>

<div
    class="view-value"
    id="viewConflictSection"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Instructor
</div>

<div
    class="view-value"
    id="viewConflictInstructor"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Room
</div>

<div
    class="view-value"
    id="viewConflictRoom"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Day / Time
</div>

<div
    class="view-value"
    id="viewConflictTime"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Academic Year
</div>

<div
    class="view-value"
    id="viewConflictAcademicYear"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Semester
</div>

<div
    class="view-value"
    id="viewConflictSemester"
>
    —
</div>

</div>

<div class="col-md-12">

<div class="view-label">
    Description
</div>

<div
    class="view-value view-description"
    id="viewConflictDescription"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Status
</div>

<div
    class="view-value"
    id="viewConflictStatus"
>
    —
</div>

</div>

<div class="col-md-6">

<div class="view-label">
    Resolved By
</div>

<div
    class="view-value"
    id="viewConflictResolvedBy"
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
    Confirm conflict record deletion.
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
    style="width:50px;height:50px;min-width:50px;background:#ffe9e9;color:#dc3545;"
>

<i class="bi bi-exclamation-triangle"></i>

</div>

<div>

<h5
    style="color:#012970;font-size:16px;font-weight:700;"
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
    style="font-weight:700;color:#012970;"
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

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../js/main.min.js?v=2"></script>

<script>

let conflictToDelete = 0;

function closeToast()
{
    const toast =
        document.getElementById(
            'toastMessage'
        );

    if (toast) {
        toast.remove();
    }
}

function viewConflict(conflict)
{
    document
        .getElementById('viewConflictType')
        .textContent =
        conflictTypeText(
            conflict.conflict_type
        );

    document
        .getElementById('viewConflictSeverity')
        .textContent =
        conflict.severity || '—';

    document
        .getElementById('viewConflictSubject')
        .textContent =
        (
            conflict.subject_code || ''
        ) +
        (
            conflict.subject_name
            ? ' - ' +
              conflict.subject_name
            : ''
        );

    document
        .getElementById('viewConflictSchedule')
        .textContent =
        '#' +
        conflict.schedule_id;

    document
        .getElementById('viewConflictSection')
        .textContent =
        (
            conflict.section_code || ''
        ) +
        (
            conflict.section_name
            ? ' - ' +
              conflict.section_name
            : ''
        );

    document
        .getElementById('viewConflictInstructor')
        .textContent =
        conflict.instructor_name || '—';

    document
        .getElementById('viewConflictRoom')
        .textContent =
        (
            conflict.room_code || ''
        ) +
        (
            conflict.room_name
            ? ' - ' +
              conflict.room_name
            : ''
        );

    document
        .getElementById('viewConflictTime')
        .textContent =
        (
            conflict.day_of_week || '—'
        ) +
        ' | ' +
        formatTime(
            conflict.start_time
        ) +
        ' - ' +
        formatTime(
            conflict.end_time
        );

    document
        .getElementById('viewConflictAcademicYear')
        .textContent =
        conflict.academic_year || '—';

    document
        .getElementById('viewConflictSemester')
        .textContent =
        conflict.semester_name || '—';

    document
        .getElementById('viewConflictDescription')
        .textContent =
        conflict.description || '—';

    document
        .getElementById('viewConflictStatus')
        .textContent =
        conflict.status || '—';

    document
        .getElementById('viewConflictResolvedBy')
        .textContent =
        conflict.resolved_by_name || '—';

    document
        .getElementById('viewConflictOverlay')
        .classList.add('show');

    document.body.style.overflow = 'hidden';
}

function conflictTypeText(type)
{
    switch (type) {

        case 'INSTRUCTOR':
            return 'Instructor';

        case 'ROOM':
            return 'Room';

        case 'SECTION':
            return 'Section';

        case 'TIME_OVERLAP':
            return 'Time Overlap';

        default:
            return type || '—';
    }
}

function closeViewConflict()
{
    document
        .getElementById(
            'viewConflictOverlay'
        )
        .classList.remove('show');

    document.body.style.overflow = '';
}

function submitConflictAction(
    action,
    id
) {
    if (!id) {
        return;
    }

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
    submitConflictAction(
        'resolve',
        id
    );
}

function ignoreConflict(id)
{
    submitConflictAction(
        'ignore',
        id
    );
}

function reopenConflict(id)
{
    submitConflictAction(
        'reopen',
        id
    );
}

function deleteConflict(
    id,
    subject
) {
    conflictToDelete = id;

    document
        .getElementById(
            'deleteConflictName'
        )
        .textContent =
        subject ||
        'Conflict record';

    document
        .getElementById(
            'deleteConflictOverlay'
        )
        .classList.add('show');

    document.body.style.overflow = 'hidden';
}

function closeDeleteConflict()
{
    conflictToDelete = 0;

    document
        .getElementById(
            'deleteConflictOverlay'
        )
        .classList.remove('show');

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

    const parts =
        time.split(':');

    let hour =
        parseInt(
            parts[0],
            10
        );

    const minute =
        parts[1];

    const ampm =
        hour >= 12
        ? 'PM'
        : 'AM';

    hour =
        hour % 12 || 12;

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
                'conflictTypeFilter'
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
                '#conflictTableBody tr[data-type]'
            );
        const results = document.getElementById('conflictResults');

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

            let visibleCount = 0;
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

                    const matches =
                        matchesSearch &&
                        matchesType &&
                        matchesSeverity &&
                        matchesStatus;

                    row.style.display = matches ? '' : 'none';
                    if (matches) visibleCount++;
                }
            );
            results.textContent = visibleCount === 0
                ? 'No conflicts match the current filters.'
                : visibleCount + (visibleCount === 1 ? ' conflict shown' : ' conflicts shown');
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
