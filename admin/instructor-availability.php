<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/instructor_availability_booking.php';

require_once __DIR__ . '/scheduling-term.php';
$term = currentSchedulingTerm($pdo);
$subjects = array_column(currentTeachingSubjects($pdo, $term), null, 'id');

date_default_timezone_set('Asia/Manila');

function availabilityEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
$availabilityTypes = ['AVAILABLE', 'UNAVAILABLE'];
$message = '';
$messageType = 'success';

if (empty($_SESSION['instructor_availability_csrf'])) {
    $_SESSION['instructor_availability_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['instructor_availability_csrf'], $token)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new RuntimeException('Choose a valid availability record.');
            }
            $delete = $pdo->prepare('DELETE FROM instructor_availability WHERE id = ?');
            $delete->execute([(int)$id]);
            $_SESSION['instructor_availability_flash'] = ['type' => 'success', 'message' => 'Availability record removed.'];
        } elseif ($action === 'add') {
            $instructorId = filter_var($_POST['instructor_id'] ?? null, FILTER_VALIDATE_INT);
            $yearId = filter_var($_POST['academic_year_id'] ?? null, FILTER_VALIDATE_INT);
            $semesterId = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
            $type = (string)($_POST['availability'] ?? '');
            $subjectId = $type === 'AVAILABLE'
                ? filter_var($_POST['subject_id'] ?? null, FILTER_VALIDATE_INT)
                : null;
            $selectedDays = $_POST['days'] ?? [];
            $hours = $_POST['hours'] ?? [];

            if (!$instructorId || !$yearId || !$semesterId || ($type === 'AVAILABLE' && !$subjectId)) {
                throw new RuntimeException('Choose the instructor, academic year, semester, and a subject for available periods.');
            }
            if (!in_array($type, $availabilityTypes, true) || !is_array($selectedDays) || !$selectedDays || !is_array($hours)) {
                throw new RuntimeException('Choose a time status and at least one teaching day.');
            }

            $newPeriods = [];
            $roomBookings = [];
            $sectionId = filter_var($_POST['section_id'] ?? null, FILTER_VALIDATE_INT);
            foreach ($selectedDays as $day) {
                if (!in_array($day, $days, true) || isset($newPeriods[$day])) {
                    throw new RuntimeException('Choose teaching days from Monday through Saturday.');
                }
                $start = $hours[$day]['start'] ?? '';
                $end = $hours[$day]['end'] ?? '';
                $pattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
                if (!is_string($start) || !is_string($end) ||
                    !preg_match($pattern, $start) || !preg_match($pattern, $end) || $end <= $start) {
                    throw new RuntimeException('Enter a valid start and later end time for ' . ucfirst(strtolower($day)) . '.');
                }
                $newPeriods[$day] = [$start, $end];
                $room = $hours[$day]['room_id'] ?? '';
                if ($type === 'AVAILABLE' && $room !== '') {
                    $roomId = filter_var($room, FILTER_VALIDATE_INT);
                    if (!$roomId || $roomId < 1) {
                        throw new RuntimeException('Choose a valid room for ' . ucfirst(strtolower($day)) . '.');
                    }
                    $roomBookings[$day] = $roomId;
                }
            }

            if ($roomBookings && (!$sectionId || $sectionId < 1)) {
                throw new RuntimeException('Choose a class section for the room bookings.');
            }
            $pdo->beginTransaction();
            if ($roomBookings) {
                // Use the same lock as Class Schedules and Generate and Publish.
                $pdo->exec('LOCK TABLE schedules, time_slots IN SHARE ROW EXCLUSIVE MODE');
                $pdo->exec('LOCK TABLE rooms, room_availability IN SHARE MODE');
            }
            $instructorCheck = $pdo->prepare("SELECT id FROM instructors WHERE id = ? AND status = 'ACTIVE' FOR UPDATE");
            $instructorCheck->execute([$instructorId]);
            if (!$instructorCheck->fetchColumn()) {
                throw new RuntimeException('Choose an active instructor.');
            }

            if (!$term || $yearId !== (int)$term['year_id'] || $semesterId !== (int)$term['semester_id']) {
                throw new RuntimeException('Refresh the page and choose the current semester.');
            }
            $semesterName = $term['semester_name'];
            if ($subjectId !== null && !isset($subjects[$subjectId])) {
                throw new RuntimeException('Choose a subject offered this semester.');
            }
            $section = $roomBookings ? prepareAvailabilityBooking($pdo, $sectionId, $subjectId, $semesterName) : null;
            $overlap = $pdo->prepare('SELECT subject_id, start_time, end_time, availability FROM instructor_availability
                WHERE instructor_id = ? AND academic_year_id = ? AND semester_id = ?
                    AND UPPER(day_of_week) = ? AND start_time < CAST(? AS TIME) AND end_time > CAST(? AS TIME)');
            $insert = $pdo->prepare('INSERT INTO instructor_availability
                (instructor_id, academic_year_id, semester_id, subject_id, day_of_week, start_time, end_time, availability)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($newPeriods as $day => [$start, $end]) {
                $overlap->execute([$instructorId, $yearId, $semesterId, $day, $end, $start]);
                $overlapping = $overlap->fetchAll(PDO::FETCH_ASSOC);
                if ($overlapping) {
                    $matching = $overlapping[0];
                    if (!isset($roomBookings[$day]) || count($overlapping) !== 1 ||
                        $matching['availability'] !== 'AVAILABLE' || (int)$matching['subject_id'] !== $subjectId ||
                        ($start . ':00') < (string)$matching['start_time'] || ($end . ':00') > (string)$matching['end_time']) {
                        throw new RuntimeException('These hours overlap another period on ' . ucfirst(strtolower($day)) . ' in the same semester.');
                    }
                } else {
                    $insert->execute([$instructorId, $yearId, $semesterId, $subjectId, $day, $start, $end, $type]);
                }

                if (isset($roomBookings[$day])) {
                    saveAvailabilityClass($pdo, [
                        'id' => 0,
                        'academic_year_id' => $yearId,
                        'semester_id' => $semesterId,
                        'section_id' => $sectionId,
                        'subject_id' => $subjectId,
                        'instructor_id' => $instructorId,
                        'room_id' => $roomBookings[$day],
                        'day_of_week' => $day,
                        'start_time' => $start,
                        'end_time' => $end,
                        'status' => 'DRAFT',
                    ], $section, (int)$_SESSION['user_id']);
                }
            }
            if ($roomBookings) {
                syncScheduleConflicts($pdo);
            }
            $pdo->commit();
            $_SESSION['instructor_availability_flash'] = [
                'type' => 'success',
                'message' => $roomBookings
                    ? count($roomBookings) . ' draft class booking(s) saved. Review them in Class Schedules.'
                    : count($newPeriods) . ' teaching time period(s) saved.'
            ];

        } else {
            throw new RuntimeException('Choose a valid action.');
        }

        header('Location: instructor-availability.php');
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException) {
            error_log('Instructor availability save failed: ' . $exception->getMessage());
            $message = 'The availability could not be saved. Try again.';
        } else {
            $message = $exception->getMessage();
        }
        $messageType = 'danger';
    }
}

