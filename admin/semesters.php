<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';

require_once __DIR__.'/semester-years.php';
require_once __DIR__.'/scheduling-term.php';

date_default_timezone_set('Asia/Manila');

function semesterEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$messageType = 'success';
if (empty($_SESSION['semester_admin_csrf'])) {
    $_SESSION['semester_admin_csrf'] = bin2hex(random_bytes(32));
}

function semesterRedirect(): never
{
    header('Location: semesters.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['semester_admin_csrf'], $token)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action==='calendar') {
            $year=(int)($_POST['year_id'] ?? 0);
            if ($year < 1) throw new RuntimeException('Select an academic year.');
            $semester=(int)($_POST['semester_id'] ?? 0);
            $code=$_POST['curriculum_code'] ?? '';
            $start=(string)($_POST['start_date'] ?? '');
            $end=(string)($_POST['end_date'] ?? '');
            foreach ([$start,$end] as $date) {
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) {
                    throw new RuntimeException('Choose valid start and end dates.');
                }
            }
            if ($start>$end) throw new RuntimeException('The end date must be on or after the start date.');
            if (!in_array($code,['1ST','2ND','SUMMER'],true)) throw new RuntimeException('Choose the curriculum semester.');
            beginTermChange($pdo);
            $linked=false;
            foreach (semesterRecords($pdo) as $record) {
                if ((int)$record['id']===$semester && (int)$record['year_id']===$year) $linked=true;
            }
            if (!$linked) throw new RuntimeException('Link this semester to the year first.');
            if (!databaseTableProbe($pdo,'scheduling_calendar')->fetchColumn()) {
                $pdo->exec(file_get_contents(__DIR__.'/../database/migrations/2026-12-21-term-calendar.sql'));
            }
            $pdo->exec('LOCK TABLE scheduling_calendar IN SHARE ROW EXCLUSIVE MODE');
            $check=$pdo->prepare("SELECT ay.start_date,ay.end_date FROM academic_years ay CROSS JOIN semesters s
                WHERE ay.id=? AND s.id=? AND ay.status <> 'CLOSED' FOR UPDATE OF ay,s");
            $check->execute([$year,$semester]);
            $bounds=$check->fetch(PDO::FETCH_ASSOC);
            if (!$bounds || ($bounds['start_date'] && $start<$bounds['start_date']) || ($bounds['end_date'] && $end>$bounds['end_date'])) {
                throw new RuntimeException('Choose dates inside the selected academic year.');
            }
            $existing=null;
            $calendar = schedulingCalendar($pdo);
            $today = schoolDate();
            if (!$calendar && currentSchedulingTerm($pdo, $today, []) && ($start>$today || $end<$today)) {
                throw new RuntimeException('Set dates covering today for the current semester first. Then add future or past semesters.');
            }
            foreach ($calendar as $row) {
                if (calendarKey($row)==="$year-$semester") { $existing=$row; continue; }
                if ($row['start_date']<=$end && $start<=$row['end_date']) throw new RuntimeException('Dates overlap '.$row['semester_name'].' in '.$row['academic_year'].'. Both boundary dates count.');
                if ((int)$row['year_id']===$year && $row['curriculum_code']===$code) throw new RuntimeException('That curriculum semester is already scheduled for this year.');
            }
            if (($existing ? calendarKey($existing).'|'.$existing['start_date'].'|'.$existing['end_date'].'|'.$existing['curriculum_code'] : '') !== ($_POST['original'] ?? '')) {
                throw new RuntimeException('This semester already has dates or was changed. Use Edit dates on the latest row.');
            }
            $previousCode = $existing['curriculum_code'] ?? null;
            if ($previousCode===null) {
                $label=$pdo->prepare('SELECT semester_name FROM semesters WHERE id=?');
                $label->execute([$semester]);
                $previousCode=semesterCodes((string)$label->fetchColumn())[0];
            }
            if ($previousCode!==$code && $previousCode!=='__NO_TERM__') {
                $used=$pdo->prepare('SELECT 1 FROM schedules WHERE academic_year_id=? AND semester_id=? LIMIT 1');
                $used->execute([$year,$semester]);
                if ($used->fetchColumn()) throw new RuntimeException('This term already has classes. Its curriculum cannot be reassigned.');
            }
            $save=$pdo->prepare('INSERT INTO scheduling_calendar (academic_year_id,semester_id,curriculum_code,start_date,end_date)
                VALUES (?,?,?,?,?) ON CONFLICT (academic_year_id,semester_id) DO UPDATE SET curriculum_code=excluded.curriculum_code,start_date=excluded.start_date,end_date=excluded.end_date');
            $save->execute([$year,$semester,$code,$start,$end]);
            saveYearLink($pdo,$year,$semester);
            $pdo->commit();
            $_SESSION['semester_admin_flash']=['message'=>'Dates saved. The timetable now follows the calendar.','type'=>'success'];
            semesterRedirect();
        }
        changeSemester($pdo,$_POST);
        $_SESSION['semester_admin_flash'] = [
            'message' => $action==='delete' ? 'Semester removed.' : 'Semester saved for the selected academic year.',
            'type' => 'success'
        ];
        semesterRedirect();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $exception instanceof PDOException ? 'Cannot save the semester. Check the linked records and database setup.' : $exception->getMessage();
        $messageType = 'danger';
    }
}

