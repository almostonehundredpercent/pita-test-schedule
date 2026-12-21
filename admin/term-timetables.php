<?php
declare(strict_types=1);
require_once __DIR__.'/includes/require-admin.php';
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/scheduling-term.php';
function availabilityEscape(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
$term = workingSchedulingTerm($pdo);

$terms=$pdo->query("SELECT DISTINCT ay.id AS year_id,sem.id AS semester_id,ay.academic_year,sem.semester_name FROM schedules s JOIN academic_years ay ON ay.id=s.academic_year_id JOIN semesters sem ON sem.id=s.semester_id WHERE s.status IN ('DRAFT','APPROVED','PUBLISHED') ORDER BY ay.academic_year DESC,sem.id")->fetchAll(PDO::FETCH_ASSOC);
function periodKey(array $row): string { return $row['year_id'].'-'.$row['semester_id']; }
$periods=[];
foreach ($terms as $item) $periods[periodKey($item)]=$item;
if ($term && !isset($periods[periodKey($term)])) $periods=[periodKey($term)=>$term]+$periods;
$period=$_GET['term'] ?? ($term ? periodKey($term) : array_key_first($periods));
$rows=[];
if (isset($periods[$period])) {
    $stmt=$pdo->prepare("SELECT ts.day_of_week,ts.start_time,ts.end_time,sec.section_code,sub.subject_code,sub.subject_name,i.first_name,i.last_name,r.room_code,s.status FROM schedules s
        JOIN sections sec ON sec.id=s.section_id JOIN subjects sub ON sub.id=s.subject_id
        JOIN time_slots ts ON ts.id=s.time_slot_id JOIN instructors i ON i.id=s.instructor_id JOIN rooms r ON r.id=s.room_id
        WHERE s.academic_year_id=? AND s.semester_id=? AND s.status IN ('DRAFT','APPROVED','PUBLISHED')
        ORDER BY CASE UPPER(ts.day_of_week) WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3 WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 ELSE 7 END,ts.start_time,sec.section_code");
    $stmt->execute(explode('-',$period));
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) $row['faculty']=$row['last_name'].', '.$row['first_name'];
    unset($row);
}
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
    <title>View and print schedules | PITA Smart Scheduler</title>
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
<div class="pagetitle"><h1>View and print schedules</h1></div>
<?php if (!$term && $periods && !isset($_GET['term'])): ?><p class="alert alert-info">No current semester. Showing a saved timetable. Check the term before printing.</p><?php endif; ?>
<style>
@media print {
  #header,#sidebar,#main form,footer,.back-to-top,.pagetitle {display:none!important}
  #main {margin:0!important;padding:0!important}
  #main .table-responsive {overflow:visible!important}
  body {background:white!important}
  #main .table {width:100%!important;min-width:0!important;table-layout:fixed;font-size:9pt}
  #main .table tr {break-inside:avoid}
  #main .table :is(th,td) {
    padding:4pt 2pt!important;white-space:normal!important;overflow:visible!important;
    text-overflow:clip!important;overflow-wrap:anywhere;vertical-align:top
  }
  #main .table th:first-child {width:68pt}
  #main .table th:nth-child(4) {width:22%}
  #main .table th:nth-child(5) {width:17%}
}
</style>
<?php if (!$rows): ?><p>No saved timetable for this term.</p><?php endif; ?>
<form class="d-flex flex-wrap gap-2 my-3">
<select name="term" aria-label="Term" onchange="this.form.submit()" class="form-select w-auto">
<?php foreach ($periods as $code=>$item): ?><option value="<?= $code ?>" <?= $period===$code?'selected':'' ?>><?= availabilityEscape($item['academic_year'].' · '.$item['semester_name']) ?></option><?php endforeach; ?></select>
<?php foreach (['section_code'=>'blocks','faculty'=>'faculty','room_code'=>'rooms','status'=>'statuses'] as $field=>$label):
$choices=array_unique(array_column($rows,$field));natcasesort($choices); ?>
<select class="form-select w-auto" aria-label="<?= $label ?>" data-field="<?= $field ?>"><option value="">All <?= $label ?></option>
<?php foreach ($choices as $value): ?><option><?= availabilityEscape($value) ?></option><?php endforeach; ?></select>
<?php endforeach; ?><button type="button" id="clear-filters" class="btn btn-outline-secondary" disabled>Clear filters</button>
<button type="button" id="print-results" class="btn btn-primary" <?= !$rows?'disabled':'' ?> onclick="window.print()">Print / Save PDF</button></form>
<?php if ($rows): ?>
<h2 class="h5"><?= availabilityEscape($periods[$period]['academic_year'].' · '.$periods[$period]['semester_name']) ?></h2>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Day</th><th>Time</th><th>Block</th><th>Subject</th><th>Faculty</th><th>Room</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr>
<?php foreach (['day_of_week'=>ucfirst(strtolower($row['day_of_week'])),'time'=>substr($row['start_time'],0,5).' – '.substr($row['end_time'],0,5),'section_code'=>$row['section_code'],'course'=>$row['subject_code'].' · '.$row['subject_name'],'faculty'=>$row['faculty'],'room_code'=>$row['room_code'],'status'=>$row['status']] as $field=>$value): ?><td data-key="<?= $field ?>"><?= availabilityEscape($value) ?></td><?php endforeach; ?>
</tr><?php endforeach; ?></tbody></table></div><p id="matches" role="status"></p>
<script>
const filters=[...document.querySelectorAll('select[data-field]')];
function filterSchedule(){
 let count=0;
 document.querySelectorAll('tbody tr').forEach(row=>{
   row.hidden=filters.some(el=>el.value && row.querySelector('[data-key="'+el.dataset.field+'"]').textContent.trim()!==el.value);
   if(!row.hidden) count++;
 });
 document.getElementById('matches').textContent=count ? count+' meetings' : 'No matching classes. Clear filters or choose another term.';
 document.getElementById('print-results').disabled=!count;
 document.getElementById('clear-filters').disabled=!filters.some(el=>el.value);
}
document.getElementById('clear-filters').onclick=()=>{filters.forEach(el=>el.value='');filterSchedule()};
filters.forEach(el=>el.addEventListener('change',filterSchedule));filterSchedule();
</script><?php endif; ?></main>

<footer id="footer" class="footer">
    <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

</body></html>
