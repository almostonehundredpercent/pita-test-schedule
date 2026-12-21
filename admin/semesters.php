<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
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
            $pdo->beginTransaction();
            $pdo->exec('LOCK TABLE scheduling_calendar IN SHARE ROW EXCLUSIVE MODE');
            if (isset($_POST['new_semester_name'])) {
                $name = trim((string)$_POST['new_semester_name']);
                if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 100) {
                    throw new RuntimeException('Enter a semester name up to 100 characters.');
                }
                $duplicate = $pdo->prepare('SELECT id FROM semesters WHERE LOWER(semester_name)=LOWER(?)');
                $duplicate->execute([$name]);
                if ($duplicate->fetchColumn()) throw new RuntimeException('This semester already exists. Select its name in the calendar to add another year.');
                $insert = $pdo->prepare("INSERT INTO semesters (semester_name,status) VALUES (?, 'INACTIVE') RETURNING id");
                $insert->execute([$name]);
                $semester = (int)$insert->fetchColumn();
            }
            $check=$pdo->prepare("SELECT ay.start_date,ay.end_date FROM academic_years ay CROSS JOIN semesters s
                WHERE ay.id=? AND s.id=? AND ay.status <> 'CLOSED' FOR UPDATE OF ay,s");
            $check->execute([$year,$semester]);
            $bounds=$check->fetch(PDO::FETCH_ASSOC);
            if (!$bounds || ($bounds['start_date'] && $start<$bounds['start_date']) || ($bounds['end_date'] && $end>$bounds['end_date'])) {
                throw new RuntimeException('Choose dates inside the selected academic year.');
            }
            $existing=null;
            foreach (schedulingCalendar($pdo) as $row) {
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
            $pdo->commit();
            $_SESSION['semester_admin_flash']=['message'=>'Dates saved. The timetable now follows the calendar.','type'=>'success'];
            semesterRedirect();
        }
        if ($action === 'save') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['semester_name'] ?? ''));
            $dated = (bool)schedulingCalendar($pdo);
            $status = $dated ? 'INACTIVE' : strtoupper(trim((string)($_POST['status'] ?? 'INACTIVE')));
            if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 100) {
                throw new RuntimeException('Enter a semester name up to 100 characters.');
            }
            if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
                throw new RuntimeException('Choose a valid semester status.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM semesters WHERE LOWER(semester_name) = LOWER(?) AND id <> ?');
            $duplicate->execute([$name, (int)($id ?: 0)]);
            if ($duplicate->fetchColumn()) {
                throw new RuntimeException('A semester with that name already exists.');
            }

            $pdo->beginTransaction();
            if ($status === 'ACTIVE') {
                $pdo->exec("UPDATE semesters SET status = 'INACTIVE'");
            }
            if ($id && $id > 0) {
                $exists = $pdo->prepare('SELECT id FROM semesters WHERE id = ?');
                $exists->execute([(int)$id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('The semester record no longer exists.');
                }
                $save = $pdo->prepare($dated ? 'UPDATE semesters SET semester_name=? WHERE id=?' : 'UPDATE semesters SET semester_name = ?, status = ? WHERE id = ?');
                $save->execute($dated ? [$name,(int)$id] : [$name, $status, (int)$id]);
                $messageText = 'Semester updated.';
            } else {
                throw new RuntimeException('Use Add semester to select an academic year and dates.');
            }
            $pdo->commit();
            $_SESSION['semester_admin_flash'] = ['message' => $messageText, 'type' => 'success'];
            semesterRedirect();
        }

        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new RuntimeException('Choose a valid semester to remove.');
            }
            $useCount = $pdo->prepare('SELECT (SELECT COUNT(*) FROM schedules WHERE semester_id = ?) + (SELECT COUNT(*) FROM student_registrations WHERE semester_id = ?) AS total');
            $useCount->execute([(int)$id, (int)$id]);
            if ((int)$useCount->fetchColumn() > 0) {
                throw new RuntimeException('This semester is linked to schedules or student registrations and cannot be deleted.');
            }
            $delete = $pdo->prepare('DELETE FROM semesters WHERE id = ?');
            $delete->execute([(int)$id]);
            $_SESSION['semester_admin_flash'] = ['message' => 'Semester removed.', 'type' => 'success'];
            semesterRedirect();
        }

        throw new RuntimeException('Choose a valid action.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $exception instanceof PDOException ? 'Could not save this change. Check linked dates and schedules.' : $exception->getMessage();
        $messageType = 'danger';
    }
}

if (isset($_SESSION['semester_admin_flash'])) {
    $message = (string)($_SESSION['semester_admin_flash']['message'] ?? '');
    $messageType = (string)($_SESSION['semester_admin_flash']['type'] ?? 'success');
    unset($_SESSION['semester_admin_flash']);
}

