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

$calendarDayNames = [
    'MONDAY' => ['full' => 'Monday', 'short' => 'Mon'],
    'TUESDAY' => ['full' => 'Tuesday', 'short' => 'Tue'],
    'WEDNESDAY' => ['full' => 'Wednesday', 'short' => 'Wed'],
    'THURSDAY' => ['full' => 'Thursday', 'short' => 'Thu'],
    'FRIDAY' => ['full' => 'Friday', 'short' => 'Fri'],
    'SATURDAY' => ['full' => 'Saturday', 'short' => 'Sat'],
    'SUNDAY' => ['full' => 'Sunday', 'short' => 'Sun'],
];
$calendarDays = [];
$earliestScheduleMinute = 24 * 60;
$latestScheduleMinute = 0;
foreach ($schedules as $schedule) {
    $dayKey = strtoupper((string)$schedule['day_of_week']);
    $calendarDays[$dayKey] = $calendarDayNames[$dayKey] ?? [
        'full' => ucfirst(strtolower($dayKey)),
        'short' => ucfirst(substr(strtolower($dayKey), 0, 3)),
    ];
    $startParts = array_pad(array_map('intval', explode(':', substr((string)$schedule['start_time'], 0, 5))), 2, 0);
    $endParts = array_pad(array_map('intval', explode(':', substr((string)$schedule['end_time'], 0, 5))), 2, 0);
    $earliestScheduleMinute = min($earliestScheduleMinute, $startParts[0] * 60 + $startParts[1]);
    $latestScheduleMinute = max($latestScheduleMinute, $endParts[0] * 60 + $endParts[1]);
}
$calendarStartHour = $schedules ? (int)floor($earliestScheduleMinute / 60) : 8;
$calendarEndHour = $schedules ? (int)ceil($latestScheduleMinute / 60) : 17;
$calendarEndHour = min(24, max($calendarStartHour + 1, $calendarEndHour));
$calendarHours = $calendarEndHour - $calendarStartHour;
$calendarHourHeight = 72;
$formatCalendarHour = static function (int $hour): string {
    if ($hour >= 24) {
        return '12:00 AM';
    }
    $displayHour = $hour % 12 ?: 12;
    return $displayHour . ':00 ' . ($hour < 12 ? 'AM' : 'PM');
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#00005B">
<title>Student Schedule | PITA Smart Scheduler</title>
<link rel="icon" href="/img/pita.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="/bootstrap-icons/bootstrap-icons.css">
<link rel="stylesheet" href="/css/style.min.css">
<link rel="stylesheet" href="/css/building-preview.css?v=7">
<link rel="stylesheet" href="/css/student-dashboard.css?v=2">
</head>
<body class="student-portal">
<div class="student-ambient" aria-hidden="true"></div>
<header class="site-header student-header" data-theme-before-nav>
  <div class="student-container">
    <div class="header-inner">
      <a class="institution" href="/index.php" aria-label="Polytechnic Institute of Tabaco home">
        <img class="institution-logo" src="/img/pita-optimized.png" width="52" height="52" alt="Polytechnic Institute of Tabaco">
        <span class="institution-name"><strong>Polytechnic Institute of Tabaco</strong><span>Smart Class Scheduling</span></span>
      </a>
      <div class="pita-header-actions">
        <nav class="main-navigation" aria-label="Student navigation">
          <a href="#schedule">My schedule</a>
          <a href="#building">Building</a>
          <a href="/logout.php" class="login-badge">Log out</a>
        </nav>
      </div>
    </div>
  </div>
</header>

<main id="main" class="student-main">
  <section class="hero student-hero" aria-labelledby="student-welcome-title">
    <div class="student-container student-hero-inner">
      <div class="student-hero-content">
        <p class="student-kicker">STUDENT PORTAL</p>
        <h1 id="student-welcome-title" class="student-hero-title">Hello, <?= e($fullName) ?></h1>
        <p class="student-hero-description"><?= e(($student['program_code'] ?: 'Student') . ($student['year_name'] ? ' · ' . $student['year_name'] : '')) ?>. <?= $enrollmentType === 'IRREGULAR' ? 'Your schedule follows your enrolled subjects.' : 'Your schedule follows your section curriculum.' ?></p>
        <div class="student-hero-details">
          <span><i class="bi bi-mortarboard" aria-hidden="true"></i><?= e($student['section_code'] ?: ($enrollmentType === 'IRREGULAR' ? 'Irregular enrollment' : 'Section not assigned')) ?></span>
          <?php if ($periodLabel !== ''): ?><span><i class="bi bi-calendar3" aria-hidden="true"></i><?= e($periodLabel) ?></span><?php endif; ?>
        </div>
        <div class="student-hero-actions">
          <a class="student-primary-button" href="#schedule"><i class="bi bi-calendar-week" aria-hidden="true"></i>View my schedule</a>
          <a class="student-secondary-button" href="#building">Explore the building</a>
        </div>
      </div>

      <section class="student-schedule-card" id="schedule" aria-labelledby="schedule-title">
        <div class="student-schedule-heading">
          <div>
            <h2 id="schedule-title">My weekly calendar</h2>
            <p>Published classes for your current academic period.</p>
          </div>
          <span class="student-sample-badge"><i class="bi bi-check2-circle" aria-hidden="true"></i>Published</span>
        </div>
        <?php if ($enrollmentType !== 'IRREGULAR' && $sectionId <= 0): ?>
          <div class="student-empty">No section is linked to your account yet. Contact the scheduling administrator to assign your section.</div>
        <?php elseif (!$schedules): ?>
          <div class="student-empty">There is no published schedule for <?= $enrollmentType === 'IRREGULAR' ? 'your enrolled subjects' : 'your section' ?> in the active academic period yet.</div>
        <?php else: ?>
          <div class="student-calendar-viewport" tabindex="0" role="region" aria-label="Weekly class calendar. Scroll horizontally to see all days.">
            <div class="student-calendar" style="--calendar-days:<?= count($calendarDays) ?>;--calendar-hours:<?= $calendarHours ?>;--calendar-hour-height:<?= $calendarHourHeight ?>px;--calendar-height:<?= $calendarHours * $calendarHourHeight ?>px;">
              <div class="student-calendar-header">
                <span class="student-calendar-time-heading">Time</span>
                <?php foreach ($calendarDays as $day): ?><span><?= e($day['short']) ?></span><?php endforeach; ?>
              </div>
              <div class="student-calendar-body">
                <div class="student-calendar-time-axis" aria-hidden="true">
                  <?php for ($hour = $calendarStartHour; $hour <= $calendarEndHour; $hour++): ?>
                    <span style="top:<?= ($hour - $calendarStartHour) * $calendarHourHeight ?>px"><?= e($formatCalendarHour($hour)) ?></span>
                  <?php endfor; ?>
                </div>
                <?php foreach ($calendarDays as $dayKey => $day): ?>
                  <div class="student-calendar-day" role="group" aria-label="<?= e($day['full']) ?>" style="--calendar-hours:<?= $calendarHours ?>;--calendar-hour-height:<?= $calendarHourHeight ?>px;">
                    <?php foreach ($schedules as $schedule): ?>
                      <?php if (strtoupper((string)$schedule['day_of_week']) !== $dayKey) { continue; } ?>
                      <?php
                        $eventStartParts = array_pad(array_map('intval', explode(':', substr((string)$schedule['start_time'], 0, 5))), 2, 0);
                        $eventEndParts = array_pad(array_map('intval', explode(':', substr((string)$schedule['end_time'], 0, 5))), 2, 0);
                        $eventStartMinute = $eventStartParts[0] * 60 + $eventStartParts[1];
                        $eventEndMinute = $eventEndParts[0] * 60 + $eventEndParts[1];
                        $eventDuration = max(1, $eventEndMinute - $eventStartMinute);
                        $eventTop = max(0, ($eventStartMinute - $calendarStartHour * 60) * $calendarHourHeight / 60);
                        $eventHeight = max(32, $eventDuration * $calendarHourHeight / 60);
                        $eventStartLabel = substr((string)$schedule['start_time'], 0, 5);
                        $eventEndLabel = substr((string)$schedule['end_time'], 0, 5);
                        $eventDescription = $schedule['subject_code'] . ' · ' . $schedule['subject_name'] . ' · ' . $day['full'] . ' ' . $eventStartLabel . '–' . $eventEndLabel . ' · ' . $schedule['room_code'] . ' · ' . $schedule['instructor_name'];
                      ?>
                      <article class="student-calendar-event<?= $eventDuration < 60 ? ' student-calendar-event--short' : '' ?>" style="top:<?= e(number_format($eventTop, 2, '.', '')) ?>px;height:<?= e(number_format($eventHeight, 2, '.', '')) ?>px;" aria-label="<?= e($eventDescription) ?>" title="<?= e($eventDescription) ?>">
                        <strong><?= e($schedule['subject_code']) ?></strong>
                        <span class="student-calendar-event-name"><?= e($schedule['subject_name']) ?></span>
                        <small><?= e($eventStartLabel) ?>–<?= e($eventEndLabel) ?> · <?= e($schedule['room_code']) ?></small>
                        <small class="student-calendar-event-instructor"><?= e($schedule['instructor_name']) ?></small>
                      </article>
                    <?php endforeach; ?>
                  </div>
                <?php endforeach; ?>
              </div>
              <p class="student-calendar-mobile-hint">Swipe horizontally to view the full week.</p>
            </div>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </section>

  <section class="student-building-section" id="building" aria-labelledby="building-title">
    <div class="student-container">
      <div class="student-section-heading">
        <div><p class="student-kicker">CAMPUS / BUILDING PREVIEW</p><h2 id="building-title">Explore the school</h2><p>Choose a floor, rotate the model, and tap a room to see where it sits.</p></div>
        <span class="building-stage">Interactive model</span>
      </div>
      <div class="building-workspace">
        <section class="building-view" aria-label="Interactive building model">
          <div class="building-toolbar">
            <div class="building-floor-tabs" role="group" aria-label="Choose a floor">
              <button type="button" data-floor="all" aria-pressed="true">All floors</button>
              <button type="button" data-floor="0" aria-pressed="false">Ground</button>
              <button type="button" data-floor="1" aria-pressed="false">2nd</button>
              <button type="button" data-floor="2" aria-pressed="false">3rd</button>
              <button type="button" data-floor="3" aria-pressed="false">4th</button>
            </div>
            <label class="building-explode"><input id="buildingExplode" type="checkbox" checked> Separate floors</label>
          </div>
          <div class="building-scene" id="buildingScene">
            <svg id="buildingModel" viewBox="0 0 880 720" role="img" aria-label="Four-storey school building model. Drag to rotate and select a room for details."></svg>
            <div class="building-scene-caption"><span class="building-dot"></span><span id="buildingViewLabel">Four floors · 24 spaces</span></div>
          </div>
          <div class="building-controls">
            <div class="building-orbit" role="group" aria-label="Building view controls">
              <button type="button" id="buildingLeft" aria-label="Rotate left">↶</button>
              <button type="button" id="buildingReset">Reset view</button>
              <button type="button" id="buildingPlan" aria-pressed="false">Top view</button>
              <button type="button" id="buildingRight" aria-label="Rotate right">↷</button>
            </div>
            <div class="building-camera">
              <div class="building-orbit" role="group" aria-label="Zoom building">
                <button type="button" id="buildingZoomOut" aria-label="Zoom out">−</button>
                <output id="buildingZoomValue" aria-label="Zoom level">100%</output>
                <button type="button" id="buildingZoomIn" aria-label="Zoom in">+</button>
              </div>
              <label class="building-tilt" for="buildingTilt">Tilt <input id="buildingTilt" type="range" min="15" max="65" step="1" value="33"><output id="buildingTiltValue" for="buildingTilt">33°</output></label>
            </div>
          </div>
          <div class="building-footnote"><span>Drag to rotate · Ctrl + mouse wheel to zoom · Tap a room for details</span><span>Sketch-based layout · Approximate dimensions</span></div>
        </section>
        <aside class="building-info" aria-label="Building details">
          <div class="building-detail" aria-live="polite">
            <span class="building-eyebrow" id="buildingDetailFloor">THE BUILDING</span>
            <h2 id="buildingDetailTitle">Four levels. One clear view.</h2>
            <p id="buildingDetailText">Choose a floor to see its room labels, central hallway, front balconies, and stairs.</p>
            <div class="building-detail-note" id="buildingDetailNote">This preview shows the building layout only; it is not connected to live class information.</div>
          </div>
          <div class="building-room-panel" hidden><h2>Rooms on this floor</h2><div id="buildingRoomList"></div></div>
          <div class="building-drive-note"><i class="bi bi-signpost-split" aria-hidden="true"></i><div><strong>Central hallway</strong><p>A hallway connects the rooms in both wings on every floor. The upper-floor balconies mark the front of the building.</p></div></div>
        </aside>
      </div>
    </div>
  </section>
</main>
<script src="/js/theme-mode.min.js?v=21"></script>
<script src="/js/building-preview.min.js?v=9"></script>
</body>
</html>
