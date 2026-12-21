<?php
declare(strict_types=1);
require_once __DIR__.'/includes/require-admin.php';
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/scheduling-term.php';
function availabilityEscape(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
$term = workingSchedulingTerm($pdo);


$faculty = $pdo->query("SELECT id, first_name, last_name, department FROM instructors WHERE status='ACTIVE' ORDER BY last_name,first_name,id")->fetchAll(PDO::FETCH_ASSOC);
$id = (int)($_GET['faculty'] ?? $faculty[0]['id'] ?? 0);
$valid = isset(array_column($faculty,null,'id')[$id]);
$next = $valid ? ($faculty[array_search($id,array_column($faculty,'id'))+1] ?? null) : null;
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
            $active = workingSchedulingTerm($pdo);
            $current = array_column(currentTeachingSubjects($pdo,$active),null,'id');
            [$previousChoices,$previousQualifications,$version] = preferenceSnapshot($pdo,$key,$current);
            if (!$active || $active != $term || array_diff_key($current,$subjects) || array_diff_key($subjects,$current)
                || ($_POST['snapshot'] ?? '') !== $version) {
                throw new UnexpectedValueException('The term, subjects or faculty choices changed. Reload before saving again. No changes were saved.');
            }
            $remove=$pdo->prepare('DELETE FROM faculty_qualifications WHERE instructor_id=? AND subject_id=?');
            $qualify=$pdo->prepare('INSERT INTO faculty_qualifications (instructor_id,subject_id) VALUES (?,?) ON CONFLICT DO NOTHING');
            foreach (array_keys($subjects) as $subject) {
                if (in_array($subject,$qualified) === in_array($subject,$previousQualifications)) continue;
                $statement = in_array($subject,$qualified) ? $qualify : $remove;
                $statement->execute([$id,$subject]);
            }
            $clear=$pdo->prepare('DELETE FROM faculty_subject_preferences WHERE academic_year_id=? AND semester_id=? AND instructor_id=? AND subject_id=?');
            foreach (array_diff(array_intersect($previousChoices,array_keys($subjects)),$ids) as $subject) {
                $clear->execute([...$key,$subject]);
            }
            $add=$pdo->prepare('INSERT INTO faculty_subject_preferences (academic_year_id,semester_id,instructor_id,subject_id) VALUES (?,?,?,?)');
            foreach (array_diff(array_unique($ids),$previousChoices) as $subject) $add->execute([...$key,(int)$subject]);
            $pdo->commit();
            $person = array_column($faculty,null,'id')[$id];
            $_SESSION['prefs_saved_name']=$person['first_name'].' '.$person['last_name'];
            $destination = $next && (int)($_POST['next'] ?? 0)===(int)$next['id'] ? (int)$next['id'] : $id;
            header('Location: /admin/faculty-preferences?faculty='.$destination,true,303);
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
<style>
#choices .save-bar{position:sticky;bottom:0;background:white;border-top:1px solid #d5e1ee;padding:14px 0;z-index:5}
#choices label{cursor:pointer;padding:9px 0}
#choices fieldset:has(input:checked){background:#f1f7ff;border-color:#91b8ee!important}
#choices .form-check-input{width:18px;height:18px;margin:2px 4px 0 0}
#choices fieldset{min-width:0}
#choices legend{overflow-wrap:anywhere}
#choices [hidden]{display:none!important}
</style>
<div class="card p-3 p-md-4">
<p class="text-primary fw-semibold mb-2"><?= availabilityEscape($term ? $term['academic_year'].' · '.$term['semester_name'] : 'No active semester') ?></p>
<?php if (!empty($term['planning'])): ?><p class="alert alert-warning">Planning ahead. Preferences apply to this future term. Qualifications are shared across terms.</p><?php endif; ?>
<p><b>Qualified</b> means the instructor can teach the subject. This carries over to future terms.
<b>Preferred</b> means they want to teach it this semester.</p>
<p class="small text-muted">Several instructors can share a subject. The scheduler assigns classes when you generate a draft.</p>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= availabilityEscape($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['prefs_saved_name'])): ?><p role="status" class="alert alert-success">Saved for <?= availabilityEscape($_SESSION['prefs_saved_name']) ?>. Changes apply to the next draft.</p><?php endif; unset($_SESSION['prefs_saved_name']); ?>
<form method="get" class="mb-3"><label for="faculty" class="form-label fw-semibold">Instructor</label>
<select id="faculty" name="faculty" class="form-select">
<?php if (!$valid): ?><option value="">Select an active instructor</option><?php endif; ?>
<?php foreach ($faculty as $person): ?><option value="<?= (int)$person['id'] ?>" <?= $id===(int)$person['id']?'selected':'' ?>><?= availabilityEscape($person['last_name'].', '.$person['first_name'].' · '.$person['department']) ?></option><?php endforeach; ?>
</select><noscript><button class="btn btn-outline-primary">Load</button></noscript></form>
<?php if ($valid && $subjects): ?>
<form id="choices" method="post" action="?faculty=<?= $id ?>">
<input type="hidden" name="snapshot" value="<?= $snapshot ?>">
<input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['admin_csrf_token']) ?>"><input type="hidden" name="context" value="<?= implode('-', $key) ?>">
<div class="d-flex flex-wrap gap-2 mb-3">
<input class="form-control flex-fill w-auto" type="search" aria-label="Filter subjects" placeholder="Search code or subject">
<select class="form-select w-auto" aria-label="Show subjects">
<option value="all">All subjects</option><option value="qualified">Qualified</option><option value="preferred">Preferred</option><option value="new">Not qualified</option>
</select></div>
<p id="no-subjects" role="status" hidden>No matches. Clear the search or choose All subjects.</p>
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
<div class="save-bar d-flex flex-wrap align-items-center gap-2 mt-3">
<span class="small me-auto" id="totals" role="status"></span>
<button class="btn btn-primary">Save preferences</button>
<?php if ($next): ?><button class="btn btn-outline-primary" name="next" value="<?= (int)$next['id'] ?>">Save &amp; next instructor</button><?php endif; ?>
</div>
</form><?php elseif (!$term): ?><p>No current semester. <a href="semesters">Check semester dates</a> or <a href="schedule-workflow">plan ahead</a>.</p>
<?php elseif (!$valid): ?><p>Choose an active instructor or <a href="instructors">add faculty</a>.</p>
<?php else: ?><p>No subjects for this term. Check the <a href="program-subjects">curriculum</a> and <a href="sections">active blocks</a>.</p><?php endif; ?>
</div></main>
<script>
(() => {
    const picker = document.querySelector('#faculty');
    const form = document.querySelector('#choices');
    let dirty = false;
    picker.addEventListener('change', () => {
        if (dirty && !confirm('Discard unsaved choices and switch instructors?')) {
            picker.value = '<?= $id ?>';
            return;
        }
        dirty = false;
        picker.form.submit();
    });
    if (!form) return;
    const search = form.querySelector('input[type=search]');
    const filter = form.querySelector('select');
    const rows = Array.from(form.querySelectorAll('[data-subject]'), el => ({
        el, name:el.querySelector('legend').textContent.toLowerCase(),
        qualified:el.querySelector('input'), preferred:el.querySelector('[data-pref]')
    }));
    function refresh() {
        let qualified=0, preferred=0, visible=0;
        dirty=false;
        const query=search.value.trim().toLowerCase();
        for (const row of rows) {
            const q=row.qualified.checked, p=row.preferred.checked;
            qualified+=Number(q);
            preferred+=Number(p);
            dirty ||= q!==row.qualified.defaultChecked || p!==row.preferred.defaultChecked;
            row.el.hidden = !row.name.includes(query) || !({all:true,qualified:q,preferred:p,new:!q})[filter.value];
            if (!row.el.hidden) visible++;
        }
        document.querySelector('#no-subjects').hidden=visible>0;
        document.querySelector('#totals').textContent=qualified+' qualified · '+preferred+' preferred'+(dirty?' · Unsaved changes':'');
    }
    search.addEventListener('keydown',e=>{if(e.key==='Enter')e.preventDefault()});
    search.addEventListener('input',refresh);
    form.addEventListener('change',e=>{
        // Keep Preferred within reach when qualifying a new subject.
        if (filter.value==='new' && e.target.name==='qualified[]' && e.target.checked) {
            filter.value='all';
            refresh();
            e.target.scrollIntoView({block:'nearest'});
            return;
        }
        refresh();
    });
    form.addEventListener('submit',()=>{dirty=false});
    window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=''}});
    refresh();
})();
</script>

<footer id="footer" class="footer">
    <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

</body></html>
