<?php
declare(strict_types=1);
require_once __DIR__.'/includes/require-admin.php';
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/scheduling-term.php';
function availabilityEscape(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
$term = currentSchedulingTerm($pdo);

$terms=$pdo->query("SELECT DISTINCT ay.id AS year_id,sem.id AS semester_id,ay.academic_year,sem.semester_name FROM schedules s JOIN academic_years ay ON ay.id=s.academic_year_id JOIN semesters sem ON sem.id=s.semester_id WHERE s.status IN ('DRAFT','APPROVED','PUBLISHED') ORDER BY ay.academic_year DESC,sem.id")->fetchAll(PDO::FETCH_ASSOC);
function periodKey(array $row): string { return $row['year_id'].'-'.$row['semester_id']; }
$periods=[];
foreach ($terms as $item) $periods[periodKey($item)]=$item;
$period=$_GET['term'] ?? ($term && isset($periods[periodKey($term)]) ? periodKey($term) : array_key_first($periods));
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
        #main .schedule-list-title { font-size: 28px; font-weight: 600; }
        #main .schedule-list-term { font-size: 18px; font-weight: 600; }
        .schedule-list-filters .form-select { max-width: 100%; }
        .schedule-list .table { margin-bottom: 0; }
        #main .schedule-list .table th {
            font-size: 14px;
            font-weight: 600;
            letter-spacing: normal;
            text-transform: none;
        }
        .schedule-list :is(th, td) { padding: 10px 12px; vertical-align: top; }
        .schedule-list td { font-size: 15px; }
        .schedule-list [data-key="course"] strong { font-weight: 600; }
        .schedule-list [data-key="time"] { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .schedule-status { font-weight: 600; }
        .schedule-status[data-status="PUBLISHED"] { color: var(--success-text, currentColor); }
        .schedule-list-count { margin-top: 12px; }
        @media print { .schedule-list td { font-size: 10pt; } }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>
<body>

<?php require __DIR__ . '/includes/admin-header.php'; ?>


<main id="main" class="main">
<div class="pagetitle"><h1 class="schedule-list-title">View and print schedules</h1></div>
<style>@media print{#header,#sidebar,form,footer,.back-to-top,.pagetitle{display:none!important}#main{margin:0!important;padding:0!important}.table-responsive{overflow:visible}tr{break-inside:avoid}body{background:white!important}table{font-size:10pt}}</style>
<?php if (!$rows): ?><p>No saved timetable for this term.</p><?php endif; ?>
<form class="schedule-list-filters d-flex flex-wrap gap-2 my-3">
<select name="term" aria-label="Term" onchange="this.form.submit()" class="form-select w-auto">
<?php foreach ($periods as $code=>$item): ?><option value="<?= $code ?>" <?= $period===$code?'selected':'' ?>><?= availabilityEscape($item['academic_year'].' · '.$item['semester_name']) ?></option><?php endforeach; ?></select>
<?php foreach (['section_code'=>'blocks','faculty'=>'faculty','room_code'=>'rooms','status'=>'statuses'] as $field=>$label):
$choices=array_unique(array_column($rows,$field));natcasesort($choices); ?>
<select class="form-select w-auto" aria-label="<?= $label ?>" data-field="<?= $field ?>"><option value="">All <?= $label ?></option>
<?php foreach ($choices as $value): ?><option value="<?= availabilityEscape($value) ?>"><?= availabilityEscape($field === 'status' ? ucfirst(strtolower($value)) : $value) ?></option><?php endforeach; ?></select>
<?php endforeach; ?>
<button type="button" class="btn btn-primary" onclick="window.print()">Print / Save PDF</button>
<button type="button" class="btn btn-outline-primary" id="export-schedules" <?= $rows ? '' : 'disabled' ?>>Export CSV for Excel</button>
</form>
<?php if ($rows): ?>
<h2 class="schedule-list-term"><?= availabilityEscape($periods[$period]['academic_year'].' · '.$periods[$period]['semester_name']) ?></h2>
<p id="matches" class="schedule-list-count" role="status"></p>
<div class="schedule-list table-responsive"><table class="table table-striped" id="schedule-list"><thead><tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Block</th><th scope="col">Subject</th><th scope="col">Faculty</th><th scope="col">Room</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr>
<?php foreach (['day_of_week'=>ucfirst(strtolower($row['day_of_week'])),'time'=>substr($row['start_time'],0,5).' – '.substr($row['end_time'],0,5),'section_code'=>$row['section_code'],'course'=>$row['subject_name'],'faculty'=>$row['faculty'],'room_code'=>$row['room_code'],'status'=>$row['status']] as $field=>$value): ?>
<td data-key="<?= $field ?>">
    <?php if ($field === 'course'): ?><strong><?= availabilityEscape($row['subject_code']) ?></strong> · <?php endif; ?>
    <?php if ($field === 'status'): ?>
        <span class="schedule-status" data-status="<?= availabilityEscape($value) ?>"><?= availabilityEscape(ucfirst(strtolower($value))) ?></span>
    <?php else: ?>
        <?= availabilityEscape($value) ?>
    <?php endif; ?>
</td>
<?php endforeach; ?>
</tr><?php endforeach; ?></tbody></table></div>
<script>
const filters=[...document.querySelectorAll('select[data-field]')];
const scheduleTable = document.getElementById('schedule-list');
const scheduleRows = [...scheduleTable.tBodies[0].rows];
const exportButton = document.getElementById('export-schedules');
function filterSchedule(){
 let count=0;
 scheduleRows.forEach(row=>{
   row.hidden=filters.some(el=>{
     const cell = row.querySelector('[data-key="'+el.dataset.field+'"]');
     const value = cell.firstElementChild?.dataset.status ?? cell.textContent.trim();
     return el.value && value !== el.value;
   });
   if(!row.hidden) count++;
 });
 document.getElementById('matches').textContent = count === 0 ? 'No meetings match these filters.' : count + (count === 1 ? ' meeting' : ' meetings');
 exportButton.disabled = count === 0;
}
function csvField(cell) {
 const text = cell.textContent.trim().replace(/\s+/g, ' ');
 // Keep spreadsheet apps from interpreting schedule data as formulas.
 const safeText = /^[=+@-]/.test(text) ? "'" + text : text;
 return '"' + safeText.replace(/"/g, '""') + '"';
}
exportButton.addEventListener('click', () => {
 const exportedRows = [...scheduleTable.tHead.rows, ...scheduleRows.filter(row => !row.hidden)];
 const csv = exportedRows.map(row => [...row.cells].map(csvField).join(',')).join('\r\n');
 const url = URL.createObjectURL(new Blob(['\uFEFF', csv + '\r\n'], {type: 'text/csv;charset=utf-8'}));
 const link = document.createElement('a');
 link.href = url;
 link.download = 'schedule-' + document.querySelector('select[name="term"]').value + '.csv';
 document.body.appendChild(link);
 link.click();
 link.remove();
 setTimeout(() => URL.revokeObjectURL(url), 1000);
});
filters.forEach(el=>el.addEventListener('change',filterSchedule));filterSchedule();
</script><?php endif; ?></main>

<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

</body></html>
