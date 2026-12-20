<?php
declare(strict_types=1);
require_once __DIR__.'/includes/require-admin.php';
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/scheduling-term.php';
function availabilityEscape(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
$term = currentSchedulingTerm($pdo);


$faculty = $pdo->query("SELECT id, first_name, last_name, department FROM instructors WHERE status='ACTIVE' ORDER BY last_name,first_name")->fetchAll(PDO::FETCH_ASSOC);
$id = (int)($_GET['faculty'] ?? $faculty[0]['id'] ?? 0);
$valid = isset(array_column($faculty,null,'id')[$id]);
$subjects = array_column(currentTeachingSubjects($pdo,$term),null,'id');
$key = [$term['year_id'] ?? 0,$term['semester_id'] ?? 0,$id];
function preferenceSnapshot(PDO $pdo, array $key, array $subjects): array {
    $query = $pdo->prepare('SELECT subject_id FROM faculty_subject_preferences WHERE academic_year_id=? AND semester_id=? AND instructor_id=? ORDER BY subject_id');
    $query->execute($key);
    $chosen = $query->fetchAll(PDO::FETCH_COLUMN);
    $qualifications = $pdo->prepare('SELECT subject_id FROM faculty_qualifications WHERE instructor_id=? ORDER BY subject_id');
    $qualifications->execute([$key[2]]);
    $approved = $qualifications->fetchAll(PDO::FETCH_COLUMN);
    $offered = array_keys($subjects);
    sort($offered);
    return [$chosen, $approved, hash('sha256',serialize([$key,$offered,$chosen,$approved]))];
}
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $ids = $_POST['subjects'] ?? [];
    $qualified = $_POST['qualified'] ?? [];
    if (!$term || !$valid
        || ($_POST['context'] ?? '') !== implode('-', $key) || !is_array($ids)
        || !is_array($qualified) || array_diff($qualified,array_keys($subjects)) || array_diff($ids,$qualified)) {
        $error = 'The term or selection changed. Reload this page before saving.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock=$pdo->prepare("SELECT id FROM instructors WHERE status='ACTIVE' AND id=? FOR UPDATE");
            $lock->execute([$id]);
            if (!$lock->fetchColumn()) throw new RuntimeException();
            $active = currentSchedulingTerm($pdo);
            $current = array_column(currentTeachingSubjects($pdo,$active),null,'id');
            if (!$active || $active != $term || array_diff_key($current,$subjects) || array_diff_key($subjects,$current)
                || ($_POST['snapshot'] ?? '') !== preferenceSnapshot($pdo,$key,$current)[2]) {
                throw new UnexpectedValueException('The term, subjects or faculty choices changed. Reload before saving again. No changes were saved.');
            }
            $remove=$pdo->prepare('DELETE FROM faculty_qualifications WHERE instructor_id=? AND subject_id=?');
            $qualify=$pdo->prepare('INSERT INTO faculty_qualifications (instructor_id,subject_id) VALUES (?,?) ON CONFLICT DO NOTHING');
            foreach (array_keys($subjects) as $subject) {
                $statement = in_array($subject,$qualified) ? $qualify : $remove;
                $statement->execute([$id,$subject]);
            }
            $pdo->prepare('DELETE FROM faculty_subject_preferences WHERE academic_year_id=? AND semester_id=? AND instructor_id=?')->execute($key);
            $add=$pdo->prepare('INSERT INTO faculty_subject_preferences (academic_year_id,semester_id,instructor_id,subject_id) VALUES (?,?,?,?)');
            foreach (array_unique($ids) as $subject) $add->execute([...$key,(int)$subject]);
            $pdo->commit();
            $_SESSION['prefs_saved']=$id;
            header('Location: /admin/faculty-preferences?faculty='.$id);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error=$ex instanceof UnexpectedValueException ? $ex->getMessage() : 'Could not save preferences. Please retry.';
        }
    }
}
[$chosen,$approved,$snapshot]=preferenceSnapshot($pdo,$key,$subjects);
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
    <title>Subject preferences | PITA Smart Scheduler</title>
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
<div class="pagetitle"><h1>Subject preferences</h1></div>
<div class="card p-4">
<p>Mark the subjects this instructor is qualified to teach. Qualifications carry over to future terms. Preferred subjects apply only to <?= availabilityEscape($term['semester_name'] ?? 'this semester') ?>. Only qualified instructors can be scheduled.</p>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= availabilityEscape($error) ?></p><?php endif; ?>
<?php if (($_SESSION['prefs_saved'] ?? null)===$id): ?><p class="alert alert-success">Preferences saved for the next draft.</p><?php endif; unset($_SESSION['prefs_saved']); ?>
<form method="get" class="d-flex gap-2 mb-4"><select name="faculty" class="form-select" aria-label="Faculty member" onchange="this.form.submit()">
<?php foreach ($faculty as $person): ?><option value="<?= (int)$person['id'] ?>" <?= $id===(int)$person['id']?'selected':'' ?>><?= availabilityEscape($person['last_name'].', '.$person['first_name'].' · '.$person['department']) ?></option><?php endforeach; ?>
</select><button class="btn btn-outline-primary">Load</button></form>
<?php if ($valid && $subjects): ?>
<form method="post" action="?faculty=<?= $id ?>">
<input type="hidden" name="snapshot" value="<?= $snapshot ?>">
<input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['admin_csrf_token']) ?>"><input type="hidden" name="context" value="<?= implode('-', $key) ?>">
<input class="form-control mb-3" type="search" aria-label="Filter subjects" placeholder="Find a subject by code or name" onkeydown="if(event.key==='Enter')event.preventDefault()" oninput="document.querySelectorAll('[data-subject]').forEach(el=>el.hidden=!el.textContent.toLowerCase().includes(this.value.trim().toLowerCase()));document.getElementById('no-subjects').hidden=!!document.querySelector('[data-subject]:not([hidden])')">
<p id="no-subjects" role="status" hidden>No matching subjects. Try another code or name.</p>
<div class="row g-2">
<?php foreach ($subjects as $subject): ?>
<div class="col-md-6" data-subject>
<fieldset class="border rounded p-3 h-100">
<legend class="fs-6"><strong><?= availabilityEscape($subject['subject_code']) ?></strong> &middot; <?= availabilityEscape($subject['subject_name']) ?></legend>
<?php $sid=(int)$subject['id']; $eligible=in_array($sid,$approved); ?>
<label class="me-3"><input class="form-check-input" type="checkbox" name="qualified[]" value="<?= $sid ?>" <?= $eligible?'checked':'' ?> onchange="const pref=this.closest('fieldset').querySelector('[data-pref]');pref.disabled=!this.checked;if(!this.checked)pref.checked=false"> Qualified</label>
<label><input data-pref class="form-check-input" type="checkbox" name="subjects[]" value="<?= $sid ?>" <?= $eligible?(in_array($sid,$chosen)?'checked':''):'disabled' ?>> Preferred</label>
</fieldset></div>
<?php endforeach; ?></div>
<button class="btn btn-primary mt-4">Save preferences</button>
</form><?php else: ?><p>Activate a term, faculty and block curriculum to begin.</p><?php endif; ?>
</div></main>

<footer id="footer" class="footer">
    <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

</body></html>
