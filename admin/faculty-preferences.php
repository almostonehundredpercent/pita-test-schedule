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
        .preferences [hidden] { display: none !important; }
        .preferences-toolbar { display: grid; grid-template-columns: minmax(0, 1fr) minmax(10rem, 16rem); gap: 16px; }
        .preferences-row { display: grid; grid-template-columns: minmax(0, 1fr) repeat(2, minmax(0, 12rem)); gap: 12px; align-items: center; padding: 10px 12px; border-bottom: 1px solid var(--border, var(--theme-border)); }
        .preferences-head { align-items: start; background: var(--theme-surface-raised, transparent); }
        .preferences-head small { display: block; color: var(--theme-muted, currentColor); }
        .preference-check { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; cursor: pointer; }
        .preference-check .form-check-input { width: 18px; height: 18px; margin: 0; }
        .preference-check:has(:disabled) { cursor: not-allowed; }
        .preferences-actions { display: flex; justify-content: end; align-items: center; flex-wrap: wrap; gap: 16px; margin-top: 20px; }
        @media (max-width: 640px) {
            .preferences-toolbar { grid-template-columns: minmax(0, 1fr); }
            .preferences-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .preference-name, .preferences-head > strong { grid-column: 1 / -1; }
        }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>
<body>

<?php require __DIR__ . '/includes/admin-header.php'; ?>


<main id="main" class="main">
<div class="pagetitle"><h1>Subject preferences</h1></div>
<div class="card preferences p-3 p-md-4">
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= availabilityEscape($error) ?></p><?php endif; ?>
<?php if (($_SESSION['prefs_saved'] ?? null)===$id): ?><p role="status" class="alert alert-success">Preferences saved for the next draft.</p><?php endif; unset($_SESSION['prefs_saved']); ?>
<div class="preferences-toolbar mb-4">
<form method="get" id="choose-faculty">
<label for="preference-faculty" class="form-label fw-semibold">Instructor</label>
<div class="d-flex gap-2">
<select id="preference-faculty" name="faculty" class="form-select">
<?php foreach ($faculty as $person): ?><option value="<?= (int)$person['id'] ?>" <?= $id===(int)$person['id']?'selected':'' ?>><?= availabilityEscape($person['last_name'].', '.$person['first_name'].' Â· '.$person['department']) ?></option><?php endforeach; ?>
</select><button class="btn btn-outline-primary" id="load-faculty">Load</button>
</div>
</form>
<div><div class="fw-semibold mb-2">Active term</div><?= availabilityEscape($term ? $term['academic_year'].' Â· '.$term['semester_name'] : 'No active term') ?></div>
</div>
<?php if ($valid && $subjects): ?>
<form method="post" action="?faculty=<?= $id ?>" id="save-preferences">
<input type="hidden" name="snapshot" value="<?= $snapshot ?>">
<input type="hidden" name="csrf_token" value="<?= availabilityEscape($_SESSION['admin_csrf_token']) ?>">
<input type="hidden" name="context" value="<?= implode('-', $key) ?>">
<div class="preferences-toolbar mb-3" id="preference-filters" hidden>
<div><label for="subject-search" class="form-label fw-semibold">Find a subject</label><input id="subject-search" class="form-control" type="search" placeholder="Search by code or name"></div>
<div><label for="subject-view" class="form-label fw-semibold">Show</label><select id="subject-view" class="form-select"><option value="all">All subjects</option><option value="qualified">Qualified</option><option value="preferred">Preferred</option></select></div>
</div>
<div class="preferences-row preferences-head">
<strong>Subject</strong>
<div><strong>Qualified</strong><small>Carries over to future terms. Required for scheduling.</small></div>
<div><strong>Preferred</strong><small>Applies to the active term. Requires qualification.</small></div>
</div>
<?php foreach ($subjects as $subject): ?>
<?php $sid = (int)$subject['id']; $eligible = in_array($sid, $approved); ?>
<div class="preferences-row" data-subject>
<div id="preference-subject-<?= $sid ?>" class="preference-name"><strong><?= availabilityEscape($subject['subject_code']) ?></strong> Â· <?= availabilityEscape($subject['subject_name']) ?></div>
<label class="preference-check"><input class="form-check-input" type="checkbox" name="qualified[]" value="<?= $sid ?>" <?= $eligible?'checked':'' ?> aria-labelledby="qualified-label-<?= $sid ?> preference-subject-<?= $sid ?>"> <span id="qualified-label-<?= $sid ?>">Qualified</span></label>
<label class="preference-check"><input data-pref class="form-check-input" type="checkbox" name="subjects[]" value="<?= $sid ?>" <?= $eligible && in_array($sid,$chosen)?'checked':'' ?> aria-labelledby="preferred-label-<?= $sid ?> preference-subject-<?= $sid ?>"> <span id="preferred-label-<?= $sid ?>">Preferred</span></label>
</div>
<?php endforeach; ?>
<p id="no-subjects" class="mt-3" role="status" hidden>No subjects match these filters.</p>
<div class="preferences-actions"><span id="preference-changes" role="status"></span><button class="btn btn-primary" id="save-preferences-button">Save preferences</button></div>
</form>
<?php else: ?><p>Activate a term, faculty and block curriculum to begin.</p><?php endif; ?>
</div></main>