$semesters = adminPreparedQuery($pdo, 'SELECT id, semester_name, status FROM semesters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$editId = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$editingSemester = null;
$calendar=schedulingCalendar($pdo);
$todayTerm=currentSchedulingTerm($pdo,null,$calendar);
$adding = isset($_GET['new']) || isset($_POST['new_semester_name']);
[$yearLinks,$calendarEdit] = semesterYearView($calendar, $adding ? 0 : $editId, $adding ? '' : (string)($_GET['dates'] ?? ''));
$calendarYears=$pdo->query("SELECT id,academic_year,status FROM academic_years WHERE status<>'CLOSED' ORDER BY CASE WHEN status='ACTIVE' THEN 0 ELSE 1 END,academic_year DESC")->fetchAll(PDO::FETCH_ASSOC);
foreach ($semesters as $semester) {
    if ((int)$semester['id'] === $editId) {
        $editingSemester = $semester;
        break;
    }
}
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
<header id="header" class="header fixed-top d-flex align-items-center">
    <div class="d-flex align-items-center justify-content-between">
        <a href="dashboard.php" class="logo d-flex align-items-center">
            <img src="../img/pita-optimized.png" alt="PITA" width="60" height="60">
            <span class="d-none d-lg-block">PITA - Smart Scheduler</span>
        </a>
        <i class="bi bi-list toggle-sidebar-btn" aria-label="Toggle navigation"></i>
    </div>
    <nav class="header-nav ms-auto pe-3"><span class="fw-semibold text-primary"><?= semesterEscape($firstName) ?></span></nav>
</header>
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main id="main" class="main">
    <div class="pagetitle">
        <h1>Semester Management</h1>
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="dashboard.php">Home</a></li><li class="breadcrumb-item active">Semesters</li></ol></nav>
    </div>
    <section class="section">
        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= semesterEscape($messageType) ?> alert-dismissible fade show" role="alert">
                <?= semesterEscape($message) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <div class="card p-3">
        <h2 class="h5">Semester calendar</h2>
        <p><strong><?= semesterEscape($todayTerm ? (($todayTerm['academic_year'] ?? '').' '.$todayTerm['semester_name']) : 'No current semester') ?></strong> · <?= semesterEscape(schoolDate()) ?> (Manila)</p>
        <p><?= $calendar ? 'Dates select the current semester automatically. Between terms, use Weekly timetable to plan ahead.' : 'Manual settings are active. Save the current semester first. Once you save dates, only dated terms can become current.' ?></p>
        <?php if ($calendar): ?><div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Year</th><th>Semester</th><th>Curriculum</th><th>Start</th><th>End</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($calendar as $row): ?><tr>
        <?php foreach (['academic_year','semester_name','curriculum_code','start_date','end_date'] as $field): ?><td><?= semesterEscape($row[$field]) ?></td><?php endforeach; ?>
        <td><?= $row['year_status']==='CLOSED' ? 'Closed' : ($row['start_date']>schoolDate()?'Upcoming':($row['end_date']<schoolDate()?'Ended':'Current')) ?></td>
        <td><?php if ($row['year_status']!=='CLOSED'): ?><a href="?dates=<?= calendarKey($row) ?>#dates">Edit dates</a><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
        <?php if (!$calendarYears): ?><p><a href="academic-years">Add or open an academic year</a> before saving dates.</p><?php endif; ?>
        <form method="post" id="dates" class="row g-3 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
        <h3 class="h6"><?= $adding ? 'Add semester' : ($calendarEdit ? 'Edit dates' : 'Assign semester dates') ?></h3>
        <?php if ($editingSemester && !$calendarEdit): ?>
        <div>Academic year for <?= semesterEscape($editingSemester['semester_name']) ?>: <strong><?= semesterEscape(semesterYearLabel($yearLinks,$editId)) ?></strong>.
        <?php if (isset($yearLinks[$editId])): ?>Use Edit dates above for an existing year. Choose a new year below to add a link.<?php endif; ?></div>
        <?php endif; ?>
        <input type="hidden" name="action" value="calendar">
        <input type="hidden" name="original" value="<?= $calendarEdit ? semesterEscape(calendarKey($calendarEdit).'|'.$calendarEdit['start_date'].'|'.$calendarEdit['end_date'].'|'.$calendarEdit['curriculum_code']) : '' ?>">
        <?php foreach (['year_id'=>['Academic year',$calendarYears,'academic_year'],'semester_id'=>['Semester',$semesters,'semester_name']] as $field=>[$label,$options,$name]): ?>
        <?php if ($adding && $field==='semester_id'): ?>
        <label class="col-md-4">Semester name<input class="form-control" name="new_semester_name" required maxlength="100" value="<?= semesterEscape($_POST['new_semester_name'] ?? '') ?>"></label>
        <?php continue; endif; ?>
        <label class="col-md-4"><?= $label ?><select class="form-select" name="<?= $field ?>" required>
        <?php if (!$calendarEdit): ?><option value=""><?= $field==='year_id'?'Select academic year':'Select semester' ?></option><?php endif; ?>
        <?php foreach ($options as $item): if ($calendarEdit && $calendarEdit[$field]!=$item['id']) continue; ?>
        <option value="<?= (int)$item['id'] ?>" data-code="<?= semesterEscape(semesterCodes($item[$name])[0]) ?>" <?= ($calendarEdit[$field] ?? $_POST[$field] ?? ($field==='semester_id' ? $editId : 0))==$item['id']?'selected':'' ?>><?= semesterEscape($item[$name]) ?></option>
        <?php endforeach; ?></select></label><?php endforeach; ?>
        <label class="col-md-4">Use subjects from<select class="form-select" name="curriculum_code" required>
        <option value="">Choose curriculum</option>
        <?php foreach (['1ST'=>'1st Semester','2ND'=>'2nd Semester','SUMMER'=>'Summer'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($_POST['curriculum_code'] ?? $calendarEdit['curriculum_code'] ?? '')===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
        </select></label>
        <?php foreach (['start_date'=>'Start date','end_date'=>'End date'] as $key=>$label): ?><label class="col-md-4"><?= $label ?><input class="form-control" type="date" name="<?= $key ?>" required value="<?= semesterEscape($_POST[$key] ?? $calendarEdit[$key] ?? '') ?>"></label><?php endforeach; ?>
        <div class="col-md-4"><button class="btn btn-primary" <?= !$calendarYears || (!$semesters && !$adding)?'disabled':'' ?>><?= $adding?'Add semester':($calendarEdit?'Update dates':'Save dates') ?></button>
        <?php if ($calendarEdit || $adding || $editingSemester): ?><a href="semesters">Cancel</a>
        <?php else: ?><a class="ms-2" href="?new=1#dates">Add semester</a><?php endif; ?></div></form>
        <script>
        const datesForm=document.getElementById('dates');
        const semesterPicker=datesForm.elements.semester_id;
        function suggestCurriculum(){datesForm.elements.curriculum_code.value=semesterPicker.selectedOptions[0]?.dataset.code || ''}
        semesterPicker?.addEventListener('change',suggestCurriculum);
        if(semesterPicker && !datesForm.elements.curriculum_code.value) suggestCurriculum();
        </script></div>
        <details open><summary class="mb-3">Manage semester names<?= !$calendar?' and manual status':'' ?></summary>
        <div class="row g-4">
            <?php if ($editingSemester): ?>
            <div class="col-lg-4">
                <div class="card semester-card"><div class="card-body">
                    <h2 class="h5 mb-3">Edit semester name</h2>
                    <p>Academic year: <?= semesterEscape(semesterYearLabel($yearLinks,$editId)) ?></p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= (int)($editingSemester['id'] ?? 0) ?>">
                        <div class="mb-3"><label class="form-label" for="semester_name">Semester name</label><input class="form-control" id="semester_name" name="semester_name" maxlength="100" required value="<?= semesterEscape($editingSemester['semester_name'] ?? '') ?>" placeholder="e.g. 1st Semester"></div>
<?php if (!$calendar): ?>
                        <div class="mb-4"><label class="form-label" for="status">Status</label><select class="form-select" name="status" id="status"><option value="ACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? '')) === 'ACTIVE' ? 'selected' : '' ?>>Active</option><option value="INACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? 'INACTIVE')) === 'INACTIVE' ? 'selected' : '' ?>>Inactive</option></select><div class="form-text">Only one semester can be active at a time.</div></div>
<?php endif; ?>
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Save changes</button>
                        <?php if ($editingSemester): ?><a class="btn btn-link w-100 mt-2" href="semesters.php">Cancel edit</a><?php endif; ?>
                    </form>
                </div></div>
            </div>
            <?php endif; ?>
            <div class="<?= $editingSemester?'col-lg-8':'col-12' ?>">
                <div class="card semester-card"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">Semester records</h2><span class="text-muted small"><?= count($semesters) ?> total</span></div>
                    <?php if (!$semesters): ?><div class="alert alert-info mb-0">No semester records yet. Add a semester to start scheduling.</div>
                    <?php else: ?><div class="table-responsive"><table class="table align-middle">
                        <thead><tr><th>Semester</th><th>Academic year</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody><?php foreach ($semesters as $semester): $active = (int)($todayTerm['semester_id'] ?? 0)===(int)$semester['id']; ?>
                            <tr><td class="fw-semibold"><?= semesterEscape($semester['semester_name']) ?></td><td><?= semesterEscape(semesterYearLabel($yearLinks,(int)$semester['id'])) ?></td><td><span class="semester-status <?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="semesters.php?edit=<?= (int)$semester['id'] ?>#dates">Edit</a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this semester record?');">
                                    <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$semester['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                </form>
                            </td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div><?php endif; ?>
                </div></div>
            </div>
        </div>
        </details>
    </section>
</main>
<footer id="footer" class="footer"><div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div><div class="credits">Polytechnic Institute of Tabaco</div></footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
</body>
</html>
