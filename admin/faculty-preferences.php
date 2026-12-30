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
$subjects = facultyReviewSubjects($pdo,$term,$id);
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
require_once __DIR__.'/faculty-assignments.php';
$groups=$choices=$rank=[];
$names=[];
foreach ($faculty as $person) $names[$person['id']]=$person['first_name'].' '.$person['last_name'];
$course=(string)($_GET['course']??'');
if ($term) {
    [$year,$semester]=$key;
    $input=loadScheduleOptimizationInput($pdo,$year,$semester);
    foreach ($input['demands'] as $meeting) $groups[$meeting['block_course']][]=$meeting;
    $choices=teachingChoices($pdo,$year,$semester);
    if (isset($groups[$course])) {
        $q=$pdo->prepare("SELECT s.section_id,s.subject_id,s.instructor_id,s.room_id,t.day_of_week,t.start_time,t.end_time
            FROM schedules s JOIN time_slots t ON s.time_slot_id=t.id
            WHERE s.academic_year_id=? AND s.semester_id=? AND s.status IN ('DRAFT','APPROVED','PUBLISHED')");
        $q->execute([$year,$semester]);
        $rank=recommendFaculty($input,$groups[$course],$q->fetchAll(PDO::FETCH_ASSOC));
    }
}
$context=implode('-',[$key[0],$key[1],$course,$choices[$course]??0]);
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['assign'])) {
    $teacher=filter_var($_POST['teacher']??null,FILTER_VALIDATE_INT);
    if (!isset($groups[$course]) || ($_POST['context']??'')!==$context || $teacher===false
        || ($teacher && empty($rank[$teacher]['fits']))) {
        $error='This selection is unavailable or has changed. Refresh and check the recommendations.';
    } else {
        $meeting=$groups[$course][0];
        $params=[$year,$semester,$meeting['section_id'],$meeting['subject_id']];
        try {
            if (!databaseTableProbe($pdo,'faculty_teaching_assignments')->fetchColumn()) {
                $pdo->exec(file_get_contents(__DIR__.'/../database/migrations/2026-12-22-faculty-assignments.sql'));
            }
            $pdo->beginTransaction();
            $pdo->prepare('SELECT id FROM sections WHERE id=? FOR UPDATE')->execute([$meeting['section_id']]);
            if ((teachingChoices($pdo,$year,$semester)[$course]??0)!==($choices[$course]??0)) throw new RuntimeException();
            $pdo->prepare('DELETE FROM faculty_teaching_assignments WHERE academic_year_id=? AND semester_id=? AND section_id=? AND subject_id=?')->execute($params);
            if ($teacher) $pdo->prepare('INSERT INTO faculty_teaching_assignments (academic_year_id,semester_id,section_id,subject_id,instructor_id) VALUES (?,?,?,?,?)')->execute([...$params,$teacher]);
            $pdo->commit();
            $_SESSION['assignment_saved']=true;
            header('Location: /admin/faculty-preferences?course='.rawurlencode($course),true,303);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error='Could not save the assignment. Refresh and try again.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD']==='POST') {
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
            $current = facultyReviewSubjects($pdo,$active,$id);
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
    <title>Faculty Teaching Assignments | PITA Smart Scheduler</title>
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
<div class="pagetitle"><h1>Faculty Teaching Assignments</h1></div>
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
<?php if (!empty($_SESSION['assignment_saved'])): unset($_SESSION['assignment_saved']); ?>
<p class="alert alert-success" role="status">Saved for the next draft. Existing meetings are unchanged.</p>
<?php endif; ?>
<?php if ($error): ?><p role="alert" class="alert alert-danger"><?= availabilityEscape($error) ?></p><?php endif; ?>
<h2 class="h5 fw-bold">Instructor recommendations</h2>
<p class="text-muted">Leave classes on Automatic to let the scheduler choose. Select a class to compare qualified instructors or reserve your choice for the next draft.</p>
<?php if ($groups): ?>
<form method="get" class="mb-3">
<label class="form-label fw-semibold" for="course">Subject and block</label>
<div class="d-flex flex-wrap gap-2">
<select class="form-select flex-fill w-auto" style="min-width:0;max-width:100%" name="course" id="course" required onchange="this.form.requestSubmit()">
<option value="">Choose a class</option>
<?php foreach ($groups as $k=>$meetings): $m=$meetings[0]; ?>
<option value="<?= availabilityEscape($k) ?>" <?= $course===$k?'selected':'' ?>><?= availabilityEscape($m['section_code'].' · '.$m['subject_code'].' '.$m['subject_name'].' — '.(isset($choices[$k])?($names[$choices[$k]]??'Review assignment'):'Automatic')) ?></option>
<?php endforeach; ?>
</select><button class="btn btn-outline-primary">Compare</button></div></form>
<?php if (isset($groups[$course])): $selected=$choices[$course]??0; ?>
<form method="post">
<input type="hidden" name="context" value="<?= availabilityEscape($context) ?>">
<input type="hidden" name="assign" value="1">
<?php if ($selected && empty($rank[$selected]['fits'])): ?><p class="alert alert-warning">The saved instructor needs review. Choose another instructor or switch to Automatic.</p><?php endif; ?>
<label class="d-block border rounded p-3 mb-2"><input type="radio" name="teacher" value="0" required <?= !$selected?'checked':'' ?>> <b>Automatic</b> · Choose when generating the timetable</label>
<?php $top=true; foreach ($rank as $tid=>$r): ?>
<label class="d-block border rounded p-3 mb-2 <?= !$r['fits']?'bg-light text-muted':'' ?>">
<input type="radio" name="teacher" value="<?= $tid ?>" <?= !$r['fits']?'disabled':($selected===$tid?'checked':'') ?>>
<b><?= availabilityEscape($names[$tid]) ?></b>
<span class="badge <?= $r['fits']?'bg-success':'bg-secondary' ?>"><?= !$r['fits']?'No full fit found':($top?'Recommended':'Available') ?></span>
<span class="d-block small ms-3 mt-1">Qualified <?= $r['preferred']?' · Preferred':'' ?><?= $r['department']?' · Same department':'' ?> · <?= round($r['minutes']/60,1) ?> h/week in other classes</span>
</label>
<?php $top=false; endforeach; ?>
<?php if (!$rank): ?><p>No qualified instructors yet. Add qualifications below.</p>
<?php else: ?><p class="small text-muted">Checks all meetings against faculty hours, rooms and other bookings. The scheduler checks again during generation. Automatic may pick another instructor to fit the whole timetable.</p><?php endif; ?>
<button class="btn btn-primary" <?= !$rank && !$selected?'disabled':'' ?>>Save assignment</button>
</form>
<?php endif; else: ?><p>Check the semester, curriculum and active blocks to see classes.</p><?php endif; ?>
<hr><h2 class="h5 fw-bold" id="qualifications">Qualifications and preferences</h2>
<p>Showing subjects for active blocks this semester and active subjects already on its timetable.
Missing a subject? Check the program, year and semester in <a href="program-subjects">Curriculum</a>.</p>
<p><b>Qualified</b> means the instructor can teach the subject. This carries over to future terms.
<b>Preferred</b> means they want to teach it this semester.</p>
<p class="small text-muted">Several instructors can share a subject. The scheduler assigns classes when you generate a draft.</p>

<?php if (isset($_SESSION['prefs_saved_name'])): ?><p role="status" class="alert alert-success">Saved for <?= availabilityEscape($_SESSION['prefs_saved_name']) ?>. Changes apply to the next draft.</p><?php endif; unset($_SESSION['prefs_saved_name']); ?>
<form method="get" class="mb-3"><label for="faculty" class="form-label fw-semibold">Instructor</label>
<select id="faculty" name="faculty" class="form-select">
<?php if (!$valid): ?><option value="">Select an active instructor</option><?php endif; ?>
<?php foreach ($faculty as $person): ?><option value="<?= (int)$person['id'] ?>" <?= $id===(int)$person['id']?'selected':'' ?>><?= availabilityEscape($person['last_name'].', '.$person['first_name'].' · '.$person['department']) ?></option><?php endforeach; ?>
</select><noscript><button class="btn btn-outline-primary">Load</button></noscript></form>
<?php if ($valid && $subjects):
$historyQuery=$pdo->prepare("SELECT subject_id,COUNT(DISTINCT (academic_year_id,semester_id))
    FROM schedules WHERE instructor_id=? AND status='PUBLISHED'
    AND NOT (academic_year_id=? AND semester_id=?) GROUP BY subject_id");
$historyQuery->execute([$id,$key[0],$key[1]]);
$history=$historyQuery->fetchAll(PDO::FETCH_KEY_PAIR);
?>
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
<?php if (!$eligible && isset($history[$sid])): ?>
<p class="small text-primary mb-2">Suggested for review · Taught in <?= (int)$history[$sid] ?> other published term(s). Confirm eligibility before checking Qualified.</p>
<?php endif ?>
<?php if (!empty($subject['schedule_only'])): ?>
<p class="small mb-2">On this timetable only. Check the <a href="program-subjects">curriculum</a> before generating a new draft.</p>
<?php endif; ?>
<?php if (!empty($subject['assigned'])): ?>
<p class="small mb-2 <?= $eligible?'text-primary':'text-danger' ?>">Assigned on the <?= availabilityEscape(strtolower(implode(' and ',array_keys($subject['assigned'])))) ?> timetable.<?= $eligible?'':' No qualification on file. Confirm eligibility before checking Qualified.' ?></p>
<?php endif; ?>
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
    const normalize = value => value.toLowerCase().replace(/[\s‐‑–—-]+/g,'');
    const rows = Array.from(form.querySelectorAll('[data-subject]'), el => ({
        el, name:normalize(el.querySelector('legend').textContent),
        qualified:el.querySelector('input'), preferred:el.querySelector('[data-pref]')
    }));
    function refresh() {
        let qualified=0, preferred=0, visible=0;
        dirty=false;
        const query=normalize(search.value);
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

<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

</body></html>
