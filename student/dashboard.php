<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/../config/database.php';

if (($_SESSION['role'] ?? '') !== 'STUDENT') {
    header('Location: ../login.php');
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$studentStmt = $pdo->prepare("
    SELECT st.id, st.student_number, st.first_name, st.middle_name, st.last_name,
           st.section_id, sec.section_code, p.program_code, yl.year_name
    FROM students st
    LEFT JOIN sections sec ON sec.id = st.section_id
    LEFT JOIN programs p ON p.id = st.program_id
    LEFT JOIN year_levels yl ON yl.id = st.year_level_id
    WHERE st.user_id = ? AND st.status = 'ACTIVE'
    LIMIT 1
");
$studentStmt->execute([$userId]);
$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(403);
    exit('Your student account is not linked to an active student profile. Contact the scheduling administrator.');
}

$sectionId = (int)($student['section_id'] ?? 0);
if ($sectionId <= 0) {
    $registrationStmt = $pdo->prepare("
        SELECT section_id
        FROM student_registrations
        WHERE student_id = ?
          AND section_id IS NOT NULL
          AND status IN ('APPROVED', 'ENROLLED', 'ACTIVE')
        ORDER BY registered_at DESC
        LIMIT 1
    ");
    $registrationStmt->execute([(int)$student['id']]);
    $sectionId = (int)($registrationStmt->fetchColumn() ?: 0);
    if ($sectionId > 0) {
        $sectionCodeStmt = $pdo->prepare('SELECT section_code FROM sections WHERE id = ?');
        $sectionCodeStmt->execute([$sectionId]);
        $student['section_code'] = $sectionCodeStmt->fetchColumn() ?: null;
    }
}

$currentPeriod = $pdo->query("
    SELECT
        (SELECT id FROM academic_years WHERE status = 'ACTIVE' ORDER BY id DESC LIMIT 1) AS year_id,
        (SELECT id FROM semesters WHERE status = 'ACTIVE' ORDER BY id LIMIT 1) AS semester_id
")->fetch(PDO::FETCH_ASSOC) ?: [];

$registration = null;
if (!empty($currentPeriod['year_id']) && !empty($currentPeriod['semester_id'])) {
    $registrationStmt = $pdo->prepare("SELECT id, section_id, enrollment_type FROM student_registrations
        WHERE student_id = ? AND academic_year_id = ? AND semester_id = ? AND UPPER(status) IN ('APPROVED', 'ENROLLED', 'ACTIVE')
        ORDER BY registered_at DESC LIMIT 1");
    $registrationStmt->execute([(int)$student['id'], (int)$currentPeriod['year_id'], (int)$currentPeriod['semester_id']]);
    $registration = $registrationStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($registration && $registration['section_id'] !== null) {
        $sectionId = (int)$registration['section_id'];
        $sectionCodeStmt = $pdo->prepare('SELECT section_code FROM sections WHERE id = ?');
        $sectionCodeStmt->execute([$sectionId]);
        $student['section_code'] = $sectionCodeStmt->fetchColumn() ?: null;
    }
}

$enrollmentType = strtoupper((string)($registration['enrollment_type'] ?? 'REGULAR'));
$scheduleSql = "
    SELECT s.id, ay.academic_year, sem.semester_name,
           sub.subject_code, sub.subject_name,
           CONCAT(i.first_name, ' ', CONCAT(COALESCE(i.middle_name, ''), ' '), i.last_name) AS instructor_name,
           r.room_code, ts.day_of_week, ts.start_time, ts.end_time
    FROM schedules s
    INNER JOIN academic_years ay ON ay.id = s.academic_year_id
    INNER JOIN semesters sem ON sem.id = s.semester_id
    INNER JOIN subjects sub ON sub.id = s.subject_id
    INNER JOIN instructors i ON i.id = s.instructor_id
    INNER JOIN rooms r ON r.id = s.room_id
    INNER JOIN time_slots ts ON ts.id = s.time_slot_id
    WHERE s.status = 'PUBLISHED' AND s.academic_year_id = ? AND s.semester_id = ?
    ORDER BY CASE UPPER(ts.day_of_week)
        WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
        WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 ELSE 7 END,
        ts.start_time, sub.subject_code
";
$scheduleParams = [(int)($currentPeriod['year_id'] ?? 0), (int)($currentPeriod['semester_id'] ?? 0)];
if ($enrollmentType === 'IRREGULAR' && $registration) {
    $scheduleSql = str_replace('    WHERE s.status', "    INNER JOIN schedule_enrollment_assignments sea ON sea.schedule_id = s.id
    INNER JOIN student_subject_enrollments sse ON sse.id = sea.enrollment_id
    WHERE sse.registration_id = ? AND s.status", $scheduleSql);
    array_unshift($scheduleParams, (int)$registration['id']);
} else {
    $scheduleSql = str_replace('    WHERE s.status', '    WHERE s.section_id = ? AND s.status', $scheduleSql);
    array_unshift($scheduleParams, $sectionId);
}
$scheduleStmt = $pdo->prepare($scheduleSql);
$scheduleStmt->execute($scheduleParams);
$schedules = $scheduleStmt->fetchAll(PDO::FETCH_ASSOC);

$fullName = trim($student['first_name'] . ' ' . ($student['middle_name'] ?? '') . ' ' . $student['last_name']);
$periodLabel = '';
if ($schedules) {
    $periodLabel = $schedules[0]['academic_year'] . ' · ' . $schedules[0]['semester_name'];
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Student Schedule | PITA Smart Scheduler</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fc;color:#17243a;font:15px Inter,system-ui,-apple-system,"Segoe UI",sans-serif}header{background:#fff;border-bottom:1px solid #dce4f0;padding:16px clamp(16px,4vw,44px);display:flex;justify-content:space-between;gap:14px;align-items:center}.brand{font-weight:750}a{color:#153b9a;text-decoration:none}a:hover{text-decoration:underline}main{max-width:1050px;margin:28px auto;padding:0 18px 48px}h1{font-size:27px;margin:0 0 8px}h2{font-size:18px;margin:0 0 12px}.muted{color:#687991;line-height:1.5}.card{background:#fff;border:1px solid #e1e8f2;border-radius:14px;margin:18px 0;padding:20px;box-shadow:0 4px 18px #1831560a}.pill{display:inline-block;background:#e7efff;color:#173c9c;border-radius:99px;padding:6px 10px;font-size:13px;font-weight:650;margin-top:8px}.table{width:100%;border-collapse:collapse;min-width:650px}.table th,.table td{text-align:left;border-bottom:1px solid #edf0f5;padding:11px;vertical-align:top}.table th{color:#52627a;background:#f8faff;font-size:13px}.overflow{overflow:auto}.empty{padding:20px;border-radius:9px;background:#f8faff;color:#5b6d85}
@media(max-width:650px){header{align-items:flex-start;flex-direction:column}.card{padding:15px}}
</style>
</head>
<body>
<header><div class="brand">PITA · Student portal</div><nav><a href="dashboard.php">My schedule</a> &nbsp; · &nbsp; <a href="../logout.php">Log out</a></nav></header>
<main>
  <h1>Hello, <?= e($fullName) ?></h1>
  <p class="muted"><?= e(($student['program_code'] ?: 'Student') . ($student['year_name'] ? ' · ' . $student['year_name'] : '')) ?> · <?= $enrollmentType === 'IRREGULAR' ? 'Your schedule follows your enrolled subjects.' : 'Your schedule follows your section curriculum.' ?></p>
  <section class="card">
    <h2>My class schedule</h2>
    <p class="pill"><?= $enrollmentType === 'IRREGULAR' ? 'Irregular enrollment' : e($student['section_code'] ?: 'Section not assigned') ?><?= $periodLabel !== '' ? ' · ' . e($periodLabel) : '' ?></p>
    <?php if ($enrollmentType !== 'IRREGULAR' && $sectionId <= 0): ?>
      <div class="empty">No section is linked to your account yet. Contact the scheduling administrator to assign your section.</div>
    <?php elseif (!$schedules): ?>
      <div class="empty">There is no published schedule for <?= $enrollmentType === 'IRREGULAR' ? 'your enrolled subjects' : 'your section' ?> in the active academic period yet.</div>
    <?php else: ?>
      <div class="overflow"><table class="table"><thead><tr><th>Day and time</th><th>Subject</th><th>Instructor</th><th>Room</th></tr></thead><tbody>
      <?php foreach ($schedules as $schedule): ?>
        <tr><td><?= e(ucfirst(strtolower($schedule['day_of_week']))) ?><br><?= e(substr((string)$schedule['start_time'], 0, 5)) ?>–<?= e(substr((string)$schedule['end_time'], 0, 5)) ?></td><td><?= e($schedule['subject_code']) ?> · <?= e($schedule['subject_name']) ?></td><td><?= e($schedule['instructor_name']) ?></td><td><?= e($schedule['room_code']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
</main>
<script src="/js/theme-mode.min.js?v=18"></script>
</body>
</html>
