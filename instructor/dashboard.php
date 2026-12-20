<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

if (!hasApplicationSession()) {
    redirect('login');
}

startApplicationSession();

if (($_SESSION['role'] ?? '') !== 'INSTRUCTOR') {
    redirect('login');
}

require_once __DIR__ . '/../config/database.php';

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$flash = $_SESSION['instructor_flash'] ?? null;
unset($_SESSION['instructor_flash']);

$queryOptions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
    ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
    : [];
$profileStmt = $pdo->prepare("
    SELECT id, first_name, middle_name, last_name, department,
           (SELECT id FROM academic_years WHERE status = 'ACTIVE' ORDER BY id DESC LIMIT 1) AS year_id,
           (SELECT id FROM semesters WHERE status = 'ACTIVE' ORDER BY id LIMIT 1) AS semester_id
    FROM instructors
    WHERE user_id = ? AND status = 'ACTIVE'
    LIMIT 1
", $queryOptions);
$profileStmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
$instructor = $profileStmt->fetch(PDO::FETCH_ASSOC);

if (!$instructor) {
    http_response_code(403);
    exit('Your instructor account is not linked to an active instructor profile. Contact the scheduling administrator.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));
        $roomInput = trim((string)($_POST['proposed_room_id'] ?? ''));
        $slotInput = trim((string)($_POST['proposed_time_slot_id'] ?? ''));
        if ($scheduleId <= 0 || strlen($reason) < 5) {
            throw new RuntimeException('Choose a class and explain the concern in at least five characters.');
        }

        $scheduleStmt = $pdo->prepare("
            SELECT s.id, s.status
            FROM schedules s
            WHERE s.id = ? AND s.instructor_id = ? AND s.status = 'PUBLISHED'
        ");
        $scheduleStmt->execute([$scheduleId, (int)$instructor['id']]);
        if (!$scheduleStmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('That published class is not assigned to your account.');
        }

        $roomId = $roomInput === '' ? null : (int)$roomInput;
        $slotId = $slotInput === '' ? null : (int)$slotInput;
        if ($roomId !== null) {
            $roomStmt = $pdo->prepare("SELECT id FROM rooms WHERE id = ? AND status = 'AVAILABLE'");
            $roomStmt->execute([$roomId]);
            if (!$roomStmt->fetchColumn()) {
                throw new RuntimeException('Choose an available room.');
            }
        }
        if ($slotId !== null) {
            $slotStmt = $pdo->prepare("SELECT id FROM time_slots WHERE id = ? AND status = 'AVAILABLE'");
            $slotStmt->execute([$slotId]);
            if (!$slotStmt->fetchColumn()) {
                throw new RuntimeException('Choose an available time slot.');
            }
        }

        $insert = $pdo->prepare("
            INSERT INTO schedule_change_requests
                (schedule_id, requested_by, reason, proposed_room_id, proposed_time_slot_id, status)
            VALUES (?, ?, ?, ?, ?, 'PENDING')
        ");
        $insert->execute([
            $scheduleId,
            (int)($_SESSION['user_id'] ?? 0),
            $reason,
            $roomId,
            $slotId
        ]);

        $notify = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type)
            SELECT id, 'Schedule change request',
                   ?, 'INFO'
            FROM users
            WHERE role = 'SCHEDULING_ADMIN' AND status = 'ACTIVE'
        ");
        $notify->execute([
            $instructor['first_name'] . ' ' . $instructor['last_name'] . ' submitted a schedule change request.'
        ]);

        $_SESSION['instructor_flash'] = ['type' => 'success', 'message' => 'Your request was sent to the scheduling administrator.'];
        header('Location: dashboard.php');
        exit;
    } catch (Throwable $error) {
        $_SESSION['instructor_flash'] = ['type' => 'error', 'message' => $error->getMessage()];
        header('Location: dashboard.php');
        exit;
    }
}

session_write_close();

$periodFilter = '';
$params = [(int)$instructor['id']];
if (!empty($instructor['year_id']) && !empty($instructor['semester_id'])) {
    $periodFilter = ' AND s.academic_year_id = ? AND s.semester_id = ?';
    $params[] = (int)$instructor['year_id'];
    $params[] = (int)$instructor['semester_id'];
}

$scheduleStmt = $pdo->prepare("
    SELECT s.id, s.academic_year_id, s.semester_id,
           ay.academic_year, sem.semester_name,
           sec.section_code, sub.subject_code, sub.subject_name,
           r.room_code, ts.day_of_week, ts.start_time, ts.end_time
    FROM schedules s
    INNER JOIN academic_years ay ON ay.id = s.academic_year_id
    INNER JOIN semesters sem ON sem.id = s.semester_id
    INNER JOIN sections sec ON sec.id = s.section_id
    INNER JOIN subjects sub ON sub.id = s.subject_id
    INNER JOIN rooms r ON r.id = s.room_id
    INNER JOIN time_slots ts ON ts.id = s.time_slot_id
    WHERE s.instructor_id = ? AND s.status = 'PUBLISHED' $periodFilter
    ORDER BY CASE UPPER(ts.day_of_week)
        WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
        WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 ELSE 7 END,
        ts.start_time, sec.section_code, sub.subject_code
", $queryOptions);
$scheduleStmt->execute($params);
$schedules = $scheduleStmt->fetchAll(PDO::FETCH_ASSOC);

$rooms = $slots = [];
if ($schedules) {
    $rooms = $pdo->query("SELECT id, room_code FROM rooms WHERE status = 'AVAILABLE' ORDER BY room_code")->fetchAll(PDO::FETCH_ASSOC);
    $slots = $pdo->query("
        SELECT id, day_of_week, start_time, end_time
        FROM time_slots WHERE status = 'AVAILABLE'
        ORDER BY CASE UPPER(day_of_week)
            WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
            WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 ELSE 7 END, start_time
    ")->fetchAll(PDO::FETCH_ASSOC);
}

$requestStmt = $pdo->prepare("
    SELECT cr.status, cr.reason, cr.review_remarks, cr.created_at, cr.reviewed_at,
           sub.subject_code, sec.section_code
    FROM schedule_change_requests cr
    INNER JOIN schedules s ON s.id = cr.schedule_id
    INNER JOIN subjects sub ON sub.id = s.subject_id
    INNER JOIN sections sec ON sec.id = s.section_id
    WHERE cr.requested_by = ?
    ORDER BY cr.created_at DESC
    LIMIT 10
", $queryOptions);
$requestStmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
$requests = $requestStmt->fetchAll(PDO::FETCH_ASSOC);

$fullName = trim($instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '') . ' ' . $instructor['last_name']);
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../config/speed-insights.php'; ?>
    <link rel="icon" href="/img/pita.ico">
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Instructor Schedule | PITA Smart Scheduler</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fc;color:#17243a;font:15px Inter,system-ui,-apple-system,"Segoe UI",sans-serif}header{background:#fff;border-bottom:1px solid #dce4f0;padding:16px clamp(16px,4vw,44px);display:flex;justify-content:space-between;gap:14px;align-items:center}.brand{font-weight:750}a{color:#153b9a;text-decoration:none}a:hover{text-decoration:underline}main{max-width:1100px;margin:28px auto;padding:0 18px 48px}h1{font-size:27px;margin:0 0 8px}h2{font-size:18px;margin:0 0 12px}.muted{color:#687991;line-height:1.5}.card{background:#fff;border:1px solid #e1e8f2;border-radius:14px;margin:18px 0;padding:20px;box-shadow:0 4px 18px #1831560a}.notice{padding:12px;border-radius:8px;margin:14px 0}.success{background:#e5f7ee;color:#135b39}.error{background:#fde9e8;color:#8a1c22}.table{width:100%;border-collapse:collapse;min-width:700px}.table th,.table td{text-align:left;border-bottom:1px solid #edf0f5;padding:10px;vertical-align:top}.table th{color:#52627a;background:#f8faff;font-size:13px}.overflow{overflow:auto}label{font-weight:650;font-size:13px;display:block;margin:7px 0 5px}select,textarea{font:inherit;padding:9px;border:1px solid #ccd6e3;border-radius:7px;width:100%;background:#fff;color:#17243a}textarea{min-height:62px}.btn{border:0;border-radius:7px;background:#102887;color:#fff;padding:9px 12px;font-weight:650;cursor:pointer}.request summary{cursor:pointer;color:#173b99;font-weight:650;margin:8px 0}.formgrid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.nav{display:flex;gap:16px;align-items:center}@media(max-width:700px){header{align-items:flex-start;flex-direction:column}.formgrid{grid-template-columns:1fr}.card{padding:15px}}
</style>
</head>
<body>
<header><div class="brand">PITA · Instructor portal</div><nav class="nav"><a href="dashboard.php">My schedule</a><a href="../portal/profile.php">Profile</a><a href="../logout.php">Log out</a></nav></header>
<main>
  <h1>Welcome, <?= e($fullName) ?></h1>
  <p class="muted"><?= e($instructor['department'] ?: 'Instructor') ?> · Published teaching schedule for the active academic period.</p>
  <?php if ($flash): ?><div class="notice <?= e(($flash['type'] ?? '') === 'error' ? 'error' : 'success') ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
  <section class="card"><h2>My published classes</h2>
    <?php if (!$schedules): ?><p class="muted">No published classes were found for your account and the active academic period.</p><?php else: ?>
      <div class="overflow"><table class="table"><thead><tr><th>Day and time</th><th>Subject</th><th>Section</th><th>Room</th><th>Period</th><th>Request a change</th></tr></thead><tbody>
      <?php foreach ($schedules as $schedule): ?>
        <tr>
          <td><?= e(ucfirst(strtolower($schedule['day_of_week']))) ?><br><?= e(substr((string)$schedule['start_time'], 0, 5)) ?>–<?= e(substr((string)$schedule['end_time'], 0, 5)) ?></td>
          <td><?= e($schedule['subject_code']) ?> · <?= e($schedule['subject_name']) ?></td>
          <td><?= e($schedule['section_code']) ?></td>
          <td><?= e($schedule['room_code']) ?></td>
          <td><?= e($schedule['academic_year']) ?><br><?= e($schedule['semester_name']) ?></td>
          <td><details class="request"><summary>Report a scheduling concern</summary>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
              <input type="hidden" name="schedule_id" value="<?= (int)$schedule['id'] ?>">
              <label for="reason-<?= (int)$schedule['id'] ?>">Reason</label>
              <textarea id="reason-<?= (int)$schedule['id'] ?>" name="reason" minlength="5" required placeholder="Explain the scheduling concern"></textarea>
              <div class="formgrid">
                <div><label for="room-<?= (int)$schedule['id'] ?>">Proposed room (optional)</label><select id="room-<?= (int)$schedule['id'] ?>" name="proposed_room_id"><option value="">No room change</option><?php foreach ($rooms as $room): ?><option value="<?= (int)$room['id'] ?>"><?= e($room['room_code']) ?></option><?php endforeach; ?></select></div>
                <div><label for="slot-<?= (int)$schedule['id'] ?>">Proposed time (optional)</label><select id="slot-<?= (int)$schedule['id'] ?>" name="proposed_time_slot_id"><option value="">No time change</option><?php foreach ($slots as $slot): ?><option value="<?= (int)$slot['id'] ?>"><?= e(ucfirst(strtolower($slot['day_of_week']))) ?> <?= e(substr((string)$slot['start_time'], 0, 5)) ?>–<?= e(substr((string)$slot['end_time'], 0, 5)) ?></option><?php endforeach; ?></select></div>
              </div>
              <button class="btn" type="submit">Send to administrator</button>
            </form>
          </details></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
  <section class="card"><h2>My change requests</h2>
    <?php if (!$requests): ?><p class="muted">You have not submitted any schedule change requests.</p><?php else: ?>
      <div class="overflow"><table class="table"><thead><tr><th>Subject</th><th>Section</th><th>Reason</th><th>Status</th><th>Administrator note</th></tr></thead><tbody>
      <?php foreach ($requests as $request): ?><tr><td><?= e($request['subject_code']) ?></td><td><?= e($request['section_code']) ?></td><td><?= e($request['reason']) ?></td><td><?= e(ucfirst(strtolower($request['status']))) ?></td><td><?= e($request['review_remarks'] ?: '—') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
</main>
<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=25">
</body>
</html>
