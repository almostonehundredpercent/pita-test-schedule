<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

if (!hasApplicationSession()) {
    redirect('login');
}

startApplicationSession();

if (($_SESSION['role'] ?? '') !== 'STUDENT') {
    redirect('login');
}

session_write_close();
require_once __DIR__ . '/../config/database.php';
$dashboardQueryOptions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
    ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
    : [];

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$studentStmt = $pdo->prepare("
    SELECT st.id, st.first_name, st.middle_name, st.last_name,
           COALESCE(active_registration.section_id, st.section_id, fallback_registration.section_id) AS section_id,
           sec.section_code, p.program_code, yl.year_name, period.year_id, period.semester_id,
           active_registration.id AS registration_id, active_registration.enrollment_type
    FROM students st
    CROSS JOIN (
        SELECT
            (SELECT id FROM academic_years WHERE status = 'ACTIVE' ORDER BY id DESC LIMIT 1) AS year_id,
            (SELECT id FROM semesters WHERE status = 'ACTIVE' ORDER BY id LIMIT 1) AS semester_id
    ) period
    LEFT JOIN student_registrations active_registration ON active_registration.id = (
        SELECT sr.id FROM student_registrations sr
        WHERE sr.student_id = st.id AND sr.academic_year_id = period.year_id
          AND sr.semester_id = period.semester_id AND UPPER(sr.status) IN ('APPROVED', 'ENROLLED', 'ACTIVE')
        ORDER BY sr.registered_at DESC LIMIT 1
    )
    LEFT JOIN student_registrations fallback_registration ON fallback_registration.id = (
        SELECT sr.id FROM student_registrations sr
        WHERE sr.student_id = st.id AND sr.section_id IS NOT NULL
          AND sr.status IN ('APPROVED', 'ENROLLED', 'ACTIVE')
          AND st.section_id IS NULL AND active_registration.section_id IS NULL
        ORDER BY sr.registered_at DESC LIMIT 1
    )
    LEFT JOIN sections sec ON sec.id = COALESCE(active_registration.section_id, st.section_id, fallback_registration.section_id)
    LEFT JOIN programs p ON p.id = st.program_id
    LEFT JOIN year_levels yl ON yl.id = st.year_level_id
    WHERE st.user_id = ? AND st.status = 'ACTIVE'
    LIMIT 1
", $dashboardQueryOptions);
$studentStmt->execute([$userId]);
$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(403);
    exit('Your student account is not linked to an active student profile. Contact the scheduling administrator.');
}

$sectionId = (int)($student['section_id'] ?? 0);
$registrationId = (int)($student['registration_id'] ?? 0);

