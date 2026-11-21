<?php
require_once __DIR__ . '/../config/session.php';
startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Manila');

$role = $_SESSION['role'] ?? '';
$allowedRoles = ['SUPER_ADMIN', 'SCHEDULING_ADMIN'];
$canManage = in_array($role, $allowedRoles, true);

$message = '';
$messageType = '';

// -----------------------------------------------------
// FLASH MESSAGES
// -----------------------------------------------------

if (isset($_SESSION['transfer_credit_flash'])) {
    $message = $_SESSION['transfer_credit_flash']['message'] ?? '';
    $messageType = $_SESSION['transfer_credit_flash']['type'] ?? 'success';
    unset($_SESSION['transfer_credit_flash']);
}

function transferFlash(string $message, string $type = 'success'): void
{
    $_SESSION['transfer_credit_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function h(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirectTransferCredits(): never
{
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// -----------------------------------------------------
// PROCESS REQUESTS
// -----------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$canManage) {
            throw new RuntimeException(
                'You are not authorized to manage transfer credits.'
            );
        }

        $action = $_POST['action'] ?? '';

        // =============================================
        // ADD TRANSFER CREDIT
        // =============================================

        if ($action === 'add') {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $institution = trim($_POST['previous_institution'] ?? '');
            $previousCode = trim($_POST['previous_subject_code'] ?? '');
            $previousName = trim($_POST['previous_subject_name'] ?? '');
            $previousUnits = $_POST['previous_units'] ?? '0';
            $previousGrade = trim($_POST['previous_grade'] ?? '');
            $equivalentSubjectId = (int) ($_POST['equivalent_subject_id'] ?? 0);

            if ($studentId <= 0) {
                throw new RuntimeException('Please select a student.');
            }

            if ($institution === '' || $previousName === '') {
                throw new RuntimeException(
                    'Previous institution and previous subject name are required.'
                );
            }

            if (!is_numeric($previousUnits) || (float) $previousUnits < 0) {
                throw new RuntimeException('Please enter valid subject units.');
            }

            if ((float) $previousUnits > 99.99) {
                throw new RuntimeException('Subject units cannot exceed 99.99.');
            }

            $stmt = $pdo->prepare(
                "SELECT id
                 FROM students
                 WHERE id = ?
                   AND status = 'ACTIVE'
                 LIMIT 1"
            );
            $stmt->execute([$studentId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    'The selected student does not exist or is inactive.'
                );
            }

            if ($equivalentSubjectId > 0) {
                $stmt = $pdo->prepare(
                    "SELECT id
                     FROM subjects
                     WHERE id = ?
                       AND status = 'ACTIVE'
                     LIMIT 1"
                );
                $stmt->execute([$equivalentSubjectId]);

                if (!$stmt->fetch()) {
                    throw new RuntimeException(
                        'The selected equivalent subject is invalid or inactive.'
                    );
                }
            } else {
                $equivalentSubjectId = null;
            }

            $stmt = $pdo->prepare(
                "INSERT INTO student_transfer_credits (
                    student_id,
                    previous_institution,
                    previous_subject_code,
                    previous_subject_name,
                    previous_units,
                    previous_grade,
                    equivalent_subject_id,
                    evaluation_status
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, 'PENDING')"
            );

            $stmt->execute([
                $studentId,
                $institution,
                $previousCode !== '' ? $previousCode : null,
                $previousName,
                number_format((float) $previousUnits, 2, '.', ''),
                $previousGrade !== '' ? $previousGrade : null,
                $equivalentSubjectId
            ]);

            transferFlash(
                'Transfer-credit record added and submitted for evaluation.',
                'success'
            );
        }

        // =============================================
        // REVIEW TRANSFER CREDIT
        // =============================================

        elseif ($action === 'review') {
            $creditId = (int) ($_POST['credit_id'] ?? 0);
            $decision = strtoupper(trim($_POST['decision'] ?? ''));
            $notes = trim($_POST['evaluation_notes'] ?? '');

            if ($creditId <= 0) {
                throw new RuntimeException('Invalid transfer-credit record.');
            }

            if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
                throw new RuntimeException('Choose APPROVED or REJECTED.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id, evaluation_status
                 FROM student_transfer_credits
                 WHERE id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$creditId]);
            $credit = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$credit) {
                throw new RuntimeException('Transfer-credit record not found.');
            }

            if ($credit['evaluation_status'] !== 'PENDING') {
                throw new RuntimeException(
                    'Only pending transfer-credit records can be reviewed.'
                );
            }

            $stmt = $pdo->prepare(
                "UPDATE student_transfer_credits
                 SET evaluation_status = ?,
                     evaluation_notes = ?,
                     reviewed_by = ?,
                     reviewed_at = NOW()
                 WHERE id = ?"
            );

            $stmt->execute([
                $decision,
                $notes !== '' ? $notes : null,
                (int) $_SESSION['user_id'],
                $creditId
            ]);

            $pdo->commit();

            transferFlash(
                'Transfer credit ' . strtolower($decision) . ' successfully.',
                'success'
            );
        }

        // =============================================
        // UPDATE PENDING CREDIT DETAILS
        // =============================================

        elseif ($action === 'edit') {
            $creditId = (int) ($_POST['credit_id'] ?? 0);
            $institution = trim($_POST['previous_institution'] ?? '');
            $previousCode = trim($_POST['previous_subject_code'] ?? '');
            $previousName = trim($_POST['previous_subject_name'] ?? '');
            $previousUnits = $_POST['previous_units'] ?? '0';
            $previousGrade = trim($_POST['previous_grade'] ?? '');
            $equivalentSubjectId = (int) ($_POST['equivalent_subject_id'] ?? 0);

            if ($creditId <= 0 || $institution === '' || $previousName === '') {
                throw new RuntimeException(
                    'Please provide valid transfer-credit details.'
                );
            }

            if (!is_numeric($previousUnits) ||
                (float) $previousUnits < 0 ||
                (float) $previousUnits > 99.99) {
                throw new RuntimeException('Please enter valid subject units.');
            }

            if ($equivalentSubjectId > 0) {
                $stmt = $pdo->prepare(
                    "SELECT id FROM subjects
                     WHERE id = ? AND status = 'ACTIVE'
                     LIMIT 1"
                );
                $stmt->execute([$equivalentSubjectId]);

                if (!$stmt->fetch()) {
                    throw new RuntimeException(
                        'The equivalent subject is invalid or inactive.'
                    );
                }
            } else {
                $equivalentSubjectId = null;
            }

            $stmt = $pdo->prepare(
                "UPDATE student_transfer_credits
                 SET previous_institution = ?,
                     previous_subject_code = ?,
                     previous_subject_name = ?,
                     previous_units = ?,
                     previous_grade = ?,
                     equivalent_subject_id = ?
                 WHERE id = ?
                   AND evaluation_status = 'PENDING'"
            );

            $stmt->execute([
                $institution,
                $previousCode !== '' ? $previousCode : null,
                $previousName,
                number_format((float) $previousUnits, 2, '.', ''),
                $previousGrade !== '' ? $previousGrade : null,
                $equivalentSubjectId,
                $creditId
            ]);

            if ($stmt->rowCount() === 0) {
                throw new RuntimeException(
                    'No pending record was updated. It may already have been reviewed.'
                );
            }

            transferFlash('Pending transfer-credit details updated.', 'success');
        } else {
            throw new RuntimeException('Invalid action.');
        }

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        transferFlash(
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to process the transfer-credit request. Please verify your database configuration.',
            'danger'
        );
    }

    redirectTransferCredits();
}

