
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Manila');

$fullname = $_SESSION['fullname']
    ?? $_SESSION['username']
    ?? 'User';

$role = $_SESSION['role'] ?? '';

$roleDisplay = match ($role) {
    'SUPER_ADMIN' => 'Super Administrator',
    'SCHEDULING_ADMIN' => 'Scheduling Administrator',
    'INSTRUCTOR' => 'Instructor',
    'STUDENT' => 'Student',
    default => $role
};

$message = '';
$messageType = '';

// Flash messages
if (isset($_SESSION['registration_flash'])) {
    $message = $_SESSION['registration_flash']['message'] ?? '';
    $messageType = $_SESSION['registration_flash']['type'] ?? 'success';
    unset($_SESSION['registration_flash']);
}

function registrationFlash(string $message, string $type = 'success'): void
{
    $_SESSION['registration_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function redirectRegistration(): never
{
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!in_array($role, ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true)) {
            throw new RuntimeException(
                'You are not authorized to register students.'
            );
        }

        if (($_POST['registration_action'] ?? '') === 'update_student_type') {
            $registrationIdToUpdate = filter_input(
                INPUT_POST,
                'registration_id',
                FILTER_VALIDATE_INT
            ) ?: 0;
            $studentTypeToUpdate = strtoupper(trim((string)($_POST['student_type'] ?? '')));

            if (
                $registrationIdToUpdate <= 0 ||
                !in_array(
                    $studentTypeToUpdate,
                    ['REGULAR', 'IRREGULAR', 'TRANSFEREE', 'RETURNEE'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Choose a valid student type for this registration.'
                );
            }

            $stmt = $pdo->prepare(
                'SELECT id FROM student_registrations WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$registrationIdToUpdate]);

            if (!$stmt->fetchColumn()) {
                throw new RuntimeException(
                    'The selected registration could not be found.'
                );
            }

            $stmt = $pdo->prepare(
                'UPDATE student_registrations SET student_type = ? WHERE id = ?'
            );
            $stmt->execute([
                $studentTypeToUpdate,
                $registrationIdToUpdate
            ]);

            registrationFlash(
                'Student type updated successfully.',
                'success'
            );
            redirectRegistration();
        }

        $studentId = filter_input(
            INPUT_POST,
            'student_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $academicYearId = filter_input(
            INPUT_POST,
            'academic_year_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $semesterId = filter_input(
            INPUT_POST,
            'semester_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $programId = filter_input(
            INPUT_POST,
            'program_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $yearLevelId = filter_input(
            INPUT_POST,
            'year_level_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $sectionId = filter_input(
            INPUT_POST,
            'section_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $studentType = strtoupper(trim((string)($_POST['student_type'] ?? '')));
        $allowedStudentTypes = [
            'REGULAR',
            'IRREGULAR',
            'TRANSFEREE',
            'RETURNEE'
        ];

        if (
            !$studentId ||
            !$academicYearId ||
            !$semesterId ||
            !$programId ||
            !$yearLevelId
        ) {
            throw new RuntimeException(
                'Please complete all required registration fields.'
            );
        }

        if (!in_array($studentType, $allowedStudentTypes, true)) {
            throw new RuntimeException(
                'Please select the student classification for this term.'
            );
        }

        $pdo->beginTransaction();

        // Validate student
        $stmt = $pdo->prepare(
            "SELECT id, status
             FROM students
             WHERE id = ?
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([$studentId]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student || $student['status'] !== 'ACTIVE') {
            throw new RuntimeException(
                'The selected student does not exist or is not active.'
            );
        }

        // Validate academic year
        $stmt = $pdo->prepare(
            "SELECT id
             FROM academic_years
             WHERE id = ?
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        $stmt->execute([$academicYearId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'Please select an active academic year.'
            );
        }

        // Validate semester
        $stmt = $pdo->prepare(
            "SELECT id
             FROM semesters
             WHERE id = ?
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        $stmt->execute([$semesterId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'Please select an active semester.'
            );
        }

        // Validate program
        $stmt = $pdo->prepare(
            "SELECT id
             FROM programs
             WHERE id = ?
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        $stmt->execute([$programId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'The selected program is invalid or inactive.'
            );
        }

        // Validate year level
        $stmt = $pdo->prepare(
            "SELECT id
             FROM year_levels
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->execute([$yearLevelId]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'The selected year level is invalid.'
            );
        }

        // Validate section, if selected
        if ($sectionId > 0) {
            $stmt = $pdo->prepare(
                "SELECT id
                 FROM sections
                 WHERE id = ?
                   AND program_id = ?
                   AND year_level_id = ?
                   AND status = 'ACTIVE'
                 LIMIT 1"
            );
            $stmt->execute([
                $sectionId,
                $programId,
                $yearLevelId
            ]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    'The selected section does not match the program and year level.'
                );
            }
        } else {
            $sectionId = null;
        }

        // Prevent duplicate registration for the same term
        $stmt = $pdo->prepare(
            "SELECT id
             FROM student_registrations
             WHERE student_id = ?
               AND academic_year_id = ?
               AND semester_id = ?
               AND status IN ('PENDING', 'ACTIVE')
             LIMIT 1"
        );
        $stmt->execute([
            $studentId,
            $academicYearId,
            $semesterId
        ]);

        if ($stmt->fetch()) {
            throw new RuntimeException(
                'This student already has a pending or active registration for the selected academic year and semester.'
            );
        }

        // Create registration
        $stmt = $pdo->prepare(
            "INSERT INTO student_registrations (
                student_id,
                academic_year_id,
                semester_id,
                program_id,
                year_level_id,
                section_id,
                student_type,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'PENDING')"
        );

        $stmt->execute([
            $studentId,
            $academicYearId,
            $semesterId,
            $programId,
            $yearLevelId,
            $sectionId,
            $studentType
        ]);

        // Update the student's current academic placement.
        // The registration history remains in student_registrations.
        $stmt = $pdo->prepare(
            "UPDATE students
             SET program_id = ?,
                 year_level_id = ?,
                 section_id = ?
             WHERE id = ?"
        );

        $stmt->execute([
            $programId,
            $yearLevelId,
            $sectionId,
            $studentId
        ]);

        $pdo->commit();

        registrationFlash(
            'Student registration created successfully. It is pending activation.',
            'success'
        );

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        registrationFlash(
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to complete registration. Please verify the database configuration and try again.',
            'danger'
        );
    }

    redirectRegistration();
}

// Load form data
$students = [];
$academicYears = [];
$semesters = [];
$programs = [];
$yearLevels = [];
$sections = [];
$registrations = [];

try {
    $students = $pdo->query(
        "SELECT id, student_number, first_name, middle_name, last_name
         FROM students
         WHERE status = 'ACTIVE'
         ORDER BY last_name, first_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $academicYears = $pdo->query(
        "SELECT id, academic_year
         FROM academic_years
         WHERE status = 'ACTIVE'
         ORDER BY academic_year DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $semesters = $pdo->query(
        "SELECT id, semester_name
         FROM semesters
         WHERE status = 'ACTIVE'
         ORDER BY FIELD(
             semester_name,
             '1ST SEMESTER',
             '2ND SEMESTER',
             'SUMMER'
         )"
    )->fetchAll(PDO::FETCH_ASSOC);

    $programs = $pdo->query(
        "SELECT id, program_code, program_name
         FROM programs
         WHERE status = 'ACTIVE'
         ORDER BY program_code"
    )->fetchAll(PDO::FETCH_ASSOC);

    $yearLevels = $pdo->query(
        "SELECT id, year_number, year_name
         FROM year_levels
         ORDER BY year_number, year_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $sections = $pdo->query(
        "SELECT id, program_id, year_level_id, section_name, section_code
         FROM sections
         WHERE status = 'ACTIVE'
         ORDER BY section_name, section_code"
    )->fetchAll(PDO::FETCH_ASSOC);

    $registrations = $pdo->query(
        "SELECT
            r.id,
            r.status,
            r.student_type,
            r.registered_at,
            s.student_number,
            s.first_name,
            s.middle_name,
            s.last_name,
            ay.academic_year,
            sem.semester_name,
            p.program_code,
            yl.year_name,
            sec.section_name
         FROM student_registrations r
         INNER JOIN students s ON s.id = r.student_id
         INNER JOIN academic_years ay ON ay.id = r.academic_year_id
         INNER JOIN semesters sem ON sem.id = r.semester_id
         INNER JOIN programs p ON p.id = r.program_id
         INNER JOIN year_levels yl ON yl.id = r.year_level_id
         LEFT JOIN sections sec ON sec.id = r.section_id
         ORDER BY r.registered_at DESC, r.id DESC
         LIMIT 100"
    )->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $message = 'Unable to load registration data. Check that your database tables and columns exist.';
    $messageType = 'danger';
}

function h(mixed $value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration | PITA Smart Scheduling</title>

    <link rel="stylesheet" href="../assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/vendor/bootstrap-icons/bootstrap-icons.css">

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

        .breadcrumb {
            background: transparent;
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
            color: #012970;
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

        .table thead th {
            background: #f6f9ff;
            color: #012970;
            white-space: nowrap;
        }

        .badge-pending {
            background: #fff3cd;
            color: #856404;
        }

        .badge-active {
            background: #d1e7dd;
            color: #0f5132;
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
</head>
<body>

<main class="main">
    <div class="pagetitle mb-4">
        <h1><i class="bi bi-clipboard-check me-2"></i>Student Registration</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item">
                    <a href="students.php">Students</a>
                </li>
                <li class="breadcrumb-item active">Registration</li>
            </ol>
        </nav>
        <p class="text-muted">
            Register students for an academic year and semester.
        </p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= h($messageType) ?> alert-dismissible fade show">
            <?= h($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!in_array($role, ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true)): ?>
        <div class="alert alert-warning">
            You do not have permission to create student registrations.
        </div>
    <?php else: ?>

    <div class="card">
        <div class="card-body p-4">
            <h5 class="card-title mb-4">
                <i class="bi bi-person-plus me-2"></i>New Registration
            </h5>

            <form method="POST" action="" id="registrationForm">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label for="student_id" class="form-label">
                            Student <span class="text-danger">*</span>
                        </label>
                        <select name="student_id" id="student_id"
                                class="form-select" required>
                            <option value="">Select student</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int) $student['id'] ?>">
                                    <?= h($student['student_number']) ?> -
                                    <?= h($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="student_type" class="form-label">
                            Student Type <span class="text-danger">*</span>
                        </label>
                        <select name="student_type" id="student_type"
                                class="form-select" required>
                            <option value="">Select student type</option>
                            <option value="REGULAR">Regular</option>
                            <option value="IRREGULAR">Irregular</option>
                            <option value="TRANSFEREE">Transferee</option>
                            <option value="RETURNEE">Returnee</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="academic_year_id" class="form-label">
                            Academic Year <span class="text-danger">*</span>
                        </label>
                        <select name="academic_year_id" id="academic_year_id"
                                class="form-select" required>
                            <option value="">Select academic year</option>
                            <?php foreach ($academicYears as $year): ?>
                                <option value="<?= (int) $year['id'] ?>">
                                    <?= h($year['academic_year']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="semester_id" class="form-label">
                            Semester <span class="text-danger">*</span>
                        </label>
                        <select name="semester_id" id="semester_id"
                                class="form-select" required>
                            <option value="">Select semester</option>
                            <?php foreach ($semesters as $semester): ?>
                                <option value="<?= (int) $semester['id'] ?>">
                                    <?= h($semester['semester_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="program_id" class="form-label">
                            Program <span class="text-danger">*</span>
                        </label>
                        <select name="program_id" id="program_id"
                                class="form-select" required>
                            <option value="">Select program</option>
                            <?php foreach ($programs as $program): ?>
                                <option value="<?= (int) $program['id'] ?>">
                                    <?= h($program['program_code'] . ' - ' . $program['program_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="year_level_id" class="form-label">
                            Year Level <span class="text-danger">*</span>
                        </label>
                        <select name="year_level_id" id="year_level_id"
                                class="form-select" required>
                            <option value="">Select year level</option>
                            <?php foreach ($yearLevels as $level): ?>
                                <option value="<?= (int) $level['id'] ?>">
                                    <?= h($level['year_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="section_id" class="form-label">
                            Section
                        </label>
                        <select name="section_id" id="section_id"
                                class="form-select">
                            <option value="">No section assigned</option>
                            <?php foreach ($sections as $section): ?>
                                <option
                                    value="<?= (int) $section['id'] ?>"
                                    data-program="<?= (int) $section['program_id'] ?>"
                                    data-year="<?= (int) $section['year_level_id'] ?>">
                                    <?= h($section['section_code'] . ' - ' . $section['section_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">
                            Only sections matching the selected program and year level are shown.
                        </small>
                    </div>

                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check-circle me-1"></i>
                        Create Registration
                    </button>

                    <button type="reset" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Clear
                    </button>

                    <a href="students.php" class="btn btn-outline-primary">
                        <i class="bi bi-people me-1"></i>
                        Student Records
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php endif; ?>

    <div class="card">
        <div class="card-body p-4">
            <h5 class="card-title mb-3">
                <i class="bi bi-clock-history me-2"></i>Recent Registrations
            </h5>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Student Number</th>
                            <th>Student Name</th>
                            <th>Student Type</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                            <th>Program</th>
                            <th>Year Level</th>
                            <th>Section</th>
                            <th>Status</th>
                            <th>Date Registered</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$registrations): ?>
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">
                                No registrations found.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registrations as $registration): ?>
                            <tr>
                                <td><?= h($registration['student_number']) ?></td>
                                <td>
                                    <?= h($registration['last_name'] . ', ' . $registration['first_name'] . ' ' . ($registration['middle_name'] ?? '')) ?>
                                </td>
                                <td>
                                    <form method="POST" action="" class="d-flex align-items-center gap-2">
                                        <input type="hidden" name="registration_action" value="update_student_type">
                                        <input type="hidden" name="registration_id" value="<?= (int)$registration['id'] ?>">
                                        <select name="student_type" class="form-select form-select-sm" aria-label="Student type for <?= h($registration['student_number']) ?>" required>
                                            <option value="" <?= empty($registration['student_type']) ? 'selected' : '' ?>>
                                                Select type
                                            </option>
                                            <option value="REGULAR" <?= ($registration['student_type'] ?? '') === 'REGULAR' ? 'selected' : '' ?>>Regular</option>
                                            <option value="IRREGULAR" <?= ($registration['student_type'] ?? '') === 'IRREGULAR' ? 'selected' : '' ?>>Irregular</option>
                                            <option value="TRANSFEREE" <?= ($registration['student_type'] ?? '') === 'TRANSFEREE' ? 'selected' : '' ?>>Transferee</option>
                                            <option value="RETURNEE" <?= ($registration['student_type'] ?? '') === 'RETURNEE' ? 'selected' : '' ?>>Returnee</option>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            Save
                                        </button>
                                    </form>
                                </td>
                                <td><?= h($registration['academic_year']) ?></td>
                                <td><?= h($registration['semester_name']) ?></td>
                                <td><?= h($registration['program_code']) ?></td>
                                <td><?= h($registration['year_name']) ?></td>
                                <td><?= h($registration['section_name'] ?? 'Unassigned') ?></td>
                                <td>
                                    <?php
                                    $status = $registration['status'];
                                    $badgeClass = match ($status) {
                                        'ACTIVE' => 'badge-active',
                                        'PENDING' => 'badge-pending',
                                        default => 'bg-secondary'
                                    };
                                    ?>
                                    <span class="badge <?= h($badgeClass) ?>">
                                        <?= h($status) ?>
                                    </span>
                                </td>
                                <td>
                                    <?= h(date(
                                        'M d, Y h:i A',
                                        strtotime($registration['registered_at'])
                                    )) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</main>

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
(function () {
    const programSelect = document.getElementById('program_id');
    const yearSelect = document.getElementById('year_level_id');
    const sectionSelect = document.getElementById('section_id');

    function filterSections() {
        if (!programSelect || !yearSelect || !sectionSelect) return;

        const programId = programSelect.value;
        const yearId = yearSelect.value;
        let selectedStillValid = false;

        Array.from(sectionSelect.options).forEach(function (option, index) {
            if (index === 0) {
                option.hidden = false;
                return;
            }

            const matches =
                programId !== '' &&
                yearId !== '' &&
                option.dataset.program === programId &&
                option.dataset.year === yearId;

            option.hidden = !matches;
            option.disabled = !matches;

            if (matches && option.selected) {
                selectedStillValid = true;
            }
        });

        if (!selectedStillValid) {
            sectionSelect.value = '';
        }
    }

    programSelect?.addEventListener('change', filterSections);
    yearSelect?.addEventListener('change', filterSections);

    document.getElementById('registrationForm')
        ?.addEventListener('reset', function () {
            setTimeout(filterSections, 0);
        });

    filterSections();
})();
</script>

</body>
</html>