if (isset($_SESSION['instructor_availability_flash'])) {
    $message = (string)($_SESSION['instructor_availability_flash']['message'] ?? '');
    $messageType = (string)($_SESSION['instructor_availability_flash']['type'] ?? 'success');
    unset($_SESSION['instructor_availability_flash']);
}

$instructors = adminPreparedQuery($pdo, "SELECT id, employee_number, first_name, middle_name, last_name FROM instructors WHERE status = 'ACTIVE' ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_ASSOC);
$years = adminPreparedQuery($pdo, "SELECT id, academic_year FROM academic_years WHERE status = 'ACTIVE' ORDER BY academic_year DESC LIMIT 1")->fetchAll(PDO::FETCH_ASSOC);
$semesters = adminPreparedQuery($pdo, "SELECT id, semester_name FROM semesters WHERE status = 'ACTIVE' ORDER BY id LIMIT 1")->fetchAll(PDO::FETCH_ASSOC);
$formDays = is_array($_POST['days'] ?? null) ? $_POST['days'] : [];
$rooms = adminPreparedQuery($pdo, "SELECT id, room_code, room_name FROM rooms
    WHERE status = 'AVAILABLE' AND UPPER(room_type) IN ('CLASSROOM', 'REGULAR', 'LABORATORY', 'LAB')
    ORDER BY room_code")->fetchAll(PDO::FETCH_ASSOC);
$sections = adminPreparedQuery($pdo, "SELECT id, section_code FROM sections WHERE status = 'ACTIVE' ORDER BY section_code")->fetchAll(PDO::FETCH_ASSOC);

$periods = adminPreparedQuery($pdo, "
    SELECT ia.id, ia.instructor_id, ia.day_of_week, ia.start_time, ia.end_time, ia.availability,
           i.employee_number, i.first_name, i.middle_name, i.last_name,
           sub.subject_code, sub.subject_name, ay.academic_year, sem.semester_name
    FROM instructor_availability ia
    INNER JOIN instructors i ON i.id = ia.instructor_id
    LEFT JOIN subjects sub ON sub.id = ia.subject_id
    LEFT JOIN academic_years ay ON ay.id = ia.academic_year_id
    LEFT JOIN semesters sem ON sem.id = ia.semester_id
    WHERE (ia.academic_year_id = " . (int)($term['year_id'] ?? 0) . " AND ia.semester_id = " . (int)($term['semester_id'] ?? 0) . ")
       OR (ia.academic_year_id IS NULL AND ia.semester_id IS NULL)
    ORDER BY i.last_name, i.first_name,
             CASE UPPER(ia.day_of_week)
                WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
                WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6
                WHEN 'SUNDAY' THEN 7 ELSE 8
             END,
             ia.start_time, ia.id
")->fetchAll(PDO::FETCH_ASSOC);

$currentPage = basename($_SERVER['PHP_SELF']);
$fullname = (string)($_SESSION['fullname'] ?? $_SESSION['username'] ?? 'Administrator');
$role = (string)($_SESSION['role'] ?? '');
$roleDisplay = $role === 'SUPER_ADMIN' ? 'Super Administrator' : 'Scheduling Administrator';
$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="/img/pita.ico">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instructor Availability | PITA Smart Scheduler</title>
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.min.css" rel="stylesheet">
    <style>
        .availability-intro { color:#5b6b82; margin-bottom:20px; }
        .availability-card { border:1px solid #e5eaf2; border-radius:14px; box-shadow:0 8px 24px rgba(1,41,112,.05); }
        .availability-card .card-body { padding:22px; }
        .availability-table th { color:#52647d; font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
        .availability-table td, .availability-table th { vertical-align:middle; }
        .availability-type { display:inline-flex; align-items:center; border-radius:999px; padding:5px 10px; font-size:12px; font-weight:700; }
        .availability-type.available { background:#e8f7ef; color:#167244; }
        .availability-type.unavailable { background:#fff0ee; color:#b42318; }
        .availability-help { color:#65758b; font-size:13px; }
        @media(max-width:767px) { .availability-card .card-body { padding:16px; } }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>
<body>
<header id="header" class="header fixed-top d-flex align-items-center">
    <div class="d-flex align-items-center justify-content-between">
        <a href="dashboard.php" class="logo d-flex align-items-center">
            <img src="../img/pita-optimized.png" alt="PITA" width="60" height="60">
            <span class="d-none d-lg-block">PITA - Smart Scheduler</span>
        </a>
        <i class="bi bi-list toggle-sidebar-btn" aria-label="Toggle navigation"></i>
    </div>
    <nav class="header-nav ms-auto pe-3">
        <span class="fw-semibold text-primary"><?= availabilityEscape($firstName) ?></span>
    </nav>
</header>

<?php require __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">
    <div class="pagetitle">
        <h1>Instructor Availability</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb"><li class="breadcrumb-item"><a href="dashboard.php">Home</a></li><li class="breadcrumb-item active">Instructor Availability</li></ol>
        </nav>
    </div>

    <section class="section">
        <p class="availability-intro">Set when instructors can teach or mark time periods they cannot teach. The scheduling workflow checks these periods when generating and reviewing timetables.</p>

        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= availabilityEscape($messageType) ?> alert-dismissible fade show" role="alert">
                <?= availabilityEscape($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card availability-card">
                    <div class="card-body">
                        <h2 class="h5 mb-2">Faculty availability and preferences</h2>
                        <?php if (!$subjects): ?><p role="alert">No subjects are mapped to active sections this semester. Check the active term and curriculum before scheduling.</p><?php endif; ?>
                        <p class="availability-help mb-4">Pick a subject, semester, and teaching days. Select a room for any day you want to book as a draft class. Leave the room blank to save availability only.</p>
                        <form method="post" id="add-availability">
                            <input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['instructor_availability_csrf']) ?>">
                            <input type="hidden" name="action" value="add">
                            <div class="mb-3">
                                <label class="form-label" for="instructor_id">Instructor</label>
                                <select class="form-select" id="instructor_id" name="instructor_id" required>
                                    <option value="">Select an instructor</option>
                                    <?php foreach ($instructors as $instructor): ?>
                                        <?php $instructorName = trim($instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '') . ' ' . $instructor['last_name']); ?>
                                        <option value="<?= (int)$instructor['id'] ?>" <?= (int)$instructor['id'] === (int)($_POST['instructor_id'] ?? $_GET['instructor_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($instructorName . (!empty($instructor['employee_number']) ? ' · ' . $instructor['employee_number'] : '')) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3" id="subject-field">
                                <label class="form-label" for="subject_id">Preferred subject this semester</label>
                                <select class="form-select" id="subject_id" name="subject_id" required>
                                    <option value=""><?= $subjects ? 'Choose a subject' : 'No subjects offered this semester' ?></option>
                                    <?php foreach ($subjects as $subject): ?>
                                        <option value="<?= (int)$subject['id'] ?>" <?= (int)$subject['id'] === (int)($_POST['subject_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($subject['subject_code'] . ' · ' . $subject['subject_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label" for="academic_year_id">Academic year</label>
                                    <select class="form-select" id="academic_year_id" name="academic_year_id" required>
                                        <option value="">Select year</option>
                                        <?php foreach ($years as $year): ?>
                                            <option value="<?= (int)$year['id'] ?>" selected><?= availabilityEscape($year['academic_year']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="semester_id">Semester</label>
                                    <select class="form-select" id="semester_id" name="semester_id" required>
                                        <option value="">Select semester</option>
                                        <?php foreach ($semesters as $semester): ?>
                                            <option value="<?= (int)$semester['id'] ?>" selected><?= availabilityEscape($semester['semester_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="availability">Time status</label>
                                <select class="form-select" id="availability" name="availability" required>
                                    <option value="AVAILABLE">Available</option>
                                    <option value="UNAVAILABLE" <?= ($_POST['availability'] ?? '') === 'UNAVAILABLE' ? 'selected' : '' ?>>Unavailable</option>
                                </select>
                            </div>
                            <fieldset class="mb-3">
                                <legend class="fs-6">Weekly teaching hours</legend>
                                <label for="preferred-date">Choose a date to select its weekday</label>
                                <input type="date" id="preferred-date" class="form-control">
                                <p class="availability-help">Hours repeat weekly for the semester. You can also select days below.</p>
                                <div class="d-flex gap-2 flex-wrap mb-2">
                                <?php foreach ($days as $day): ?>
                                    <input class="btn-check teaching-day" id="day-<?= $day ?>" name="days[]" value="<?= $day ?>"
                                           type="checkbox" aria-controls="hours-<?= $day ?>" <?= in_array($day, $formDays, true) ? 'checked' : '' ?>>
                                    <label class="btn btn-sm btn-outline-primary" for="day-<?= $day ?>"><?= ucfirst(strtolower($day)) ?></label>
                                <?php endforeach; ?>
                                </div>
                                <?php foreach ($days as $day): ?>
                                    <fieldset class="border rounded p-2 mt-3" id="hours-<?= $day ?>" hidden disabled>
                                        <legend class="fs-6"><?= ucfirst(strtolower($day)) ?></legend>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <label class="form-label" for="start-<?= $day ?>">From</label>
                                                <input class="form-control" type="time" id="start-<?= $day ?>" name="hours[<?= $day ?>][start]"
                                                       value="<?= availabilityEscape(is_string($_POST['hours'][$day]['start'] ?? null) ? $_POST['hours'][$day]['start'] : '') ?>" required>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label" for="end-<?= $day ?>">To</label>
                                                <input class="form-control" type="time" id="end-<?= $day ?>" name="hours[<?= $day ?>][end]"
                                                       value="<?= availabilityEscape(is_string($_POST['hours'][$day]['end'] ?? null) ? $_POST['hours'][$day]['end'] : '') ?>" required>
                                            </div>
                                            <div class="col-12 booking-room-field">
                                                <label class="form-label" for="room-<?= $day ?>">Room</label>
                                                <select class="form-select booking-room" id="room-<?= $day ?>" name="hours[<?= $day ?>][room_id]">
                                                    <option value="">Availability only</option>
                                                    <?php foreach ($rooms as $room): ?>
                                                        <option value="<?= (int)$room['id'] ?>" <?= (int)$room['id'] === (int)($_POST['hours'][$day]['room_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($room['room_code'] . ' · ' . $room['room_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </fieldset>
                            <div class="mb-3" id="booking-section-field" hidden>
                                <label class="form-label" for="booking-section">Class section</label>
                                <select class="form-select" id="booking-section" name="section_id" disabled>
                                    <option value="">Select the section to book</option>
                                    <?php foreach ($sections as $sectionOption): ?>
                                        <option value="<?= (int)$sectionOption['id'] ?>" <?= (int)$sectionOption['id'] === (int)($_POST['section_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($sectionOption['section_code']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> <span id="availability-save-label">Save time periods</span></button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card availability-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
                            <div><h2 class="h5 mb-1">Recorded availability</h2><p class="availability-help mb-0"><?= count($periods) ?> time period(s)</p></div>
                        </div>
                        <?php if (!$periods): ?>
                            <div class="alert alert-info mb-0">No availability periods have been entered. The scheduler will use instructors’ other scheduling constraints until periods are added.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table availability-table">
                                    <thead><tr><th>Instructor</th><th>Subject</th><th>Semester</th><th>Day</th><th>Time</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($periods as $period): ?>
                                        <?php $instructorName = trim($period['first_name'] . ' ' . ($period['middle_name'] ?? '') . ' ' . $period['last_name']); $isAvailable = strtoupper((string)$period['availability']) === 'AVAILABLE'; ?>
                                        <tr>
                                            <td><strong><?= availabilityEscape($instructorName) ?></strong><?php if (!empty($period['employee_number'])): ?><div class="small text-muted"><?= availabilityEscape($period['employee_number']) ?></div><?php endif; ?></td>
                                            <td><?= availabilityEscape($period['subject_code'] ? $period['subject_code'] . ' · ' . $period['subject_name'] : 'All subjects') ?></td>
                                            <td><?= availabilityEscape($period['academic_year'] ? $period['academic_year'] . ' · ' . $period['semester_name'] : 'All semesters') ?></td>
                                            <td><?= availabilityEscape(ucwords(strtolower((string)$period['day_of_week']))) ?></td>
                                            <td><?= availabilityEscape(date('g:i A', strtotime((string)$period['start_time']))) ?>–<?= availabilityEscape(date('g:i A', strtotime((string)$period['end_time']))) ?></td>
                                            <td><span class="availability-type <?= $isAvailable ? 'available' : 'unavailable' ?>"><?= $isAvailable ? 'Available' : 'Unavailable' ?></span></td>
                                            <td class="text-end">
                                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this instructor time period?');">
                                                    <input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['instructor_availability_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int)$period['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove time period"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Remove</span></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<footer id="footer" class="footer">
    <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
<script>
const form = document.getElementById('add-availability');
const instructor = document.getElementById('instructor_id');
const timeStatus = document.getElementById('availability');
document.getElementById('preferred-date').addEventListener('change', function () {
    this.setCustomValidity(''); if (!this.valueAsDate) return;
    const day = this.valueAsDate.getUTCDay();
    this.setCustomValidity(day === 0 ? 'Choose Monday through Saturday.' : '');
    if (!day) { this.reportValidity(); return; }
    const box = document.querySelectorAll('.teaching-day')[day - 1];
    if (!box.checked) box.click();
    document.getElementById('start-' + box.value).focus();
});
const subject = document.getElementById('subject_id');
const subjectField = document.getElementById('subject-field');
const days = [...form.querySelectorAll('.teaching-day')];
const sectionField = document.getElementById('booking-section-field');
const sectionSelect = document.getElementById('booking-section');
const saveLabel = document.getElementById('availability-save-label');

function updateFields() {
    subjectField.hidden = timeStatus.value === 'UNAVAILABLE';
    subject.disabled = subjectField.hidden || !instructor.value;
    let hasRoomBooking = false;
    days.forEach((day) => {
        const hours = document.getElementById(day.getAttribute('aria-controls'));
        const room = hours.querySelector('.booking-room');
        hours.hidden = !day.checked;
        hours.disabled = !day.checked;
        hours.querySelector('.booking-room-field').hidden = subjectField.hidden;
        room.disabled = subjectField.hidden || !day.checked;
        if (!room.disabled && room.value) hasRoomBooking = true;
    });
    sectionField.hidden = !hasRoomBooking;
    sectionSelect.disabled = !hasRoomBooking;
    sectionSelect.required = hasRoomBooking;
    saveLabel.textContent = hasRoomBooking ? 'Save draft classes' : 'Save time periods';
    form.querySelector('button[type="submit"]').disabled = !days.some((day) => day.checked);
}

form.addEventListener('change', updateFields);
updateFields();
</script>
</body>
</html>