// -----------------------------------------------------
// LOAD DATA
// -----------------------------------------------------

$students = [];
$subjects = [];
$credits = [];

try {
    $students = adminPreparedQuery($pdo,
        "SELECT id, student_number, first_name, middle_name, last_name
         FROM students
         WHERE status = 'ACTIVE'
         ORDER BY last_name, first_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $subjects = adminPreparedQuery($pdo,
        "SELECT id, subject_code, subject_name, units
         FROM subjects
         WHERE status = 'ACTIVE'
         ORDER BY subject_code"
    )->fetchAll(PDO::FETCH_ASSOC);

    $credits = adminPreparedQuery($pdo,
        "SELECT
            tc.*,
            s.student_number,
            s.first_name,
            s.middle_name,
            s.last_name,
            sub.subject_code AS equivalent_code,
            sub.subject_name AS equivalent_name,
            reviewer.username AS reviewer_username
         FROM student_transfer_credits tc
         INNER JOIN students s ON s.id = tc.student_id
         LEFT JOIN subjects sub
            ON sub.id = tc.equivalent_subject_id
         LEFT JOIN users reviewer
            ON reviewer.id = tc.reviewed_by
         ORDER BY
            CASE tc.evaluation_status
                WHEN 'PENDING' THEN 1
                WHEN 'APPROVED' THEN 2
                ELSE 3
            END,
            tc.created_at DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = 'Unable to load transfer-credit records. Verify that the required tables and columns exist.';
    $messageType = 'danger';
}

$totalCredits = count($credits);
$pendingCredits = 0;
$approvedCredits = 0;
$rejectedCredits = 0;

foreach ($credits as $credit) {
    if ($credit['evaluation_status'] === 'PENDING') {
        $pendingCredits++;
    } elseif ($credit['evaluation_status'] === 'APPROVED') {
        $approvedCredits++;
    } elseif ($credit['evaluation_status'] === 'REJECTED') {
        $rejectedCredits++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Transfer Credits | PITA Smart Scheduling</title>

    <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../bootstrap-icons/bootstrap-icons.css">

    <style>
        body {
            background: #f6f9ff;
            color: #012970;
            font-family: Arial, sans-serif;
        }

        .main {
            padding: 30px;
        }

        .pagetitle h1 {
            font-size: 26px;
            font-weight: 600;
            color: #012970;
        }

        .card {
            border: 0;
            border-radius: 8px;
            box-shadow: 0 0 25px rgba(1, 41, 112, .08);
            margin-bottom: 24px;
        }

        .card-title {
            color: #012970;
            font-weight: 600;
        }

        .form-label {
            font-weight: 600;
        }

        .form-control,
        .form-select {
            min-height: 42px;
            border-color: #ced4da;
        }

        .btn-primary {
            background: #004eb1;
            border-color: #004eb1;
        }

        .btn-primary:hover {
            background: #003b89;
            border-color: #003b89;
        }

        .stat-card {
            border-left: 4px solid #004eb1;
        }

        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #012970;
        }

        .table thead th {
            background: #f6f9ff;
            color: #012970;
            white-space: nowrap;
        }

        .table-responsive {
            overflow-x: auto;
        }

        @media (max-width: 768px) {
            .main {
                padding: 16px;
            }
        }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>
<body>

<?php include __DIR__ . '/includes/admin-header.php'; ?>

<main id="main" class="main">

    <div class="pagetitle mb-4">
        <h1><i class="bi bi-journal-check me-2"></i>Transfer Credits</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="students.php">Students</a></li>
                <li class="breadcrumb-item"><a href="subject-enrollment.php">Subject Enrollment</a></li>
                <li class="breadcrumb-item active">Transfer Credits</li>
            </ol>
        </nav>
        <p class="text-muted">
            Record previous subjects and evaluate their equivalency to PITA curriculum subjects.
        </p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= h($messageType) ?> alert-dismissible fade show">
            <?= h($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!$canManage): ?>
        <div class="alert alert-warning">
            You do not have permission to manage transfer credits.
        </div>
    <?php else: ?>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body">
                    <div class="text-muted">Total Records</div>
                    <div class="stat-number"><?= $totalCredits ?></div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body">
                    <div class="text-muted">Pending</div>
                    <div class="stat-number"><?= $pendingCredits ?></div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body">
                    <div class="text-muted">Approved</div>
                    <div class="stat-number"><?= $approvedCredits ?></div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body">
                    <div class="text-muted">Rejected</div>
                    <div class="stat-number"><?= $rejectedCredits ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <h5 class="card-title">
                <i class="bi bi-plus-circle me-2"></i>
                Add Previous Subject
            </h5>

            <form method="POST">
                <input type="hidden" name="action" value="add">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="student_id">Student</label>
                        <select class="form-select" name="student_id" id="student_id" required>
                            <option value="">Select student</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int) $student['id'] ?>">
                                    <?= h(
                                        $student['student_number'] . ' - ' .
                                        $student['last_name'] . ', ' .
                                        $student['first_name'] . ' ' .
                                        ($student['middle_name'] ?? '')
                                    ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="previous_institution">
                            Previous Institution
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="previous_institution"
                            name="previous_institution"
                            maxlength="200"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="previous_subject_code">
                            Previous Subject Code
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="previous_subject_code"
                            name="previous_subject_code"
                            maxlength="50"
                        >
                    </div>

                    <div class="col-md-8">
                        <label class="form-label" for="previous_subject_name">
                            Previous Subject Name
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="previous_subject_name"
                            name="previous_subject_name"
                            maxlength="200"
                            required
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="previous_units">Units</label>
                        <input
                            type="number"
                            class="form-control"
                            id="previous_units"
                            name="previous_units"
                            min="0"
                            max="99.99"
                            step="0.01"
                            value="0"
                            required
                        >
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="previous_grade">
                            Previous Grade
                        </label>
                        <input
                            type="text"
                            class="form-control"
                            id="previous_grade"
                            name="previous_grade"
                            maxlength="30"
                        >
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="equivalent_subject_id">
                            Equivalent PITA Subject
                        </label>
                        <select
                            class="form-select"
                            name="equivalent_subject_id"
                            id="equivalent_subject_id"
                        >
                            <option value="0">Not assigned yet</option>
                            <?php foreach ($subjects as $subject): ?>
                                <option value="<?= (int) $subject['id'] ?>">
                                    <?= h(
                                        $subject['subject_code'] . ' - ' .
                                        $subject['subject_name'] . ' (' .
                                        $subject['units'] . ' units)'
                                    ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i>
                            Save for Evaluation
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <h5 class="card-title">Transfer-Credit Records</h5>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Previous Institution</th>
                            <th>Previous Subject</th>
                            <th>Units</th>
                            <th>Equivalent PITA Subject</th>
                            <th>Status</th>
                            <th>Evaluation Notes</th>
                            <th style="min-width: 250px;">Review</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$credits): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                No transfer-credit records found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($credits as $credit): ?>
                            <tr>
                                <td>
                                    <strong><?= h($credit['student_number']) ?></strong><br>
                                    <?= h(
                                        $credit['last_name'] . ', ' .
                                        $credit['first_name']
                                    ) ?>
                                </td>

                                <td><?= h($credit['previous_institution']) ?></td>

                                <td>
                                    <strong><?= h($credit['previous_subject_code'] ?: '—') ?></strong><br>
                                    <?= h($credit['previous_subject_name']) ?>
                                    <?php if ($credit['previous_grade'] !== null && $credit['previous_grade'] !== ''): ?>
                                        <br><small class="text-muted">Grade: <?= h($credit['previous_grade']) ?></small>
                                    <?php endif; ?>
                                </td>

                                <td><?= h($credit['previous_units']) ?></td>

                                <td>
                                    <?php if ($credit['equivalent_code']): ?>
                                        <strong><?= h($credit['equivalent_code']) ?></strong><br>
                                        <?= h($credit['equivalent_name']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">Not assigned</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php
                                    $badgeClass = match ($credit['evaluation_status']) {
                                        'APPROVED' => 'success',
                                        'REJECTED' => 'danger',
                                        default => 'warning text-dark'
                                    };
                                    ?>
                                    <span class="badge bg-<?= h($badgeClass) ?>">
                                        <?= h($credit['evaluation_status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= h($credit['evaluation_notes'] ?: '—') ?>
                                    <?php if ($credit['reviewer_username']): ?>
                                        <br>
                                        <small class="text-muted">
                                            Reviewed by <?= h($credit['reviewer_username']) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if ($credit['evaluation_status'] === 'PENDING'): ?>
                                        <form method="POST" class="mb-2">
                                            <input type="hidden" name="action" value="review">
                                            <input type="hidden" name="credit_id" value="<?= (int) $credit['id'] ?>">

                                            <textarea
                                                name="evaluation_notes"
                                                class="form-control form-control-sm mb-2"
                                                rows="2"
                                                placeholder="Evaluation notes"
                                            ></textarea>

                                            <div class="d-flex gap-2">
                                                <button
                                                    type="submit"
                                                    name="decision"
                                                    value="APPROVED"
                                                    class="btn btn-success btn-sm"
                                                    onclick="return confirm('Approve this transfer credit?')"
                                                >
                                                    <i class="bi bi-check-circle me-1"></i>
                                                    Approve
                                                </button>

                                                <button
                                                    type="submit"
                                                    name="decision"
                                                    value="REJECTED"
                                                    class="btn btn-danger btn-sm"
                                                    onclick="return confirm('Reject this transfer credit?')"
                                                >
                                                    <i class="bi bi-x-circle me-1"></i>
                                                    Reject
                                                </button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">
                                            Evaluation completed
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php endif; ?>

</main>

<footer id="footer" class="footer">
    <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>

<script src="../js/main.min.js?v=2"></script>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