$enrollmentType = strtoupper((string)($student['enrollment_type'] ?? 'REGULAR'));
if (($_GET['view'] ?? '') === 'building-data') {
    $buildingRooms = $pdo->query("SELECT id, room_code, room_name, floor, room_type FROM rooms ORDER BY room_code")
        ->fetchAll(PDO::FETCH_ASSOC);
    $campusSchedules = [];
    $ownScheduleIds = [];
    $activeYearId = (int)($student['year_id'] ?? 0);
    $activeSemesterId = (int)($student['semester_id'] ?? 0);
    if ($activeYearId > 0 && $activeSemesterId > 0) {
        $isOwnClassSql = 'CASE WHEN s.section_id = ? THEN 1 ELSE 0 END';
        $ownerId = $sectionId;
        if ($enrollmentType !== 'REGULAR' && $registrationId > 0) {
            $isOwnClassSql = "CASE WHEN EXISTS (
                SELECT 1 FROM schedule_enrollment_assignments sea
                INNER JOIN student_subject_enrollments sse ON sse.id = sea.enrollment_id
                WHERE sea.schedule_id = s.id AND sse.registration_id = ?
            ) THEN 1 ELSE 0 END";
            $ownerId = $registrationId;
        }
        $campusScheduleStmt = $pdo->prepare(<<<SQL
            SELECT s.id AS schedule_id, r.id AS room_id, r.room_code,
                   sec.section_code, sub.subject_code, sub.subject_name,
                   CONCAT(i.first_name, ' ', CONCAT(COALESCE(i.middle_name, ''), ' '), i.last_name) AS instructor_name,
                   ts.day_of_week, ts.start_time, ts.end_time, $isOwnClassSql AS is_own_class
            FROM schedules s
            INNER JOIN sections sec ON sec.id = s.section_id
            INNER JOIN subjects sub ON sub.id = s.subject_id
            INNER JOIN instructors i ON i.id = s.instructor_id
            INNER JOIN rooms r ON r.id = s.room_id
            INNER JOIN time_slots ts ON ts.id = s.time_slot_id
            WHERE s.status = 'PUBLISHED' AND s.academic_year_id = ? AND s.semester_id = ?
            ORDER BY ts.day_of_week, ts.start_time, r.room_code, sub.subject_code
        SQL, $dashboardQueryOptions);
        $campusScheduleStmt->execute([$ownerId, $activeYearId, $activeSemesterId]);
        $campusSchedules = $campusScheduleStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    foreach ($campusSchedules as $schedule) {
        if ((int)$schedule['is_own_class'] === 1) {
            $ownScheduleIds[] = (string)$schedule['schedule_id'];
        }
    }
    $buildingPreviewPayload = [
        'serverEpochMs' => (int)floor(microtime(true) * 1000),
        'rooms' => array_map(static fn(array $room): array => [
            'id' => (int)$room['id'],
            'room_code' => (string)$room['room_code'],
            'room_name' => (string)$room['room_name'],
            'floor' => (string)($room['floor'] ?? ''),
            'room_type' => (string)($room['room_type'] ?? 'CLASSROOM'),
        ], $buildingRooms),
        'schedules' => array_map(static fn(array $schedule): array => [
            'schedule_id' => (string)$schedule['schedule_id'],
            'room_id' => (string)$schedule['room_id'],
            'room_code' => (string)$schedule['room_code'],
            'section_code' => (string)($schedule['section_code'] ?? ''),
            'subject_code' => (string)($schedule['subject_code'] ?? ''),
            'subject_name' => (string)($schedule['subject_name'] ?? ''),
            'instructor_name' => (string)($schedule['instructor_name'] ?? ''),
            'day_of_week' => (string)$schedule['day_of_week'],
            'start_time' => (string)$schedule['start_time'],
            'end_time' => (string)$schedule['end_time'],
        ], $campusSchedules),
        'ownScheduleIds' => $ownScheduleIds,
    ];
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode($buildingPreviewPayload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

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
$scheduleParams = [(int)($student['year_id'] ?? 0), (int)($student['semester_id'] ?? 0)];
if ($enrollmentType !== 'REGULAR' && $registrationId > 0) {
    $scheduleSql = str_replace('    WHERE s.status', "    INNER JOIN schedule_enrollment_assignments sea ON sea.schedule_id = s.id
    INNER JOIN student_subject_enrollments sse ON sse.id = sea.enrollment_id
    WHERE sse.registration_id = ? AND s.status", $scheduleSql);
    array_unshift($scheduleParams, $registrationId);
} else {
    $scheduleSql = str_replace('    WHERE s.status', '    WHERE s.section_id = ? AND s.status', $scheduleSql);
    array_unshift($scheduleParams, $sectionId);
}
$scheduleStmt = $pdo->prepare($scheduleSql, $dashboardQueryOptions);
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
$calendarDays = array_slice($calendarDayNames, 0, 5, true);
foreach ($schedules as $schedule) {
    $dayKey = strtoupper((string)$schedule['day_of_week']);
    if (isset($calendarDayNames[$dayKey]) && !isset($calendarDays[$dayKey])) {
        $calendarDays[$dayKey] = $calendarDayNames[$dayKey];
    } elseif (!isset($calendarDayNames[$dayKey]) && !isset($calendarDays[$dayKey])) {
        $calendarDays[$dayKey] = [
            'full' => ucfirst(strtolower($dayKey)),
            'short' => ucfirst(substr(strtolower($dayKey), 0, 3)),
        ];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../config/deployment-meta.php'; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#00005B">
<title>Student Schedule | PITA Smart Scheduler</title>
<link rel="icon" href="/img/pita.ico">
<link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">
<link rel="stylesheet" href="/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="/bootstrap-icons/portal-icons.css?v=1">
<link rel="stylesheet" href="/css/style.min.css">
<link rel="stylesheet" href="/css/building-preview.css?v=8">
<link rel="stylesheet" href="/css/student-dashboard.css?v=10">
<link rel="stylesheet" href="/css/mobile-directory.css?v=3">
</head>
<body class="student-portal">
<div class="student-ambient" aria-hidden="true"></div>
<header class="site-header student-header pita-directory" data-theme-before-nav>
  <div class="student-container">
    <div class="header-inner">
      <a class="institution" href="/index.php" aria-label="Polytechnic Institute of Tabaco home">
        <img class="institution-logo" src="/img/pita-optimized.webp" width="52" height="52" alt="Polytechnic Institute of Tabaco">
        <span class="institution-name"><strong>Polytechnic Institute of Tabaco</strong><span>Smart Class Scheduling</span></span>
      </a>
      <div class="pita-header-actions">
        <button
            class="navigation-toggle"
            type="button"
            aria-expanded="false"
            aria-controls="student-navigation"
            aria-label="Open navigation menu"
            hidden
        >
            <span class="navigation-toggle-label">Menu</span>
            <span class="nav-glyph" aria-hidden="true"><span></span><span></span><span></span></span>
        </button>
        <nav class="main-navigation directory-nav" id="student-navigation" aria-label="Student navigation">
            <span class="directory-heading" aria-hidden="true">Student portal</span>
            <a class="directory-schedule" href="#schedule"><i class="directory-icon bi bi-calendar-week" aria-hidden="true"></i><span>My schedule</span></a>
            <a class="directory-building" href="#building"><i class="directory-icon bi bi-building" aria-hidden="true"></i><span>Building</span></a>
            <a href="/portal/profile.php"><i class="directory-icon bi bi-person-circle" aria-hidden="true"></i><span>Profile</span></a>
            <a href="/logout.php" class="login-badge"><i class="directory-icon bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a>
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
        <p class="student-hero-description"><?= e(($student['program_code'] ?: 'Student') . ($student['year_name'] ? ' · ' . $student['year_name'] : '')) ?>. <?= $enrollmentType !== 'REGULAR' ? 'Your schedule follows your enrolled subjects.' : 'Your schedule follows your section curriculum.' ?></p>
        <div class="student-hero-details">
          <span><i class="bi bi-mortarboard" aria-hidden="true"></i><?= e($student['section_code'] ?: ($enrollmentType !== 'REGULAR' ? ucfirst(strtolower($enrollmentType)) . ' enrollment' : 'Section not assigned')) ?></span>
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
        <?php if ($enrollmentType === 'REGULAR' && $sectionId <= 0): ?>
          <div class="student-empty">No section is linked to your account yet. Contact the scheduling administrator to assign your section.</div>
        <?php elseif (!$schedules): ?>
          <div class="student-empty">There is no published schedule for <?= $enrollmentType !== 'REGULAR' ? 'your enrolled subjects' : 'your section' ?> in the active academic period yet.</div>
        <?php else: ?>
          <div class="student-calendar-viewport" tabindex="0" role="region" aria-label="Weekly class calendar. Scroll horizontally to see all days.">
            <div class="student-calendar" style="--calendar-days:<?= count($calendarDays) ?>;">
              <?php foreach ($calendarDays as $dayKey => $day): ?>
                <?php $daySchedules = array_values(array_filter($schedules, static fn(array $item): bool => strtoupper((string)$item['day_of_week']) === $dayKey)); ?>
                <section class="student-calendar-day" aria-labelledby="calendar-day-<?= e(strtolower($dayKey)) ?>">
                  <h3 id="calendar-day-<?= e(strtolower($dayKey)) ?>"><?= e($day['short']) ?></h3>
                  <div class="student-calendar-events">
                    <?php if (!$daySchedules): ?>
                      <p class="student-calendar-empty">No classes</p>
                    <?php else: ?>
                      <?php foreach ($daySchedules as $schedule): ?>
                        <?php
                          $startTimeValue = substr((string)$schedule['start_time'], 0, 5);
                          $endTimeValue = substr((string)$schedule['end_time'], 0, 5);
                          $startTimeDate = DateTimeImmutable::createFromFormat('!H:i', $startTimeValue);
                          $endTimeDate = DateTimeImmutable::createFromFormat('!H:i', $endTimeValue);
                          $eventStartLabel = $startTimeDate ? $startTimeDate->format('g:i A') : $startTimeValue;
                          $eventEndLabel = $endTimeDate ? $endTimeDate->format('g:i A') : $endTimeValue;
                          if ($startTimeDate && $endTimeDate && $startTimeDate->format('A') === $endTimeDate->format('A')) {
                              $eventTimeLabel = $startTimeDate->format('g:i') . '–' . $endTimeDate->format('g:i') . ' ' . $endTimeDate->format('A');
                          } else {
                              $eventTimeLabel = $eventStartLabel . '–' . $eventEndLabel;
                          }
                          $eventDescription = $schedule['subject_code'] . ' · ' . $schedule['subject_name'] . ' · ' . $day['full'] . ' ' . $eventStartLabel . '–' . $eventEndLabel . ' · ' . $schedule['room_code'] . ' · ' . $schedule['instructor_name'];
                        ?>
                        <article class="student-calendar-event" aria-label="<?= e($eventDescription) ?>" title="<?= e($eventDescription) ?>">
                          <span class="student-calendar-event-time"><?= e($eventTimeLabel) ?></span>
                          <strong><?= e($schedule['subject_code']) ?></strong>
                          <span class="student-calendar-event-name"><?= e($schedule['subject_name']) ?></span>
                          <small><?= e($schedule['room_code']) ?></small>
                        </article>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </section>
              <?php endforeach; ?>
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
            <div class="building-scene-caption"><span class="building-dot"></span><span id="buildingViewLabel">Four floors · 20 rooms</span><span id="buildingOccupancySummary" aria-live="polite">Preparing building…</span><time id="buildingPhtClock">Philippine time…</time><button type="button" id="buildingRetry" hidden>Retry</button></div>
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
              <div id="buildingRoomClasses" class="building-live-classes" hidden></div>
              <div class="building-detail-note" id="buildingDetailNote">Live class status follows published schedules and Philippine time.</div>
          </div>
          <div class="building-room-panel" hidden><h2>Rooms on this floor</h2><div id="buildingRoomList"></div></div>
          <div class="building-drive-note"><i class="bi bi-signpost-split" aria-hidden="true"></i><div><strong>Central hallway</strong><p>A hallway connects the rooms in both wings on every floor. The upper-floor balconies mark the front of the building.</p></div></div>
        </aside>
      </div>
    </div>
  </section>
</main>
<script src="/js/theme-mode.min.js?v=24"></script>
<script src="/js/mobile-directory.js?v=1" defer></script>
<script src="/js/student-building-loader.js?v=4" defer></script>
</body>
</html>
