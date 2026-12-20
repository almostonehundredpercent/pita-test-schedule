<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';


require_once __DIR__ . '/scheduling-term.php';
$term = currentSchedulingTerm($pdo);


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
            $delete = $pdo->prepare('DELETE FROM instructor_availability WHERE id = ? AND ((academic_year_id = ? AND semester_id = ?) OR (academic_year_id IS NULL AND semester_id IS NULL)) RETURNING instructor_id');
            $delete->execute([(int)$id, $term['year_id'] ?? 0, $term['semester_id'] ?? 0]);
            $instructorId = (int)$delete->fetchColumn();
            if (!$instructorId) throw new RuntimeException('This period has already been removed or the active term changed. Check the current hours.');
            $_SESSION['instructor_availability_flash'] = ['type' => 'success', 'message' => 'Availability record removed.'];
        } elseif ($action === 'add') {
            $instructorId = filter_var($_POST['instructor_id'] ?? null, FILTER_VALIDATE_INT);
            $yearId = filter_var($_POST['academic_year_id'] ?? null, FILTER_VALIDATE_INT);
            $semesterId = filter_var($_POST['semester_id'] ?? null, FILTER_VALIDATE_INT);
            $type = (string)($_POST['availability'] ?? '');
            $selectedDays = $_POST['days'] ?? [];
            $hours = $_POST['hours'] ?? [];
            if (!$instructorId || !$term || $yearId !== (int)$term['year_id'] || $semesterId !== (int)$term['semester_id']) {
                throw new RuntimeException('Select a faculty member and activate the academic year and semester.');
            }
            if (!in_array($type, $availabilityTypes, true) || !is_array($selectedDays) || !$selectedDays || !is_array($hours)) {
                throw new RuntimeException('Choose a time status and at least one teaching day.');
            }

            $newPeriods = [];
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
            }
            $pdo->beginTransaction();
            $instructorCheck = $pdo->prepare("SELECT id FROM instructors WHERE id = ? AND status = 'ACTIVE' FOR UPDATE");
            $instructorCheck->execute([$instructorId]);
            if (!$instructorCheck->fetchColumn()) {
                throw new RuntimeException('Choose an active instructor.');
            }

            $overlap = $pdo->prepare('SELECT id FROM instructor_availability WHERE instructor_id = ? AND academic_year_id = ? AND semester_id = ? AND subject_id IS NULL AND availability = ? AND UPPER(day_of_week) = ? AND start_time < CAST(? AS TIME) AND end_time > CAST(? AS TIME)');
            $insert = $pdo->prepare('INSERT INTO instructor_availability (instructor_id, academic_year_id, semester_id, day_of_week, start_time, end_time, availability) VALUES (?, ?, ?, ?, ?, ?, ?)');
            foreach ($newPeriods as $day => [$start,$end]) {
                $overlap->execute([$instructorId,$yearId,$semesterId,$type,$day,$end,$start]);
                if ($overlap->fetchColumn()) throw new RuntimeException('That period overlaps saved hours on '.ucfirst(strtolower($day)).'.');
                $insert->execute([$instructorId,$yearId,$semesterId,$day,$start,$end,$type]);
            }
            $pdo->commit();
            $_SESSION['instructor_availability_flash'] = ['type'=>'success','message'=>'Weekly hours saved. Choose subject preferences separately.'];
        } else {
            throw new RuntimeException('Choose a valid action.');
        }

        header('Location: instructor-availability.php?instructor_id=' . $instructorId);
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=3" rel="stylesheet">
    <link rel="stylesheet" href="/css/faculty-hours.css?v=4">
</head>
<body>
<?php
$adminBreadcrumbPage = 'Faculty hours';
$adminBreadcrumbHref = 'dashboard.php';
$adminHeaderName = $firstName;
require __DIR__ . '/includes/admin-header.php';
?>