<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

<script>
const facultyPicker = document.getElementById('preference-faculty');
const initialFaculty = facultyPicker.value;
const preferencesForm = document.getElementById('save-preferences');
const subjectRows = [...document.querySelectorAll('[data-subject]')].map(row => {
    const qualified = row.querySelector('[name="qualified[]"]');
    const preferred = row.querySelector('[data-pref]');
    return {row, qualified, preferred, name: row.querySelector('.preference-name').textContent.toLowerCase()};
});
let changedSubjects = 0;
let submittingPreferences = false;

facultyPicker.addEventListener('change', () => {
    if (changedSubjects && !window.confirm('Discard unsaved changes and switch instructors?')) {
        facultyPicker.value = initialFaculty;
        return;
    }
    submittingPreferences = true;
    facultyPicker.form.requestSubmit();
});
document.getElementById('load-faculty').hidden = true;

if (preferencesForm) {
    const search = document.getElementById('subject-search');
    const view = document.getElementById('subject-view');
    const save = document.getElementById('save-preferences-button');
    document.getElementById('preference-filters').hidden = false;

    function filterSubjects() {
        const query = search.value.trim().toLowerCase();
        let matches = 0;
        for (const {row, qualified, preferred, name} of subjectRows) {
            row.hidden = !name.includes(query)
                || (view.value === 'qualified' && !qualified.checked)
                || (view.value === 'preferred' && !preferred.checked);
            if (!row.hidden) matches++;
        }
        document.getElementById('no-subjects').hidden = matches > 0;
    }

    function refreshChanges() {
        changedSubjects = subjectRows.filter(({qualified, preferred}) =>
            qualified.checked !== qualified.defaultChecked || preferred.checked !== preferred.defaultChecked
        ).length;
        save.disabled = changedSubjects === 0;
        document.getElementById('preference-changes').textContent = changedSubjects
            ? changedSubjects + (changedSubjects === 1 ? ' subject with unsaved changes' : ' subjects with unsaved changes')
            : 'No unsaved changes';
    }

    for (const {qualified, preferred} of subjectRows) {
        preferred.disabled = !qualified.checked;
        qualified.addEventListener('change', () => {
            preferred.disabled = !qualified.checked;
            if (!qualified.checked) preferred.checked = false;
        });
    }
    preferencesForm.addEventListener('change', event => {
        if (event.target.type === 'checkbox') refreshChanges();
    });
    search.addEventListener('input', filterSubjects);
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
    });
    view.addEventListener('change', filterSubjects);
    preferencesForm.addEventListener('submit', () => { submittingPreferences = true; });
    window.addEventListener('beforeunload', event => {
        if (!changedSubjects || submittingPreferences) return;
        event.preventDefault();
        event.returnValue = true;
    });
    refreshChanges();
    filterSubjects();
}
</script>
</body></html>