if (isset($_SESSION['semester_admin_flash'])) {
    $message = (string)($_SESSION['semester_admin_flash']['message'] ?? '');
    $messageType = (string)($_SESSION['semester_admin_flash']['type'] ?? 'success');
    unset($_SESSION['semester_admin_flash']);
}

$semesters = semesterRecords($pdo);
$dated=[];
foreach (schedulingCalendar($pdo) as $period) $dated[calendarKey($period)]=$period;
$currentKey=calendarKey(currentSchedulingTerm($pdo,null,$dated));
$academicYears = $pdo->query('SELECT id, academic_year, status FROM academic_years ORDER BY academic_year DESC')->fetchAll(PDO::FETCH_ASSOC);
$editId = (int)($_GET['edit'] ?? 0);
$editYear = (int)($_GET['year'] ?? 0);
$editingSemester = null;
foreach ($semesters as $semester) {
    if ((int)$semester['id'] === $editId && (int)$semester['year_id'] === $editYear) {
        $editingSemester = $semester;
        break;
    }
}
$selectedYearId = (int)($editingSemester['year_id'] ?? $_POST['academic_year_id'] ?? 0);
$names = array_column($semesters,'semester_name','id');
$currentPage = basename($_SERVER['PHP_SELF']);
$fullname = (string)($_SESSION['fullname'] ?? $_SESSION['username'] ?? 'Administrator');
$firstName = preg_split('/\s+/', trim($fullname))[0] ?? $fullname;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="/img/pita.ico">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Semesters | PITA Smart Scheduler</title>
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.min.css" rel="stylesheet">
    <style>
        .semester-card { border:1px solid #e5eaf2; border-radius:14px; box-shadow:0 8px 24px rgba(1,41,112,.05); }
        .semester-card .card-body { padding:22px; }
        .semester-intro { color:#5b6b82; margin-bottom:20px; }
        .semester-status { display:inline-flex; border-radius:999px; padding:5px 10px; font-size:12px; font-weight:700; }
        .semester-status.active { background:#e8f7ef; color:#167244; }
        .semester-status.inactive { background:#eef2f8; color:#58677e; }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>
<body>

<?php require __DIR__ . '/includes/admin-header.php'; ?>

<main id="main" class="main">
    <div class="pagetitle">
        <h1>Semester Management</h1>
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="dashboard.php">Home</a></li><li class="breadcrumb-item active">Semesters</li></ol></nav>
    </div>
    <section class="section">
        <p class="semester-intro">Add the same semester to another academic year by selecting its name and the new year. Only one term can be active.</p>
        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= semesterEscape($messageType) ?> alert-dismissible fade show" role="alert">
                <?= semesterEscape($message) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card semester-card"><div class="card-body">
                    <h2 class="h5 mb-3"><?= $editingSemester ? 'Edit semester' : 'Add semester' ?></h2>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="original_year" value="<?= (int)($editingSemester['year_id'] ?? 0) ?>">
                        <datalist id="semester-names"><?php foreach ($names as $name): ?><option value="<?= semesterEscape($name) ?>"></option><?php endforeach; ?></datalist>
                        <input type="hidden" name="id" value="<?= (int)($editingSemester['id'] ?? 0) ?>">
                        <div class="mb-3"><label class="form-label" for="semester_name">Semester name</label><input class="form-control" id="semester_name" name="semester_name" list="semester-names" maxlength="100" required value="<?= semesterEscape($editingSemester['semester_name'] ?? $_POST['semester_name'] ?? '') ?>" placeholder="e.g. 1st Semester"></div>
                        <div class="mb-3">
                            <label class="form-label" for="academic_year_id">Academic year</label>
                            <select class="form-select" id="academic_year_id" name="academic_year_id" required aria-describedby="semester-year-help">
                                <?php if (empty($editingSemester['year_id'])): ?><option value="">Choose an academic year</option><?php endif; ?>
                                <?php foreach ($academicYears as $year): if (!empty($editingSemester['year_id']) && $selectedYearId!==(int)$year['id']) continue; ?>
                                    <option value="<?= (int)$year['id'] ?>" <?= $selectedYearId === (int)$year['id'] ? 'selected' : '' ?>><?= semesterEscape($year['academic_year']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" id="semester-year-help">Setting the semester to Active also activates the selected year. <a href="academic-years.php">Manage academic years</a></div>
                        </div>
                        <?php if ($dated): ?>
                        <input type="hidden" name="status" value="<?= semesterEscape($editingSemester['status'] ?? 'INACTIVE') ?>">
                        <p>Semester dates determine the active term. Use Set dates in the list.</p>
                        <?php else: ?>
                        <div class="mb-4"><label class="form-label" for="status">Status</label><select class="form-select" name="status" id="status"><option value="ACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? '')) === 'ACTIVE' ? 'selected' : '' ?>>Active</option><option value="INACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? 'INACTIVE')) === 'INACTIVE' ? 'selected' : '' ?>>Inactive</option></select><div class="form-text">Only one semester can be active at a time.</div></div>
                        <?php endif ?>
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i><?= $editingSemester ? 'Save changes' : 'Add semester' ?></button>
                        <?php if ($editingSemester): ?><a class="btn btn-link w-100 mt-2" href="semesters.php">Cancel edit</a><?php endif; ?>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="card semester-card"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">Semester records</h2><span class="text-muted small"><?= count($semesters) ?> total</span></div>
                    <?php if (!$semesters): ?><div class="alert alert-info mb-0">No semester records yet. Add a semester to start scheduling.</div>
                    <?php else: ?><div class="table-responsive"><table class="table align-middle">
                        <thead><tr><th>Semester</th><th>Academic year</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody><?php foreach ($semesters as $semester): $key=$semester['year_id'].'-'.$semester['id'];
                            $active=$key===$currentKey;
                            $dates=$dated[$key] ?? null; ?>
                            <tr><td class="fw-semibold"><?= semesterEscape($semester['semester_name']) ?>
                                </td><td><?= semesterEscape($semester['academic_year'] ?? 'Not assigned') ?>
                            <?php if ($semester['year_id']): ?>
                            <details class="mt-1">
                                <summary class="text-primary"><?= $dates ? semesterEscape($dates['start_date'].' to '.$dates['end_date']).' · Edit dates' : 'Set dates' ?></summary>
                                <form method="post" class="py-2" style="min-width:180px">
                                    <?php if (!$dated): ?><p class="small">Save the current semester first. Once dates are saved, only a semester covering today is active.</p><?php endif ?>
                                    <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                                    <input type="hidden" name="action" value="calendar">
                                    <input type="hidden" name="year_id" value="<?= (int)$semester['year_id'] ?>">
                                    <input type="hidden" name="semester_id" value="<?= (int)$semester['id'] ?>">
                                    <input type="hidden" name="original" value="<?= semesterEscape($dates ? implode('|',[$key,$dates['start_date'],$dates['end_date'],$dates['curriculum_code']]) : '') ?>">
                                    <label>Curriculum<select name="curriculum_code" class="form-select" required>
                                    <option value="">Choose semester</option>
                                    <?php foreach (['1ST','2ND','SUMMER'] as $code): ?>
                                    <option <?= ($dates['curriculum_code'] ?? semesterCodes($semester['semester_name'])[0])===$code?'selected':'' ?>><?= $code ?></option>
                                    <?php endforeach ?>
                                    </select></label>
                                    <?php foreach (['start_date'=>'Start','end_date'=>'End'] as $field=>$label): ?>
                                    <label class="d-block"><?= $label ?><input class="form-control" type="date" required name="<?= $field ?>" value="<?= semesterEscape($dates[$field] ?? '') ?>"></label>
                                    <?php endforeach ?>
                                    <button class="btn btn-sm btn-primary mt-2">Save dates</button>
                                </form>
                            </details>
                            <?php endif ?>
                            </td><td><span class="semester-status <?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="semesters.php?edit=<?= (int)$semester['id'] ?>&amp;year=<?= (int)$semester['year_id'] ?>">Edit</a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this semester for the selected year?');">
                                    <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                                    <input type="hidden" name="original_year" value="<?= (int)$semester['year_id'] ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$semester['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                </form>
                            </td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div><?php endif; ?>
                </div></div>
            </div>
        </div>
    </section>
</main>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
</body>
</html>
