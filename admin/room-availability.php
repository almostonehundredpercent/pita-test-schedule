<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_availability_helper.php';

function roomAvailabilityEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
if (empty($_SESSION['room_availability_csrf'])) {
    $_SESSION['room_availability_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $roomId = filter_var($_POST['room_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['room_availability_csrf'], $token)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'add') {
            $day = strtoupper(trim((string)($_POST['day_of_week'] ?? '')));
            $start = trim((string)($_POST['start_time'] ?? ''));
            $end = trim((string)($_POST['end_time'] ?? ''));
            $type = strtoupper(trim((string)($_POST['availability'] ?? '')));
            if ($roomId < 1) {
                throw new RuntimeException('Choose a room.');
            }
            $validationError = validateScheduleAvailabilityPeriod($day, $start, $end, $type);
            if ($validationError !== null) {
                throw new RuntimeException($validationError);
            }
            $roomCheck = $pdo->prepare('SELECT id FROM rooms WHERE id = ?');
            $roomCheck->execute([$roomId]);
            if (!$roomCheck->fetchColumn()) {
                throw new RuntimeException('Choose a valid room.');
            }
            $existing = $pdo->prepare('SELECT start_time, end_time FROM room_availability WHERE room_id = ? AND UPPER(day_of_week) = ?');
            $existing->execute([$roomId, $day]);
            foreach ($existing->fetchAll(PDO::FETCH_ASSOC) as $period) {
                if (scheduleAvailabilityWindowsOverlap($start, $end, substr((string)$period['start_time'], 0, 5), substr((string)$period['end_time'], 0, 5))) {
                    throw new RuntimeException('This time range overlaps another availability record for that room and day.');
                }
            }
            $insert = $pdo->prepare('INSERT INTO room_availability (room_id, day_of_week, start_time, end_time, availability) VALUES (?, ?, ?, ?, ?)');
            $insert->execute([$roomId, $day, $start, $end, $type]);
            $_SESSION['room_availability_flash'] = ['type' => 'success', 'message' => $type === 'AVAILABLE' ? 'Available room time added.' : 'Unavailable room time added.'];
        } elseif ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            if ($roomId < 1 || $id < 1) {
                throw new RuntimeException('Choose a valid availability record.');
            }
            $delete = $pdo->prepare('DELETE FROM room_availability WHERE id = ? AND room_id = ?');
            $delete->execute([$id, $roomId]);
            $_SESSION['room_availability_flash'] = ['type' => 'success', 'message' => 'Room availability record removed.'];
        } else {
            throw new RuntimeException('Choose a valid action.');
        }
    } catch (Throwable $error) {
        $_SESSION['room_availability_flash'] = ['type' => 'danger', 'message' => $error->getMessage()];
    }
    header('Location: room-availability.php' . ($roomId > 0 ? '?room_id=' . $roomId : ''));
    exit;
}

