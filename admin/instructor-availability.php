<?php

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

if (!in_array($_SESSION['role'] ?? '', ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true)) {
    header('Location: ../index.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';

try {
    upgradeInstructorAvailability($pdo);
} catch (Throwable $e) {
    error_log('Instructor availability setup failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Instructor Availability could not complete its database setup. Check the server logs and try again.');
}

function availabilityEscape(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function setAvailabilityFlash(string $message, string $type = 'success'): void
{
    $_SESSION['availability_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

$message = '';
$messageType = '';

if (isset($_SESSION['availability_flash_message'])) {
    $message = $_SESSION['availability_flash_message']['message'] ?? '';
    $messageType = $_SESSION['availability_flash_message']['type'] ?? 'success';
    unset($_SESSION['availability_flash_message']);
}

$daysOfWeek = [
    'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY',
    'FRIDAY', 'SATURDAY'
];

$_SESSION['availability_csrf_token'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['availability_csrf_token'];
$formState = $_SESSION['availability_form_state'] ?? null;
unset($_SESSION['availability_form_state']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
            throw new RuntimeException('The form expired. Reload the page and try again.');
        }

        $pdo->beginTransaction();
        $action = $_POST['action'] ?? '';

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new Exception('Select a valid availability period.');
            }

            $stmt = $pdo->prepare('DELETE FROM instructor_availability WHERE id = ?');
            $stmt->execute([$id]);
            setAvailabilityFlash('Availability period deleted.');
        } elseif ($action === 'add' || $action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            $academicYearId = (int)($_POST['academic_year_id'] ?? 0);
            $semesterId = (int)($_POST['semester_id'] ?? 0);
            $instructorId = (int)($_POST['instructor_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $availability = $_POST['availability'] ?? 'AVAILABLE';
            $selectedDays = $_POST['days'] ?? [];
            $submittedPeriods = $_POST['periods'] ?? [];

            if (!is_array($selectedDays) || !is_array($submittedPeriods)) {
                throw new RuntimeException('Choose one or more days from Monday through Saturday.');
            }

            $periods = [];
            foreach ($daysOfWeek as $day) {
                if (!in_array($day, $selectedDays, true)) {
                    continue;
                }
                $start = $submittedPeriods[$day]['start'] ?? '';
                $end = $submittedPeriods[$day]['end'] ?? '';
                $periods[$day] = [
                    'start' => is_string($start) ? substr($start, 0, 16) : '',
                    'end' => is_string($end) ? substr($end, 0, 16) : ''
                ];
            }
            $formState = [
                'action' => $action,
                'id' => $id,
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
                'instructor_id' => $instructorId,
                'subject_id' => $subjectId,
                'availability' => is_string($availability) ? substr($availability, 0, 16) : 'AVAILABLE',
                'periods' => $periods
            ];

            if ($action === 'edit' && $id <= 0) {
                throw new Exception('Select a valid availability period to edit.');
            }
            if ($instructorId <= 0) {
                throw new Exception('Select an instructor.');
            }
            if ($academicYearId <= 0 || $semesterId <= 0) {
                throw new Exception('Select the academic year and semester.');
            }
            if (!in_array($availability, ['AVAILABLE', 'UNAVAILABLE'], true)) {
                throw new Exception('Select a valid availability status.');
            }
            if (!$periods || count($periods) !== count($selectedDays)) {
                throw new Exception('Choose one or more days from Monday through Saturday.');
            }
            if ($action === 'edit' && count($periods) !== 1) {
                throw new Exception('Edit one saved weekday at a time.');
            }
            foreach ($periods as $day => $period) {
                $dayLabel = ucfirst(strtolower($day));
                if (
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $period['start']) ||
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $period['end'])
                ) {
                    throw new Exception("Enter a valid start and end time for {$dayLabel}.");
                }
                if ($period['end'] <= $period['start']) {
                    throw new Exception("The end time must be later than the start time on {$dayLabel}.");
                }
            }

            // Serialize availability submissions for the same instructor.
            $instructorStmt = $pdo->prepare('SELECT status FROM instructors WHERE id = ? FOR UPDATE');
            $instructorStmt->execute([$instructorId]);
            $instructorStatus = $instructorStmt->fetchColumn();

            $existing = null;
            if ($action === 'edit') {
                $existingStmt = $pdo->prepare(
                    'SELECT instructor_id, subject_id FROM instructor_availability WHERE id = ? FOR UPDATE'
                );
                $existingStmt->execute([$id]);
                $existing = $existingStmt->fetch();
                if (!$existing) {
                    throw new Exception('This availability period no longer exists.');
                }
            }
            if ($instructorStatus !== 'ACTIVE' && $instructorId !== (int)($existing['instructor_id'] ?? 0)) {
                throw new Exception('Select an active instructor.');
            }

            if ($availability === 'UNAVAILABLE') {
                $subjectId = null;
            } else {
                $subjectStmt = $pdo->prepare('SELECT status FROM subjects WHERE id = ?');
                $subjectStmt->execute([$subjectId]);
                $subjectStatus = $subjectStmt->fetchColumn();
                if (
                    $subjectStatus !== 'ACTIVE' &&
                    (!$subjectStatus || $subjectId !== (int)($existing['subject_id'] ?? 0))
                ) {
                    throw new Exception('Select an active subject.');
                }
            }

            $academicPeriodStmt = $pdo->prepare('
                SELECT
                    (SELECT COUNT(*) FROM academic_years WHERE id = ?) AS year_exists,
                    (SELECT COUNT(*) FROM semesters WHERE id = ?) AS semester_exists
            ');
            $academicPeriodStmt->execute([$academicYearId, $semesterId]);
            $academicPeriod = $academicPeriodStmt->fetch(PDO::FETCH_ASSOC);
            if (
                (int)($academicPeriod['year_exists'] ?? 0) === 0 ||
                (int)($academicPeriod['semester_exists'] ?? 0) === 0
            ) {
                throw new Exception('The selected academic year or semester could not be found.');
            }

            $overlapSql = '
                SELECT id
                FROM instructor_availability
                WHERE instructor_id = ?
                  AND academic_year_id = ?
                  AND semester_id = ?
                  AND day_of_week = ?
                  AND start_time < ?
                  AND end_time > ?
            ';
            if ($action === 'edit') {
                $overlapSql .= ' AND id <> ?';
            }
            $overlapSql .= ' LIMIT 1';

            $overlapStmt = $pdo->prepare($overlapSql);
            foreach ($periods as $day => $period) {
                $params = [$instructorId, $academicYearId, $semesterId, $day, $period['end'], $period['start']];
                if ($action === 'edit') {
                    $params[] = $id;
                }
                $overlapStmt->execute($params);
                if ($overlapStmt->fetchColumn()) {
                    $dayLabel = ucfirst(strtolower($day));
                    throw new Exception("This instructor already has an overlapping period on {$dayLabel}.");
                }
            }

            if ($action === 'edit') {
                $stmt = $pdo->prepare('
                    UPDATE instructor_availability
                    SET academic_year_id = ?, semester_id = ?, instructor_id = ?, subject_id = ?,
                        day_of_week = ?, start_time = ?, end_time = ?, availability = ?
                    WHERE id = ?
                ');
                $day = array_key_first($periods);
                $period = $periods[$day];
                $stmt->execute([
                    $academicYearId, $semesterId, $instructorId, $subjectId,
                    $day, $period['start'], $period['end'], $availability, $id
                ]);
                setAvailabilityFlash('Availability period updated.');
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO instructor_availability
                        (academic_year_id, semester_id, instructor_id, subject_id, day_of_week, start_time, end_time, availability)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ');
                foreach ($periods as $day => $period) {
                    $stmt->execute([
                        $academicYearId, $semesterId, $instructorId, $subjectId,
                        $day, $period['start'], $period['end'], $availability
                    ]);
                }
                $count = count($periods);
                setAvailabilityFlash($count === 1 ? 'Availability period added.' : "{$count} availability periods added.");
            }
        } else {
            throw new Exception('Invalid availability action.');
        }

        syncScheduleConflicts($pdo);
        $pdo->commit();
        if ($action === 'add') {
            $formState['periods'] = [];
            $_SESSION['availability_form_state'] = $formState;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($formState !== null) {
            $_SESSION['availability_form_state'] = $formState;
        }
        if ($e instanceof PDOException) {
            error_log('Instructor availability save failed: ' . $e->getMessage());
            setAvailabilityFlash('Availability could not be saved. Try again.', 'danger');
        } else {
            setAvailabilityFlash($e->getMessage(), 'danger');
        }
    }

    header('Location: instructor-availability.php');
    exit;
}

$instructors = $pdo->query("
    SELECT id, employee_number, first_name, middle_name, last_name
    FROM instructors
    WHERE status = 'ACTIVE'
    ORDER BY last_name, first_name
")->fetchAll(PDO::FETCH_ASSOC);

$subjects = $pdo->query("
    SELECT id, subject_code, subject_name
    FROM subjects
    WHERE status = 'ACTIVE'
    ORDER BY subject_code, subject_name
")->fetchAll(PDO::FETCH_ASSOC);

$academicYears = $pdo->query("
    SELECT id, academic_year
    FROM academic_years
    ORDER BY academic_year DESC
")->fetchAll(PDO::FETCH_ASSOC);

$semesters = $pdo->query("
    SELECT id, semester_name
    FROM semesters
    ORDER BY id
")->fetchAll(PDO::FETCH_ASSOC);

$availabilityRows = $pdo->query("
    SELECT
        ia.id,
        ia.academic_year_id,
        ia.semester_id,
        ia.instructor_id,
        ia.subject_id,
        ia.day_of_week,
        ia.start_time,
        ia.end_time,
        ia.availability,
        i.employee_number,
        i.first_name,
        i.middle_name,
        i.last_name,
        ay.academic_year,
        sem.semester_name,
        sub.subject_code,
        sub.subject_name
    FROM instructor_availability ia
    INNER JOIN instructors i ON i.id = ia.instructor_id
    INNER JOIN academic_years ay ON ay.id = ia.academic_year_id
    INNER JOIN semesters sem ON sem.id = ia.semester_id
    LEFT JOIN subjects sub ON sub.id = ia.subject_id
    ORDER BY ay.academic_year DESC, sem.id DESC, i.last_name, i.first_name,
        FIELD(ia.day_of_week, 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'),
        ia.start_time
")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instructor Availability - PITA Smart Scheduler</title>
    <link href="../img/pita.ico" rel="icon">
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <style>
        body { background: #f6f9ff; }
        .main { padding-top: 90px; }
        .availability-card { border: 0; border-radius: 14px; box-shadow: 0 4px 18px rgba(1,41,112,.06); }
        .availability-card .card-body { padding: 24px; }
        .availability-table th { color: #6c757d; font-size: 11px; text-transform: uppercase; white-space: nowrap; }
        .availability-table td { vertical-align: middle; }
        .help-copy { color: #6c757d; font-size: 13px; }
        .status-pill { border-radius: 20px; font-size: 11px; padding: 5px 9px; font-weight: 700; }
        .status-pill.available { color: #146c43; background: #d1e7dd; }
        .status-pill.unavailable { color: #842029; background: #f8d7da; }
        @media (max-width: 767px) { .availability-card .card-body { padding: 16px; } }
    </style>
    <link href="../css/planning-admin.css" rel="stylesheet">
</head>
<body>

<header id="header" class="header fixed-top d-flex align-items-center">
    <div class="d-flex align-items-center justify-content-between">
        <a href="dashboard.php" class="logo d-flex align-items-center">
            <img src="../img/pita.png" alt="PITA Logo">
            <span class="d-none d-lg-block">PITA - Smart Scheduler</span>
        </a>
        <i class="bi bi-list toggle-sidebar-btn"></i>
    </div>
</header>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">
    <div class="pagetitle">
        <h1>Instructor Availability</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item">People</li>
                <li class="breadcrumb-item active">Instructor Availability</li>
            </ol>
        </nav>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= availabilityEscape($messageType) ?> alert-dismissible fade show" role="alert">
            <?= availabilityEscape($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <section class="section">
        <div class="row g-4">
            <div class="col-xl-4">
                <div class="card availability-card">
                    <div class="card-body">
                        <h5 class="card-title" id="availabilityFormTitle">Add Availability</h5>
                        <p class="help-copy">The selected weekdays repeat throughout the semester. Set separate hours for each day.</p>
                        <form method="POST" id="availabilityForm">
                            <input type="hidden" name="csrf_token" value="<?= availabilityEscape($csrfToken) ?>">
                            <input type="hidden" name="action" id="availabilityAction" value="add">
                            <input type="hidden" name="id" id="availabilityId" value="">

                            <div class="mb-3">
                                <label class="form-label" for="instructorId">Instructor</label>
                                <select class="form-select" name="instructor_id" id="instructorId" required>
                                    <option value="">Select instructor</option>
                                    <?php foreach ($instructors as $instructor): ?>
                                        <option value="<?= (int)$instructor['id'] ?>">
                                            <?= availabilityEscape($instructor['last_name'] . ', ' . $instructor['first_name'] . (!empty($instructor['middle_name']) ? ' ' . $instructor['middle_name'] : '')) ?><?= !empty($instructor['employee_number']) ? ' · ' . availabilityEscape($instructor['employee_number']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3" id="availabilitySubjectField" hidden>
                                <label class="form-label" for="availabilitySubject">Subject</label>
                                <select class="form-select" name="subject_id" id="availabilitySubject" disabled>
                                    <option value=""><?= $subjects ? 'Select subject' : 'No active subjects' ?></option>
                                    <?php foreach ($subjects as $subject): ?>
                                        <option value="<?= (int)$subject['id'] ?>">
                                            <?= availabilityEscape($subject['subject_code'] . ' · ' . $subject['subject_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="academicYearId">Academic year</label>
                                <select class="form-select" name="academic_year_id" id="academicYearId" required>
                                    <option value="">Select academic year</option>
                                    <?php foreach ($academicYears as $year): ?>
                                        <option value="<?= (int)$year['id'] ?>"><?= availabilityEscape($year['academic_year']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="semesterId">Semester</label>
                                <select class="form-select" name="semester_id" id="semesterId" required>
                                    <option value="">Select semester</option>
                                    <?php foreach ($semesters as $semester): ?>
                                        <option value="<?= (int)$semester['id'] ?>"><?= availabilityEscape(ucwords(strtolower($semester['semester_name']))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="availabilityStatus">Status</label>
                                <select class="form-select" name="availability" id="availabilityStatus" required>
                                    <option value="AVAILABLE">Available</option>
                                    <option value="UNAVAILABLE">Unavailable</option>
                                </select>
                            </div>

                            <fieldset class="mb-3" id="availabilityDays" disabled>
                                <legend class="form-label fs-6">Teaching days</legend>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($daysOfWeek as $day): ?>
                                        <input class="btn-check availability-day" type="checkbox" name="days[]"
                                               id="select-<?= $day ?>" value="<?= $day ?>"
                                               aria-controls="hours-<?= $day ?>">
                                        <label class="btn btn-outline-primary btn-sm" for="select-<?= $day ?>">
                                            <?= ucfirst(strtolower($day)) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php foreach ($daysOfWeek as $day): ?>
                                    <fieldset class="availability-hours mt-3" id="hours-<?= $day ?>" hidden disabled>
                                        <legend class="fs-6 mb-2"><?= ucfirst(strtolower($day)) ?></legend>
                                        <div class="row g-2">
                                            <div class="col-sm-6">
                                                <label class="form-label" for="start-<?= $day ?>">Start time</label>
                                                <input class="form-control" type="time" name="periods[<?= $day ?>][start]"
                                                       id="start-<?= $day ?>" required>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="end-<?= $day ?>">End time</label>
                                                <input class="form-control" type="time" name="periods[<?= $day ?>][end]"
                                                       id="end-<?= $day ?>" required>
                                            </div>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </fieldset>

                            <div class="d-flex gap-2">
                                <button class="btn btn-primary" type="submit" id="availabilitySubmit" disabled>Save Availability</button>
                                <button class="btn btn-outline-secondary d-none" type="button" id="availabilityCancel">Cancel Edit</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card availability-card">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <div>
                                <h5 class="card-title mb-1">Saved Availability</h5>
                                <p class="help-copy mb-0">Periods remain saved for their selected term and do not carry into another term.</p>
                            </div>
                            <span class="badge bg-primary rounded-pill"><?= count($availabilityRows) ?> periods</span>
                        </div>

                        <div class="table-responsive">
                            <table class="table availability-table">
                                <thead>
                                    <tr>
                                        <th>Academic term</th><th>Instructor</th><th>Subject</th><th>Day</th><th>Time</th><th>Status</th><th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$availabilityRows): ?>
                                        <tr><td colspan="7" class="text-center text-muted py-4">No instructor availability has been entered.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($availabilityRows as $row): ?>
                                            <?php
                                                $instructorName = trim(
                                                    $row['last_name'] . ', ' . $row['first_name'] .
                                                    (!empty($row['middle_name']) ? ' ' . $row['middle_name'] : '')
                                                );
                                                $subjectLabel = $row['subject_id'] !== null
                                                    ? $row['subject_code'] . ' · ' . $row['subject_name']
                                                    : ($row['availability'] === 'AVAILABLE' ? 'Any subject' : 'All subjects');
                                                $editData = [
                                                    'action' => 'edit',
                                                    'id' => (int)$row['id'],
                                                    'academic_year_id' => (int)$row['academic_year_id'],
                                                    'semester_id' => (int)$row['semester_id'],
                                                    'instructor_id' => (int)$row['instructor_id'],
                                                    'instructor_label' => $instructorName,
                                                    'subject_id' => (int)$row['subject_id'],
                                                    'subject_label' => $subjectLabel,
                                                    'periods' => [
                                                        $row['day_of_week'] => [
                                                            'start' => substr($row['start_time'], 0, 5),
                                                            'end' => substr($row['end_time'], 0, 5)
                                                        ]
                                                    ],
                                                    'availability' => $row['availability']
                                                ];
                                            ?>
                                            <tr>
                                                <td><?= availabilityEscape($row['academic_year'] . ' · ' . ucwords(strtolower($row['semester_name']))) ?></td>
                                                <td>
                                                    <strong><?= availabilityEscape($instructorName) ?></strong>
                                                    <?php if (!empty($row['employee_number'])): ?><div class="small text-muted"><?= availabilityEscape($row['employee_number']) ?></div><?php endif; ?>
                                                </td>
                                                <td><?= availabilityEscape($subjectLabel) ?></td>
                                                <td><?= availabilityEscape(ucfirst(strtolower($row['day_of_week']))) ?></td>
                                                <td><?= availabilityEscape(date('g:i A', strtotime($row['start_time']))) ?> – <?= availabilityEscape(date('g:i A', strtotime($row['end_time']))) ?></td>
                                                <td><span class="status-pill <?= $row['availability'] === 'AVAILABLE' ? 'available' : 'unavailable' ?>"><?= availabilityEscape(ucfirst(strtolower($row['availability']))) ?></span></td>
                                                <td class="text-nowrap">
                                                    <button type="button" class="btn btn-sm btn-outline-primary edit-availability" data-entry="<?= availabilityEscape(json_encode($editData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>">Edit</button>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this availability period?');">
                                                        <input type="hidden" name="csrf_token" value="<?= availabilityEscape($csrfToken) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/planning-admin.js"></script>
<script>
const availabilityForm = document.getElementById('availabilityForm');
const availabilityAction = document.getElementById('availabilityAction');
const availabilityId = document.getElementById('availabilityId');
const availabilitySubmit = document.getElementById('availabilitySubmit');
const availabilityCancel = document.getElementById('availabilityCancel');
const availabilityTitle = document.getElementById('availabilityFormTitle');
const instructorSelect = document.getElementById('instructorId');
const subjectField = document.getElementById('availabilitySubjectField');
const subjectSelect = document.getElementById('availabilitySubject');
const statusSelect = document.getElementById('availabilityStatus');
const weekdayField = document.getElementById('availabilityDays');
const weekdayButtons = [...document.querySelectorAll('.availability-day')];

function refreshAvailabilityForm() {
    const needsSubject = statusSelect.value === 'AVAILABLE';
    subjectField.hidden = !instructorSelect.value || !needsSubject;
    subjectSelect.disabled = subjectField.hidden;
    subjectSelect.required = !subjectField.hidden;
    weekdayField.disabled = !instructorSelect.value || (needsSubject && !subjectSelect.value);

    weekdayButtons.forEach((button) => {
        const hours = document.getElementById(button.getAttribute('aria-controls'));
        hours.hidden = !button.checked;
        hours.disabled = !button.checked;
    });
    availabilitySubmit.disabled = weekdayField.disabled || !weekdayButtons.some((button) => button.checked);
}

function setAvailabilitySelection(select, id, savedLabel) {
    const value = id ? String(id) : '';
    if (savedLabel && value && ![...select.options].some((option) => option.value === value)) {
        const option = new Option(savedLabel + ' (inactive)', value);
        option.dataset.savedOption = 'true';
        select.add(option);
    }
    select.value = value;
}

function loadAvailabilityForm(entry = {}, saved = {}) {
    availabilityForm.querySelectorAll('[data-saved-option]').forEach((option) => option.remove());
    availabilityForm.reset();

    const editing = entry.action === 'edit';
    availabilityAction.value = editing ? 'edit' : 'add';
    availabilityId.value = editing ? entry.id : '';
    document.getElementById('academicYearId').value = entry.academic_year_id || '';
    document.getElementById('semesterId').value = entry.semester_id || '';
    setAvailabilitySelection(instructorSelect, entry.instructor_id,
        entry.instructor_id === saved.instructor_id ? saved.instructor_label : '');
    setAvailabilitySelection(subjectSelect, entry.subject_id,
        entry.subject_id === saved.subject_id ? saved.subject_label : '');
    statusSelect.value = entry.availability === 'UNAVAILABLE' ? 'UNAVAILABLE' : 'AVAILABLE';

    weekdayButtons.forEach((button) => {
        const period = entry.periods?.[button.value];
        button.checked = Boolean(period);
        document.getElementById('start-' + button.value).value = period?.start || '';
        document.getElementById('end-' + button.value).value = period?.end || '';
    });
    availabilityTitle.textContent = editing ? 'Edit Availability' : 'Add Availability';
    availabilitySubmit.textContent = editing ? 'Update Period' : 'Save Availability';
    availabilityCancel.classList.toggle('d-none', !editing);
    refreshAvailabilityForm();
}

const savedEntries = new Map();
document.querySelectorAll('.edit-availability').forEach((button) => {
    const entry = JSON.parse(button.dataset.entry);
    savedEntries.set(entry.id, entry);
    button.addEventListener('click', () => {
        loadAvailabilityForm(entry, entry);
        instructorSelect.focus();
    });
});

weekdayButtons.forEach((button) => {
    button.addEventListener('change', () => {
        if (button.checked && availabilityAction.value === 'edit') {
            weekdayButtons.forEach((other) => {
                if (other !== button) other.checked = false;
            });
        }
        refreshAvailabilityForm();
    });
});

[instructorSelect, subjectSelect, statusSelect].forEach((select) => {
    select.addEventListener('change', refreshAvailabilityForm);
});

availabilityCancel.addEventListener('click', () => {
    loadAvailabilityForm();
    instructorSelect.focus();
});

const initialAvailabilityForm = <?= json_encode(
    $formState ?? ['instructor_id' => (int)($_GET['instructor_id'] ?? 0)],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
) ?>;
loadAvailabilityForm(initialAvailabilityForm, savedEntries.get(initialAvailabilityForm.id));
</script>
</body>
</html>
