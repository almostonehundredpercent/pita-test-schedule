<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Manila');

function semesterEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$messageType = 'success';
if (empty($_SESSION['semester_admin_csrf'])) {
    $_SESSION['semester_admin_csrf'] = bin2hex(random_bytes(32));
}

function semesterRedirect(): never
{
    header('Location: semesters.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['semester_admin_csrf'], $token)) {
            throw new RuntimeException('Your session expired. Refresh the page and try again.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['semester_name'] ?? ''));
            $status = strtoupper(trim((string)($_POST['status'] ?? 'INACTIVE')));
            if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 100) {
                throw new RuntimeException('Enter a semester name up to 100 characters.');
            }
            if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
                throw new RuntimeException('Choose a valid semester status.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM semesters WHERE LOWER(semester_name) = LOWER(?) AND id <> ?');
            $duplicate->execute([$name, (int)($id ?: 0)]);
            if ($duplicate->fetchColumn()) {
                throw new RuntimeException('A semester with that name already exists.');
            }

            $pdo->beginTransaction();
            if ($status === 'ACTIVE') {
                $pdo->exec("UPDATE semesters SET status = 'INACTIVE'");
            }
            if ($id && $id > 0) {
                $exists = $pdo->prepare('SELECT id FROM semesters WHERE id = ?');
                $exists->execute([(int)$id]);
                if (!$exists->fetchColumn()) {
                    throw new RuntimeException('The semester record no longer exists.');
                }
                $save = $pdo->prepare('UPDATE semesters SET semester_name = ?, status = ? WHERE id = ?');
                $save->execute([$name, $status, (int)$id]);
                $messageText = 'Semester updated.';
            } else {
                $save = $pdo->prepare('INSERT INTO semesters (semester_name, status) VALUES (?, ?)');
                $save->execute([$name, $status]);
                $messageText = 'Semester added.';
            }
            $pdo->commit();
            $_SESSION['semester_admin_flash'] = ['message' => $messageText, 'type' => 'success'];
            semesterRedirect();
        }

        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new RuntimeException('Choose a valid semester to remove.');
            }
            $useCount = $pdo->prepare('SELECT (SELECT COUNT(*) FROM schedules WHERE semester_id = ?) + (SELECT COUNT(*) FROM student_registrations WHERE semester_id = ?) AS total');
            $useCount->execute([(int)$id, (int)$id]);
            if ((int)$useCount->fetchColumn() > 0) {
                throw new RuntimeException('This semester is linked to schedules or student registrations and cannot be deleted.');
            }
            $delete = $pdo->prepare('DELETE FROM semesters WHERE id = ?');
            $delete->execute([(int)$id]);
            $_SESSION['semester_admin_flash'] = ['message' => 'Semester removed.', 'type' => 'success'];
            semesterRedirect();
        }

        throw new RuntimeException('Choose a valid action.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $exception->getMessage();
        $messageType = 'danger';
    }
}

if (isset($_SESSION['semester_admin_flash'])) {
    $message = (string)($_SESSION['semester_admin_flash']['message'] ?? '');
    $messageType = (string)($_SESSION['semester_admin_flash']['type'] ?? 'success');
    unset($_SESSION['semester_admin_flash']);
}

$semesters = adminPreparedQuery($pdo, 'SELECT id, semester_name, status FROM semesters ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$editingSemester = null;
foreach ($semesters as $semester) {
    if ((int)$semester['id'] === $editId) {
        $editingSemester = $semester;
        break;
    }
}
$currentPage = basename($_SERVER['PHP_SELF']);
$fullname = (string)($_SESSION['fullname'] ?? $_SESSION['username'] ?? 'Administrator');
$firstName = preg_split('/\s+/', trim($fullname))[0] ?? $fullname;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Semesters | PITA Smart Scheduler</title>
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.min.css" rel="stylesheet">
    <style>
        .semester-card { border:1px solid #e5eaf2; border-radius:14px; box-shadow:0 8px 24px rgba(1,41,112,.05); }
        .semester-card .card-body { padding:22px; }
        .semester-intro { color:#5b6b82; margin-bottom:20px; }
        .semester-status { display:inline-flex; border-radius:999px; padding:5px 10px; font-size:12px; font-weight:700; }
        .semester-status.active { background:#e8f7ef; color:#167244; }
        .semester-status.inactive { background:#eef2f8; color:#58677e; }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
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
    <nav class="header-nav ms-auto pe-3"><span class="fw-semibold text-primary"><?= semesterEscape($firstName) ?></span></nav>
</header>
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<main id="main" class="main">
    <div class="pagetitle">
        <h1>Semester Management</h1>
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="dashboard.php">Home</a></li><li class="breadcrumb-item active">Semesters</li></ol></nav>
    </div>
    <section class="section">
        <p class="semester-intro">Manage semester records used with academic years in the schedule workflow. The active semester is used as the current period for instructor and student schedule views.</p>
        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= semesterEscape($messageType) ?> alert-dismissible fade show" role="alert">
                <?= semesterEscape($message) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card semester-card"><div class="card-body">
                    <h2 class="h5 mb-3"><?= $editingSemester ? 'Edit semester' : 'Add semester' ?></h2>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= (int)($editingSemester['id'] ?? 0) ?>">
                        <div class="mb-3"><label class="form-label" for="semester_name">Semester name</label><input class="form-control" id="semester_name" name="semester_name" maxlength="100" required value="<?= semesterEscape($editingSemester['semester_name'] ?? '') ?>" placeholder="e.g. 1st Semester"></div>
                        <div class="mb-4"><label class="form-label" for="status">Status</label><select class="form-select" name="status" id="status"><option value="ACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? '')) === 'ACTIVE' ? 'selected' : '' ?>>Active</option><option value="INACTIVE" <?= strtoupper((string)($editingSemester['status'] ?? 'INACTIVE')) === 'INACTIVE' ? 'selected' : '' ?>>Inactive</option></select><div class="form-text">Only one semester can be active at a time.</div></div>
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i><?= $editingSemester ? 'Save changes' : 'Add semester' ?></button>
                        <?php if ($editingSemester): ?><a class="btn btn-link w-100 mt-2" href="semesters.php">Cancel edit</a><?php endif; ?>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="card semester-card"><div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">Semester records</h2><span class="text-muted small"><?= count($semesters) ?> total</span></div>
                    <?php if (!$semesters): ?><div class="alert alert-info mb-0">No semester records yet. Add a semester to start scheduling.</div>
                    <?php else: ?><div class="table-responsive"><table class="table align-middle">
                        <thead><tr><th>Semester</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                        <tbody><?php foreach ($semesters as $semester): $active = strtoupper((string)$semester['status']) === 'ACTIVE'; ?>
                            <tr><td class="fw-semibold"><?= semesterEscape($semester['semester_name']) ?></td><td><span class="semester-status <?= $active ? 'active' : 'inactive' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></td>
                            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="semesters.php?edit=<?= (int)$semester['id'] ?>">Edit</a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this semester record?');">
                                    <input type="hidden" name="csrf_token" value="<?= semesterEscape($_SESSION['semester_admin_csrf']) ?>">
                                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$semester['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                </form>
                            </td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div><?php endif; ?>
                </div></div>
            </div>
        </div>
    </section>
</main>
<footer id="footer" class="footer"><div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div><div class="credits">Polytechnic Institute of Tabaco</div></footer>
<a href="#" class="back-to-top d-flex align-items-center justify-content-center" aria-label="Back to top"><i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
</body>
</html>