<main id="main" class="main faculty-hours-page">
    <h1 class="faculty-hours-title">Faculty hours</h1>

    <section class="section">
        <p class="availability-intro">Set when instructors can teach or mark time periods they cannot teach. The scheduling workflow checks these periods when generating and reviewing timetables.</p>

        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= availabilityEscape($messageType) ?> alert-dismissible fade show" role="alert">
                <?= availabilityEscape($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="faculty-hours-layout">
            <section class="faculty-hours-panel faculty-hours-editor" aria-labelledby="weekly-availability-title">
                        <h2 id="weekly-availability-title">Weekly availability</h2>
                        <p class="availability-help">Save hours, then <a id="faculty-link" href="faculty-preferences">choose preferred subjects</a>.</p>
                        <form method="post" id="add-availability">
                            <input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['instructor_availability_csrf']) ?>">
                            <input type="hidden" name="action" value="add">
                            <div class="faculty-hours-field">
                                <label class="form-label" for="instructor_id">Instructor</label>
                                <select class="form-select" id="instructor_id" name="instructor_id" required>
                                    <option value="">Select an instructor</option>
                                    <?php foreach ($instructors as $instructor): ?>
                                        <?php $instructorName = trim($instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '') . ' ' . $instructor['last_name']); ?>
                                        <option value="<?= (int)$instructor['id'] ?>" <?= (int)$instructor['id'] === (int)($_POST['instructor_id'] ?? $_GET['instructor_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($instructorName . (!empty($instructor['employee_number']) ? ' · ' . $instructor['employee_number'] : '')) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="faculty-hours-pair"><div>
                                    <label class="form-label" for="academic_year_id">Academic year</label>
                                    <select class="form-select" id="academic_year_id" name="academic_year_id" required>
                                        <option value="">Select year</option>
                                        <?php foreach ($years as $year): ?>
                                            <option value="<?= (int)$year['id'] ?>" selected><?= availabilityEscape($year['academic_year']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="semester_id">Semester</label>
                                    <select class="form-select" id="semester_id" name="semester_id" required>
                                        <option value="">Select semester</option>
                                        <?php foreach ($semesters as $semester): ?>
                                            <option value="<?= (int)$semester['id'] ?>" selected><?= availabilityEscape(strtolower($semester['semester_name'])) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="faculty-hours-field">
                                <label class="form-label" for="availability">Time status</label>
                                <select class="form-select" id="availability" name="availability" required>
                                    <option value="AVAILABLE">Available</option>
                                    <option value="UNAVAILABLE" <?= ($_POST['availability'] ?? '') === 'UNAVAILABLE' ? 'selected' : '' ?>>Unavailable</option>
                                </select>
                            </div>
                            <fieldset class="faculty-hours-week">
                                <legend>Weekly teaching hours</legend>
                                <p class="availability-help">Select every teaching day. This term’s hours replace the weekly defaults. Blocked times still apply.</p>
                                <details class="faculty-date-disclosure">
                                    <summary>Find a weekday by date</summary>
                                    <label for="preferred-date" class="small mt-2">Selects a repeating weekday for the semester.</label>
                                    <input type="date" id="preferred-date" class="form-control">
                                </details>
                                <div class="faculty-weekdays">
                                <?php foreach ($days as $day): ?>
                                    <input class="btn-check teaching-day" id="day-<?= $day ?>" name="days[]" value="<?= $day ?>"
                                           type="checkbox" hidden aria-controls="hours-<?= $day ?>" <?= in_array($day, $formDays, true) ? 'checked' : '' ?>>
                                    <button type="button" class="faculty-weekday-chip" data-weekday-input="day-<?= $day ?>" aria-controls="hours-<?= $day ?>" aria-pressed="<?= in_array($day, $formDays, true) ? 'true' : 'false' ?>"><?= ucfirst(strtolower($day)) ?></button>
                                <?php endforeach; ?>
                                </div>
                                <?php foreach ($days as $day): ?>
                                    <fieldset class="faculty-day-hours" id="hours-<?= $day ?>" hidden disabled>
                                        <legend><?= ucfirst(strtolower($day)) ?></legend>
                                        <div class="faculty-hours-pair">
                                            <div>
                                                <label class="form-label" for="start-<?= $day ?>">From</label>
                                                <input class="form-control" type="time" id="start-<?= $day ?>" name="hours[<?= $day ?>][start]"
                                                       value="<?= availabilityEscape(is_string($_POST['hours'][$day]['start'] ?? null) ? $_POST['hours'][$day]['start'] : '') ?>" required>
                                            </div>
                                            <div>
                                                <label class="form-label" for="end-<?= $day ?>">To</label>
                                                <input class="form-control" type="time" id="end-<?= $day ?>" name="hours[<?= $day ?>][end]"
                                                       value="<?= availabilityEscape(is_string($_POST['hours'][$day]['end'] ?? null) ? $_POST['hours'][$day]['end'] : '') ?>" required>
                                            </div>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                                <button class="btn btn-sm btn-outline-primary mt-2" type="button" id="copy-hours" hidden>Copy hours to blank days</button>
                                <div class="small text-muted mt-2" id="hours-summary" role="status"></div>
                            </fieldset>
                            <div class="faculty-save">
                                <p id="availability-save-help" class="availability-help" aria-live="polite" hidden></p>
                                <button type="submit" class="btn faculty-save-button" aria-describedby="availability-save-help"><span id="availability-save-label">Save time periods</span></button>
                            </div>
                        </form>
            </section>

            <section class="faculty-hours-panel faculty-hours-records" aria-labelledby="recorded-availability-title">
                        <h2 id="recorded-availability-title">Recorded availability</h2>
                        <p id="period-count" role="status" class="availability-help"><?= count($periods) ?> time period(s)</p>
                        <p id="availability-empty" class="faculty-hours-empty"<?= $periods ? ' hidden' : '' ?>>No availability periods have been entered. Enter available hours before generating a timetable.</p>
                        <?php if ($periods): ?>
                                <div class="faculty-records-scroll" role="region" tabindex="0" aria-labelledby="recorded-availability-title">
                                <table class="table availability-table" role="table" aria-labelledby="recorded-availability-title">
                                    <colgroup><col><col><col><col><col><col><col></colgroup>
                                    <thead role="rowgroup"><tr role="row"><th scope="col">Instructor</th><th scope="col">Subject</th><th scope="col">Semester</th><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Status</th><th scope="col" class="text-end">Action</th></tr></thead>
                                    <tbody role="rowgroup">
                                    <?php foreach ($periods as $period): ?>
                                        <?php
                                        $instructorName = trim($period['first_name'] . ' ' . ($period['middle_name'] ?? '') . ' ' . $period['last_name']);
                                        $isAvailable = strtoupper((string)$period['availability']) === 'AVAILABLE';
                                        $subject = $period['subject_code'] ? $period['subject_code'] . ' · ' . $period['subject_name'] : 'All subjects';
                                        $semester = $period['academic_year'] ? $period['academic_year'] . ' · ' . strtolower($period['semester_name']) : 'All semesters';
                                        $shortSemester = preg_replace('/\bsemester$/i', 'sem.', $semester);
                                        $dayLabel = ucwords(strtolower((string)$period['day_of_week']));
                                        $timeLabel = date('g:i A', strtotime((string)$period['start_time'])) . '–' . date('g:i A', strtotime((string)$period['end_time']));
                                        ?>
                                        <tr role="row" data-faculty="<?= (int)$period['instructor_id'] ?>">
                                            <td role="cell" class="faculty-person"><div><strong><?= availabilityEscape($instructorName) ?></strong><?php if (!empty($period['employee_number'])): ?><div class="faculty-employee-number"><?= availabilityEscape($period['employee_number']) ?></div><?php endif; ?></div></td>
                                            <td role="cell" class="faculty-subject"><span title="<?= availabilityEscape($subject) ?>"><?= availabilityEscape($subject) ?></span></td>
                                            <td role="cell" class="faculty-semester"><span title="<?= availabilityEscape($semester) ?>" aria-label="<?= availabilityEscape($semester) ?>"><?= availabilityEscape($shortSemester) ?></span></td>
                                            <td role="cell" class="faculty-day"><?= availabilityEscape($dayLabel) ?></td>
                                            <td role="cell" class="faculty-time"><?= availabilityEscape($timeLabel) ?></td>
                                            <td role="cell" class="faculty-status"><span class="faculty-status-label <?= $isAvailable ? 'available' : 'unavailable' ?>"><?= $isAvailable ? 'Available' : 'Unavailable' ?></span></td>
                                            <td role="cell" class="text-end faculty-action">
                                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this instructor time period?');">
                                                    <input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['instructor_availability_csrf']) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int)$period['id'] ?>">
                                                    <button type="submit" class="btn faculty-delete" aria-label="<?= availabilityEscape('Delete period for ' . $instructorName . ', ' . $dayLabel . ' ' . $timeLabel) ?>"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Remove</span></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                                </div>
                        <?php endif; ?>
            </section>
        </div>
    </section>
</main>

<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
<script>

document.getElementById('preferred-date').addEventListener('change', function () {
    this.setCustomValidity(''); if (!this.valueAsDate) return;
    const day = this.valueAsDate.getUTCDay();
    this.setCustomValidity(day === 0 ? 'Choose Monday through Saturday.' : '');
    if (!day) { this.reportValidity(); this.value = ''; this.setCustomValidity(''); return; }
    const box = document.querySelectorAll('.teaching-day')[day - 1];
    if (!box.checked) box.click();
    document.getElementById('start-' + box.value).focus();
});
const days = [...document.querySelectorAll('.teaching-day')];
const faculty = document.getElementById('instructor_id');
const rows = [...document.querySelectorAll('tr[data-faculty]')];
const availabilityScroll = document.querySelector('.faculty-records-scroll');
const availabilityTable = availabilityScroll?.querySelector('.availability-table');
const visibleRowLimit = 10;
let lastVisibleRow;

function sizeRecordedAvailability() {
    if (!lastVisibleRow) {
        availabilityScroll?.style.removeProperty('--faculty-records-height');
        return;
    }
    const height = lastVisibleRow.getBoundingClientRect().bottom - availabilityTable.getBoundingClientRect().top;
    availabilityScroll.style.setProperty('--faculty-records-height', Math.ceil(height) + 'px');
}

const availabilityResize = availabilityTable && 'ResizeObserver' in window
    ? new ResizeObserver(sizeRecordedAvailability)
    : null;
const availabilityEmpty = document.getElementById('availability-empty');
function showFaculty() {
    document.getElementById('faculty-link').href = 'faculty-preferences' + (faculty.value ? '?faculty=' + faculty.value : '');
    rows.forEach(row => row.hidden = !!faculty.value && row.dataset.faculty !== faculty.value);
    const matchingRows = rows.filter(row => !row.hidden);
    const count = matchingRows.length;
    if (availabilityScroll) {
        availabilityScroll.hidden = count === 0;
        availabilityScroll.scrollTop = 0;
        lastVisibleRow = matchingRows[visibleRowLimit - 1];
        availabilityResize?.disconnect();
        if (lastVisibleRow && availabilityResize) {
            availabilityResize.observe(availabilityTable.tHead);
            matchingRows.slice(0, visibleRowLimit).forEach(row => availabilityResize.observe(row));
        }
        sizeRecordedAvailability();
    }
    availabilityEmpty.hidden = count > 0;
    document.getElementById('period-count').textContent = count + (count === 1 ? ' saved period' : ' saved periods') +
        (faculty.value ? ' · ' + faculty.selectedOptions[0].textContent.trim() : ' · All instructors');
}
faculty.addEventListener('change', showFaculty);
showFaculty();
const copy = document.getElementById('copy-hours');
function selectedHours() {
    return days.filter(day => day.checked).map(day => ({
        name: day.value.slice(0,3),
        start: document.getElementById('start-' + day.value),
        end: document.getElementById('end-' + day.value)
    }));
}
const complete = h => h.start.value && h.end.value > h.start.value;
const blank = h => !h.start.value && !h.end.value;
function summarizeHours() {
    const hours = selectedHours();
    const source = hours.find(complete);
    copy.hidden = !source || !hours.some(blank);
    if (source) copy.textContent = 'Copy ' + source.name + ' hours to blank days';
    document.getElementById('hours-summary').textContent = hours.length
        ? hours.filter(complete).length + ' of ' + hours.length + ' selected days ready' : '';
}
copy.addEventListener('click', () => {
    const hours = selectedHours();
    const source = hours.find(complete);
    if (!source) return;
    hours.filter(blank).forEach(h => {
        h.start.value = source.start.value;
        h.end.value = source.end.value;
    });
    summarizeHours();
});
const availabilityForm = document.getElementById('add-availability');
const saveButton = availabilityForm.querySelector('button[type="submit"]');
const saveHelp = document.getElementById('availability-save-help');
function updateSaveState() {
    const hasDay = days.some(day => day.checked);
    const hasPeriod = availabilityForm.elements.academic_year_id.value && availabilityForm.elements.semester_id.value;
    const missing = !faculty.value && !hasDay ? 'Select an instructor and at least one day.'
        : !faculty.value ? 'Select an instructor.'
        : !hasDay ? 'Select at least one day.'
        : !hasPeriod ? 'Select an academic year and semester.'
        : '';
    saveButton.disabled = Boolean(missing);
    saveHelp.hidden = !missing;
    saveHelp.textContent = missing;
}
availabilityForm.addEventListener('input', summarizeHours);
availabilityForm.addEventListener('change', updateSaveState);
function updateFields() {
    summarizeHours();
    days.forEach(day => {
        const field = document.getElementById('hours-' + day.value);
        field.hidden = field.disabled = !day.checked;
    });
    updateSaveState();
}
document.querySelectorAll('[data-weekday-input]').forEach(button => {
    const day = document.getElementById(button.dataset.weekdayInput);
    button.addEventListener('click', () => day.click());
    day.addEventListener('change', () => button.setAttribute('aria-pressed', String(day.checked)));
});
days.forEach(day => day.addEventListener('change', updateFields));
updateFields();
</script>
</body>
</html>
