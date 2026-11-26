<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Manila');

function availabilityEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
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
            $day = strtoupper(trim((string)($_POST['day_of_week'] ?? '')));
            $start = trim((string)($_POST['start_time'] ?? ''));
            $end = trim((string)($_POST['end_time'] ?? ''));
            $type = strtoupper(trim((string)($_POST['availability'] ?? '')));

            if (!$instructorId || $instructorId < 1) {
                throw new RuntimeException('Choose an instructor.');
            }
            if (!in_array($day, $days, true)) {
                throw new RuntimeException('Choose a valid day of the week.');
            }
            if (!in_array($type, $availabilityTypes, true)) {
                throw new RuntimeException('Choose whether the instructor is available or unavailable.');
            }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) || $end <= $start) {
                throw new RuntimeException('Enter a valid time range. The end time must be later than the start time.');
            }

            $instructorCheck = $pdo->prepare("SELECT id FROM instructors WHERE id = ? AND status = 'ACTIVE'");
            $instructorCheck->execute([(int)$instructorId]);
            if (!$instructorCheck->fetchColumn()) {
                throw new RuntimeException('Choose an active instructor.');
            }

            $existing = $pdo->prepare('SELECT start_time, end_time FROM instructor_availability WHERE instructor_id = ? AND UPPER(day_of_week) = ?');
            $existing->execute([(int)$instructorId, $day]);
            foreach ($existing->fetchAll(PDO::FETCH_ASSOC) as $period) {
                $existingStart = substr((string)$period['start_time'], 0, 5);
                $existingEnd = substr((string)$period['end_time'], 0, 5);
                if ($start < $existingEnd && $end > $existingStart) {
                    throw new RuntimeException('This time range overlaps another availability record for that instructor and day.');
                }
            }

            $insert = $pdo->prepare('INSERT INTO instructor_availability (instructor_id, day_of_week, start_time, end_time, availability) VALUES (?, ?, ?, ?, ?)');
            $insert->execute([(int)$instructorId, $day, $start, $end, $type]);
            $_SESSION['instructor_availability_flash'] = [
                'type' => 'success',
                'message' => $type === 'AVAILABLE' ? 'Available time added.' : 'Unavailable time added.'
            ];
        } else {
            throw new RuntimeException('Choose a valid action.');
        }

        header('Location: instructor-availability.php');
        exit;
    } catch (Throwable $exception) {
        $message = $exception->getMessage();
        $messageType = 'danger';
    }
}

if (isset($_SESSION['instructor_availability_flash'])) {
    $message = (string)($_SESSION['instructor_availability_flash']['message'] ?? '');
    $messageType = (string)($_SESSION['instructor_availability_flash']['type'] ?? 'success');
    unset($_SESSION['instructor_availability_flash']);
}

$instructors = adminPreparedQuery($pdo, "SELECT id, employee_number, first_name, middle_name, last_name FROM instructors WHERE status = 'ACTIVE' ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_ASSOC);
$periods = adminPreparedQuery($pdo, "
    SELECT ia.id, ia.instructor_id, ia.day_of_week, ia.start_time, ia.end_time, ia.availability,
           i.employee_number, i.first_name, i.middle_name, i.last_name
    FROM instructor_availability ia
    INNER JOIN instructors i ON i.id = ia.instructor_id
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
                        <h2 class="h5 mb-2">Add a time period</h2>
                        <p class="availability-help mb-4">Available periods limit the scheduler to the instructor’s listed windows for that day. Unavailable periods block overlapping classes.</p>
                        <form method="post" id="add-availability">
                            <input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['instructor_availability_csrf']) ?>">
                            <input type="hidden" name="action" value="add">
                            <div class="mb-3">
                                <label class="form-label" for="instructor_id">Instructor</label>
                                <select class="form-select" id="instructor_id" name="instructor_id" required>
                                    <option value="">Select an instructor</option>
                                    <?php foreach ($instructors as $instructor): ?>
                                        <?php $instructorName = trim($instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '') . ' ' . $instructor['last_name']); ?>
                                        <option value="<?= (int)$instructor['id'] ?>" <?= (int)$instructor['id'] === (int)($_GET['instructor_id'] ?? 0) ? 'selected' : '' ?>><?= availabilityEscape($instructorName . (!empty($instructor['employee_number']) ? ' · ' . $instructor['employee_number'] : '')) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="day_of_week">Day</label>
                                <select class="form-select" id="day_of_week" name="day_of_week" required>
                                    <option value="">Select a day</option>
                                    <?php foreach ($days as $day): ?>
                                        <option value="<?= availabilityEscape($day) ?>"><?= availabilityEscape(ucwords(strtolower($day))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label" for="start_time">From</label>
                                    <input class="form-control" id="start_time" name="start_time" type="time" required>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="end_time">To</label>
                                    <input class="form-control" id="end_time" name="end_time" type="time" required>
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="form-label" for="availability">Time status</label>
                                <select class="form-select" id="availability" name="availability" required>
                                    <option value="AVAILABLE">Available</option>
                                    <option value="UNAVAILABLE">Unavailable</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add time period</button>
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
                                    <thead><tr><th>Instructor</th><th>Day</th><th>Time</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($periods as $period): ?>
                                        <?php $instructorName = trim($period['first_name'] . ' ' . ($period['middle_name'] ?? '') . ' ' . $period['last_name']); $isAvailable = strtoupper((string)$period['availability']) === 'AVAILABLE'; ?>
                                        <tr>
                                            <td><strong><?= availabilityEscape($instructorName) ?></strong><?php if (!empty($period['employee_number'])): ?><div class="small text-muted"><?= availabilityEscape($period['employee_number']) ?></div><?php endif; ?></td>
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
</body>
</html>