$flash = $_SESSION['room_availability_flash'] ?? null;
unset($_SESSION['room_availability_flash']);
$rooms = adminPreparedQuery($pdo, 'SELECT id, room_code, room_name, room_type, capacity, status FROM rooms ORDER BY room_code')->fetchAll(PDO::FETCH_ASSOC);
$selectedRoomId = (int)($_GET['room_id'] ?? ($rooms[0]['id'] ?? 0));
$periods = [];
if ($selectedRoomId > 0) {
    $stmt = $pdo->prepare('SELECT id, day_of_week, start_time, end_time, availability FROM room_availability WHERE room_id = ? ORDER BY CASE UPPER(day_of_week) WHEN \'MONDAY\' THEN 1 WHEN \'TUESDAY\' THEN 2 WHEN \'WEDNESDAY\' THEN 3 WHEN \'THURSDAY\' THEN 4 WHEN \'FRIDAY\' THEN 5 WHEN \'SATURDAY\' THEN 6 ELSE 7 END, start_time');
    $stmt->execute([$selectedRoomId]);
    $periods = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$selectedRoom = null;
foreach ($rooms as $room) {
    if ((int)$room['id'] === $selectedRoomId) {
        $selectedRoom = $room;
        break;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../config/speed-insights.php'; ?>
    <link rel="icon" href="/img/pita.ico">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Room availability | PITA Smart Scheduler</title>
<link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
<link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
<link href="../css/style.min.css" rel="stylesheet">
<link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
<style>
.availability-layout{display:grid;grid-template-columns:minmax(280px,360px) minmax(0,1fr);gap:20px}.availability-card{background:#fff;border:1px solid #dce5f2;border-radius:16px;box-shadow:0 8px 24px rgba(1,41,112,.05)}.availability-card .card-body{padding:22px}.availability-note{color:#62718a;font-size:.9rem}.availability-chip{display:inline-flex;padding:5px 10px;border-radius:999px;font-size:.78rem;font-weight:700}.availability-chip.available{background:#e8f7ef;color:#167244}.availability-chip.unavailable{background:#fff0ee;color:#b42318}@media(max-width:850px){.availability-layout{grid-template-columns:1fr}}
</style>
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main">
  <div class="pagetitle"><h1>Room availability</h1><nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="dashboard.php">Home</a></li><li class="breadcrumb-item"><a href="rooms.php">Facilities</a></li><li class="breadcrumb-item active">Room availability</li></ol></nav></div>
  <?php if ($flash): ?><div class="alert alert-<?= roomAvailabilityEscape($flash['type']) ?>" role="status"><?= roomAvailabilityEscape($flash['message']) ?></div><?php endif; ?>
  <p class="availability-note">Set weekly room windows. Unavailable periods block scheduling. Available windows restrict a room to the listed times for that day. If a room has no availability entries, it is treated as open whenever the institution time slot and room status allow it.</p>
  <div class="availability-layout">
    <section class="availability-card"><div class="card-body">
      <h2 class="h5 mb-3">Add a time window</h2>
      <form method="get" class="mb-4"><label class="form-label" for="room_id">Room</label><select class="form-select" id="room_id" name="room_id" onchange="this.form.submit()">
        <?php foreach ($rooms as $room): ?><option value="<?= (int)$room['id'] ?>" <?= (int)$room['id'] === $selectedRoomId ? 'selected' : '' ?>><?= roomAvailabilityEscape($room['room_code'] . ' · ' . $room['room_name']) ?></option><?php endforeach; ?>
      </select></form>
      <?php if ($selectedRoom): ?><div class="small text-muted mb-3"><?= roomAvailabilityEscape($selectedRoom['room_type']) ?> · capacity <?= (int)$selectedRoom['capacity'] ?> · <?= roomAvailabilityEscape($selectedRoom['status']) ?></div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= roomAvailabilityEscape($_SESSION['room_availability_csrf']) ?>"><input type="hidden" name="action" value="add"><input type="hidden" name="room_id" value="<?= $selectedRoomId ?>">
        <div class="mb-3"><label class="form-label" for="day_of_week">Day</label><select class="form-select" id="day_of_week" name="day_of_week" required><?php foreach ($days as $day): ?><option value="<?= $day ?>"><?= ucfirst(strtolower($day)) ?></option><?php endforeach; ?></select></div>
        <div class="row g-3 mb-3"><div class="col-6"><label class="form-label" for="start_time">From</label><input class="form-control" type="time" id="start_time" name="start_time" required></div><div class="col-6"><label class="form-label" for="end_time">To</label><input class="form-control" type="time" id="end_time" name="end_time" required></div></div>
        <div class="mb-4"><label class="form-label" for="availability">Time status</label><select class="form-select" id="availability" name="availability" required><option value="AVAILABLE">Available</option><option value="UNAVAILABLE">Unavailable</option></select></div>
        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Add time window</button>
      </form><?php else: ?><div class="alert alert-info mb-0">Add a room before recording availability.</div><?php endif; ?>
    </div></section>
    <section class="availability-card"><div class="card-body">
      <div class="d-flex justify-content-between align-items-center gap-3 mb-3"><div><h2 class="h5 mb-1">Recorded availability</h2><p class="availability-note mb-0"><?= count($periods) ?> time window(s)<?= $selectedRoom ? ' for ' . roomAvailabilityEscape($selectedRoom['room_code']) : '' ?></p></div><a class="btn btn-outline-primary" href="rooms.php">Manage rooms</a></div>
      <?php if (!$periods): ?><div class="alert alert-info mb-0">No availability periods are recorded. The room is unrestricted by room-specific windows.</div><?php else: ?><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Day</th><th>Time</th><th>Status</th><th class="text-end">Action</th></tr></thead><tbody>
      <?php foreach ($periods as $period): $available = strtoupper((string)$period['availability']) === 'AVAILABLE'; ?><tr><td><?= roomAvailabilityEscape(ucfirst(strtolower((string)$period['day_of_week']))) ?></td><td><?= roomAvailabilityEscape(substr((string)$period['start_time'], 0, 5)) ?>–<?= roomAvailabilityEscape(substr((string)$period['end_time'], 0, 5)) ?></td><td><span class="availability-chip <?= $available ? 'available' : 'unavailable' ?>"><?= $available ? 'Available' : 'Unavailable' ?></span></td><td class="text-end"><form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= roomAvailabilityEscape($_SESSION['room_availability_csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="room_id" value="<?= $selectedRoomId ?>"><input type="hidden" name="id" value="<?= (int)$period['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove availability window"><i class="bi bi-trash" aria-hidden="true"></i></button></form></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </div></section>
  </div>
</main>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script><script src="../js/main.min.js?v=2"></script>
</body>
</html>
