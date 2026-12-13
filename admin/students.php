<?php
require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/student-number.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/activity-log.php';

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role = $_SESSION['role'] ?? '';

$roleDisplay = match ($role) {
    'SUPER_ADMIN' => 'Super Administrator',
    'SCHEDULING_ADMIN' => 'Scheduling Administrator',
    'INSTRUCTOR' => 'Instructor',
    'STUDENT' => 'Student',
    default => 'User'
};

$message = '';
$messageType = 'success';

if (isset($_SESSION['student_flash_message'])) {
    $flash = $_SESSION['student_flash_message'];
    $message = $flash['message'] ?? '';
    $messageType = $flash['type'] ?? 'success';
    unset($_SESSION['student_flash_message']);
}

function setStudentFlashMessage(string $message, string $type = 'success'): void
{
    $_SESSION['student_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

function studentRedirect(): never
{
    header('Location: students.php');
    exit;
}

function studentPostString(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

/**
 * Convert student identifiers and names to uppercase.
 * Supports UTF-8 characters when the mbstring extension is available.
 */
function studentUpper(string $value): string
{
    return function_exists('mb_strtoupper')
        ? mb_strtoupper(trim($value), 'UTF-8')
        : strtoupper(trim($value));
}

function studentValidateContact(string $contactSuffix): ?string
{
    if ($contactSuffix === '') {
        return null;
    }

    if (!preg_match('/^\d{9}$/', $contactSuffix)) {
        throw new InvalidArgumentException(
            'Contact number must contain exactly 9 digits after the fixed 09 prefix.'
        );
    }

    return '09' . $contactSuffix;
}

function studentValidateEmail(string $email): ?string
{
    if ($email === '') {
        return null;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please enter a valid email address.');
    }

    return $email;
}

function studentName(string $first, string $middle, string $last): string
{
    return trim(implode(' ', array_filter(
        [$first, $middle, $last],
        static fn($value) => trim($value) !== ''
    )));
}

try {
    /*
    |--------------------------------------------------------------------------
    | ADD / EDIT / DEACTIVATE / DELETE STUDENT
    |--------------------------------------------------------------------------
    */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!in_array($role, ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true)) {
            http_response_code(403);
            exit('You are not authorized to manage students.');
        }

        $action = studentPostString('action');

        try {
            if ($action === 'add' || $action === 'edit') {
                $id = (int)($_POST['id'] ?? 0);

                // Accept six digits for convenience, then store the site-wide format.
                $studentNumber = normalizeStudentNumber(
                    studentPostString('student_number')
                );

                $firstName = studentUpper(
                    studentPostString('first_name')
                );

                $middleName = studentUpper(
                    studentPostString('middle_name')
                );

                $lastName = studentUpper(
                    studentPostString('last_name')
                );

                $email = studentValidateEmail(
                    studentPostString('email')
                );

                $contactNumber = studentValidateContact(
                    studentPostString('contact_number')
                );

                $programId = (int)($_POST['program_id'] ?? 0);
                $yearLevelId = (int)($_POST['year_level_id'] ?? 0);
                $sectionId = (int)($_POST['section_id'] ?? 0);

                $status = strtoupper(studentPostString('status'));

                $allowedStatuses = [
                    'ACTIVE',
                    'INACTIVE',
                    'GRADUATED',
                    'DROPPED'
                ];

                if ($studentNumber === '') {
                    throw new InvalidArgumentException(
                        'Student number is required.'
                    );
                }

                if (!hasValidStudentNumberFormat($studentNumber)) {
                    throw new InvalidArgumentException(
                        'Student number must use the format 00-0000.'
                    );
                }

                if ($firstName === '' || $lastName === '') {
                    throw new InvalidArgumentException(
                        'First name and last name are required.'
                    );
                }

                if ($programId <= 0 || $yearLevelId <= 0) {
                    throw new InvalidArgumentException(
                        'Please select a program and year level.'
                    );
                }

                if (!in_array($status, $allowedStatuses, true)) {
                    throw new InvalidArgumentException(
                        'Invalid student status.'
                    );
                }

                if ($action === 'edit' && $id <= 0) {
                    throw new InvalidArgumentException(
                        'Invalid student record.'
                    );
                }

                /*
                 * Verify the selected program exists and is active.
                 */
                $stmt = $pdo->prepare("
                    SELECT id
                    FROM programs
                    WHERE id = :id
                      AND status = 'ACTIVE'
                    LIMIT 1
                ");

                $stmt->execute(['id' => $programId]);

                if (!$stmt->fetchColumn()) {
                    throw new InvalidArgumentException(
                        'The selected program is unavailable or inactive.'
                    );
                }

                /*
                 * Verify the year level exists.
                 */
                $stmt = $pdo->prepare("
                    SELECT id
                    FROM year_levels
                    WHERE id = :id
                    LIMIT 1
                ");

                $stmt->execute(['id' => $yearLevelId]);

                if (!$stmt->fetchColumn()) {
                    throw new InvalidArgumentException(
                        'The selected year level is invalid.'
                    );
                }

                /*
                 * A section is optional. When supplied, it must match
                 * the selected program and year level.
                 */
                $sectionIdForSave = null;

                if ($sectionId > 0) {
                    $stmt = $pdo->prepare("
                        SELECT id
                        FROM sections
                        WHERE id = :section_id
                          AND program_id = :program_id
                          AND year_level_id = :year_level_id
                          AND status = 'ACTIVE'
                        LIMIT 1
                    ");

                    $stmt->execute([
                        'section_id' => $sectionId,
                        'program_id' => $programId,
                        'year_level_id' => $yearLevelId
                    ]);

                    if (!$stmt->fetchColumn()) {
                        throw new InvalidArgumentException(
                            'The selected section does not match the program and year level.'
                        );
                    }

                    $sectionIdForSave = $sectionId;
                }

                $duplicateSql = "
                    SELECT id
                    FROM students
                    WHERE student_number = :student_number
                ";

                $duplicateParams = [
                    'student_number' => $studentNumber
                ];

                if ($action === 'edit') {
                    $duplicateSql .= " AND id <> :id";
                    $duplicateParams['id'] = $id;
                }

                $duplicateSql .= " LIMIT 1";

                $stmt = $pdo->prepare($duplicateSql);
                $stmt->execute($duplicateParams);

                if ($stmt->fetchColumn()) {
                    throw new InvalidArgumentException(
                        'That student number is already registered.'
                    );
                }

                if ($action === 'add') {
                    $stmt = $pdo->prepare("
                        INSERT INTO students (
                            student_number,
                            first_name,
                            middle_name,
                            last_name,
                            email,
                            contact_number,
                            program_id,
                            year_level_id,
                            section_id,
                            status
                        ) VALUES (
                            :student_number,
                            :first_name,
                            :middle_name,
                            :last_name,
                            :email,
                            :contact_number,
                            :program_id,
                            :year_level_id,
                            :section_id,
                            :status
                        )
                    ");

                    $stmt->execute([
                        'student_number' => $studentNumber,
                        'first_name' => $firstName,
                        'middle_name' => $middleName !== '' ? $middleName : null,
                        'last_name' => $lastName,
                        'email' => $email,
                        'contact_number' => $contactNumber,
                        'program_id' => $programId,
                        'year_level_id' => $yearLevelId,
                        'section_id' => $sectionIdForSave,
                        'status' => $status
                    ]);

                    setStudentFlashMessage(
                        'Student added successfully.',
                        'success'
                    );
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE students
                        SET
                            student_number = :student_number,
                            first_name = :first_name,
                            middle_name = :middle_name,
                            last_name = :last_name,
                            email = :email,
                            contact_number = :contact_number,
                            program_id = :program_id,
                            year_level_id = :year_level_id,
                            section_id = :section_id,
                            status = :status,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ");

                    $stmt->execute([
                        'student_number' => $studentNumber,
                        'first_name' => $firstName,
                        'middle_name' => $middleName !== '' ? $middleName : null,
                        'last_name' => $lastName,
                        'email' => $email,
                        'contact_number' => $contactNumber,
                        'program_id' => $programId,
                        'year_level_id' => $yearLevelId,
                        'section_id' => $sectionIdForSave,
                        'status' => $status,
                        'id' => $id
                    ]);

                    setStudentFlashMessage(
                        'Student updated successfully.',
                        'success'
                    );
                }

                studentRedirect();
            }

            // Older tabs submit "delete" for deactivation. Never treat that as permanent removal.
            if ($action === 'deactivate' || $action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {
                    throw new InvalidArgumentException(
                        'Invalid student record.'
                    );
                }

                $stmt = $pdo->prepare("
                    UPDATE students
                    SET
                        status = 'INACTIVE',
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");

                $stmt->execute(['id' => $id]);

                setStudentFlashMessage(
                    'Student has been marked as inactive.',
                    'success'
                );

                studentRedirect();
            }

            if ($action === 'delete_permanently') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    throw new InvalidArgumentException('Invalid student record.');
                }

                $pdo->beginTransaction();
                // Lock the roster row before checking dependencies or the linked login.
                $stmt = $pdo->prepare('SELECT student_number, user_id, updated_at FROM students WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $target = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$target) {
                    throw new InvalidArgumentException('This student is no longer on the roster.');
                }
                if (normalizeStudentNumber($target['student_number']) !== studentPostString('student_number')
                    || (string)$target['user_id'] !== studentPostString('linked_user_id')
                    || (string)$target['updated_at'] !== studentPostString('updated_at')) {
                    throw new InvalidArgumentException('This student record changed. Review it before deleting.');
                }

                // The registration foreign key cascades on delete, so guard academic history explicitly.
                $history = $pdo->prepare('
                    SELECT 1 WHERE EXISTS (SELECT 1 FROM student_registrations WHERE student_id = ?)
                                OR EXISTS (SELECT 1 FROM student_transfer_credits WHERE student_id = ?)
                ');
                $history->execute([$id, $id]);
                if ($history->fetchColumn()) {
                    throw new InvalidArgumentException('This student has registrations or transfer credits. Use Deactivate to keep their academic history.');
                }

                if ($target['user_id'] !== null) {
                    $disable = $pdo->prepare("
                        UPDATE users SET status = 'INACTIVE', updated_at = CURRENT_TIMESTAMP
                        WHERE id = ? AND role = 'STUDENT' AND status = 'ACTIVE'
                    ");
                    $disable->execute([$target['user_id']]);
                }

                $delete = $pdo->prepare('DELETE FROM students WHERE id = ?');
                $delete->execute([$id]);
                if ($delete->rowCount() !== 1) {
                    throw new InvalidArgumentException('The student could not be deleted. Refresh and try again.');
                }
                if (!logActivity($pdo, (int)$_SESSION['user_id'], 'DELETE_STUDENT', 'Students', "Deleted student roster record #{$id}.")) {
                    throw new InvalidArgumentException('The deletion could not be logged. The student was kept.');
                }
                $pdo->commit();
                setStudentFlashMessage('Student deleted from the roster.');
                studentRedirect();
            }

            throw new InvalidArgumentException('Invalid request action.');

        } catch (InvalidArgumentException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setStudentFlashMessage($e->getMessage(), 'error');
            studentRedirect();

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Student save error: ' . $e->getMessage());

            if ($action === 'delete_permanently') {
                setStudentFlashMessage('Unable to delete this student. Refresh the roster and try again.', 'error');
            } elseif (($e->errorInfo[1] ?? null) === 1062) {
                setStudentFlashMessage(
                    'A record with that student number already exists.',
                    'error'
                );
            } else {
                setStudentFlashMessage(
                    'Unable to save the student. Please verify the information and try again.',
                    'error'
                );
            }

            studentRedirect();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD PROGRAMS, YEAR LEVELS, SECTIONS, AND STUDENTS
    |--------------------------------------------------------------------------
    */

    $programs = adminPreparedQuery($pdo, "
        SELECT id, program_code, program_name
        FROM programs
        WHERE status = 'ACTIVE'
        ORDER BY program_code
    ")->fetchAll(PDO::FETCH_ASSOC);

    $yearLevels = adminPreparedQuery($pdo, "
        SELECT id, year_number, year_name
        FROM year_levels
        ORDER BY year_number
    ")->fetchAll(PDO::FETCH_ASSOC);

    $sections = adminPreparedQuery($pdo, "
        SELECT
            id,
            program_id,
            year_level_id,
            section_name,
            section_code
        FROM sections
        WHERE status = 'ACTIVE'
        ORDER BY section_name, section_code
    ")->fetchAll(PDO::FETCH_ASSOC);

    /*
     * Load each student's most recent registration, if available.
     */
    $students = adminPreparedQuery($pdo, "
        SELECT
            s.*,
            p.program_code,
            p.program_name,
            yl.year_number,
            yl.year_name,
            sec.section_name,
            sec.section_code,
            (
                SELECT tc.id FROM student_transfer_credits tc
                WHERE tc.student_id = s.id LIMIT 1
            ) AS transfer_credit_id,
            (
                SELECT sr.id
                FROM student_registrations sr
                WHERE sr.student_id = s.id
                ORDER BY sr.registered_at DESC, sr.id DESC
                LIMIT 1
            ) AS registration_id,
            (
                SELECT sr.status
                FROM student_registrations sr
                WHERE sr.student_id = s.id
                ORDER BY sr.registered_at DESC, sr.id DESC
                LIMIT 1
            ) AS registration_status,
            (
                SELECT sr.enrollment_type
                FROM student_registrations sr
                WHERE sr.student_id = s.id
                ORDER BY sr.registered_at DESC, sr.id DESC
                LIMIT 1
            ) AS enrollment_type
        FROM students s
        LEFT JOIN programs p
            ON p.id = s.program_id
        LEFT JOIN year_levels yl
            ON yl.id = s.year_level_id
        LEFT JOIN sections sec
            ON sec.id = s.section_id
        ORDER BY s.last_name ASC, s.first_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);


    foreach ($students as &$studentRow) {
        $studentRow['student_number'] = normalizeStudentNumber(
            (string)($studentRow['student_number'] ?? '')
        );

        $studentRow['first_name'] = studentUpper(
            (string)($studentRow['first_name'] ?? '')
        );

        $studentRow['middle_name'] = studentUpper(
            (string)($studentRow['middle_name'] ?? '')
        );

        $studentRow['last_name'] = studentUpper(
            (string)($studentRow['last_name'] ?? '')
        );
    }
    unset($studentRow);

    /*
    |--------------------------------------------------------------------------
    | STATISTICS
    |--------------------------------------------------------------------------
    */

    $stats = adminPreparedQuery($pdo, "
        SELECT
            COUNT(*) AS total_students,
            COALESCE(SUM(CASE WHEN status = 'ACTIVE' THEN 1 ELSE 0 END), 0) AS active_students,
            COALESCE(SUM(CASE WHEN status = 'INACTIVE' THEN 1 ELSE 0 END), 0) AS inactive_students,
            COALESCE(SUM(CASE WHEN status = 'GRADUATED' THEN 1 ELSE 0 END), 0) AS graduated_students,
            COALESCE(SUM(CASE WHEN status = 'DROPPED' THEN 1 ELSE 0 END), 0) AS dropped_students
        FROM students
    ")->fetch(PDO::FETCH_ASSOC);

    $totalStudents = (int)($stats['total_students'] ?? 0);
    $activeStudents = (int)($stats['active_students'] ?? 0);
    $inactiveStudents = (int)($stats['inactive_students'] ?? 0);
    $graduatedStudents = (int)($stats['graduated_students'] ?? 0);
    $droppedStudents = (int)($stats['dropped_students'] ?? 0);

    $sectionsJson = json_encode(
        $sections,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    );

    $studentsJson = json_encode(
        $students,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    );

} catch (PDOException $e) {
    error_log('Students page database error: ' . $e->getMessage());

    http_response_code(500);
    exit(
        'Unable to load the students page. Please check the database configuration and table structure.'
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Students Management - PITA Smart Scheduler</title>

    <meta
        name="description"
        content="Student Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <link href="../img/pita.ico" rel="icon">
    <link href="../img/pita-optimized.png" rel="apple-touch-icon">

    <link href="https://fonts.gstatic.com" rel="preconnect">

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:400,500,600,700|Nunito:400,500,600,700|Poppins:400,500,600,700&amp;display=swap"
        rel="stylesheet"
    >

    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/vendor/boxicons/css/boxicons.min.css" rel="stylesheet">
    <link href="../css/style.min.css" rel="stylesheet">

    <style>
        body { background: #f6f9ff; }
        .main { padding-top: 90px; }
        .pagetitle h1 { font-weight: 700; color: #012970; }
        .header { box-shadow: 0 2px 12px rgba(1,41,112,.08); }
        .header .logo img { max-height: 38px; margin-right: 8px; }
        .header .logo span { font-size: 18px; font-weight: 700; color: #012970; }
        .sidebar { box-shadow: 0 0 20px rgba(1,41,112,.05); }
        .sidebar-nav .nav-link { margin: 5px 10px; border-radius: 8px; font-weight: 600; }
        .sidebar-nav .nav-link i { font-size: 18px; }

        .student-card {
            border: 0;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(1,41,112,.06);
        }

        .student-card .card-body { padding: 24px; }

        .student-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .student-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .student-search { position: relative; min-width: 280px; }
        .student-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .student-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .filter-select {
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
            min-width: 150px;
        }

        .btn-add-student {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .student-table-wrapper { overflow-x: auto; }
        .student-table { margin-bottom: 0; min-width: 1150px; }

        .student-table thead th {
            background: #f8faff;
            color: #495057;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            border-bottom: 1px solid #edf1f6;
            white-space: nowrap;
        }

        .student-table tbody td {
            vertical-align: middle;
            font-size: 13px;
            color: #495057;
        }

        .student-number, .student-name {
            font-weight: 700;
            color: #012970;
        }

        .student-email { font-size: 12px; color: #899bbd; }
        .program-name, .year-level-name, .section-name {
            color: #495057;
            font-weight: 600;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-badge.active { background: #e9f8f0; color: #198754; }
        .status-badge.inactive { background: #f1f3f5; color: #6c757d; }
        .status-badge.graduated { background: #eaf2ff; color: #0d6efd; }
        .status-badge.dropped { background: #ffe9e9; color: #dc3545; }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .student-actions { display: flex; align-items: center; gap: 5px; }

        .student-action-btn {
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            border: 0;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f4f7fb;
            color: #6c757d;
            transition: all .2s ease;
            text-decoration: none;
            cursor: pointer;
        }

        .student-action-btn:hover { transform: translateY(-1px); }
        .student-action-btn.view:hover { background: #eaf2ff; color: #0d6efd; }
        .student-action-btn.edit:hover { background: #fff7df; color: #d6a000; }
        .student-action-btn.deactivate:hover { background: #fff1de; color: #994500; }
        .student-action-btn.delete { background: #ffebed; color: #b42332; }
        html[data-theme="dark"] .student-action-btn.delete { background: #441e28; color: #ffadb5; }
        .student-actions .student-action-btn.delete:is(:hover, :focus-visible) { background: #bb2636; color: #fff; }
        .student-action-btn.subjects { background: #e8f7f5; color: #198754; }
        .student-action-btn.subjects:hover { background: #198754; color: #fff; }
        .student-action-btn.disabled { opacity: .4; cursor: not-allowed; pointer-events: none; }

        .student-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .student-pagination-info { color: #899bbd; font-size: 12px; font-weight: 600; }
        .student-pagination { display: flex; align-items: center; gap: 5px; margin: 0; padding: 0; list-style: none; }

        .student-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 9px;
            border: 1px solid #dce4ef;
            background: #fff;
            color: #495057;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .student-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .student-page-btn.active { background: #0d6efd; border-color: #0d6efd; color: #fff; }
        .student-page-btn:disabled { opacity: .45; cursor: not-allowed; }
        .student-page-ellipsis { min-width: 28px; text-align: center; color: #899bbd; font-size: 12px; }

        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(1,41,112,.35);
            backdrop-filter: blur(2px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.show { display: flex; }

        .custom-modal {
            width: 100%;
            max-width: 750px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 15px 50px rgba(1,41,112,.20);
            animation: modalSlideIn .2s ease;
        }

        @keyframes modalSlideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .custom-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .custom-modal-title { margin: 0; color: #012970; font-size: 18px; font-weight: 700; }
        .custom-modal-subtitle { margin: 3px 0 0; color: #899bbd; font-size: 11px; }

        .modal-close-btn {
            width: 35px;
            height: 35px;
            border: 0;
            border-radius: 7px;
            background: #f4f7fb;
            color: #6c757d;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .modal-close-btn:hover { background: #ffe9e9; color: #dc3545; }
        .custom-modal-body { padding: 24px; }
        .custom-modal-footer { padding: 18px 24px; border-top: 1px solid #edf1f6; display: flex; justify-content: flex-end; gap: 10px; }
        .student-confirm {
            width: min(460px, calc(100% - 32px));
            margin: auto;
            padding: 0;
            border: 0;
            color: var(--theme-text, #142b4c);
        }
        .student-confirm::backdrop { background: rgba(3, 10, 24, .58); backdrop-filter: blur(2px); }
        .student-confirm .custom-modal-footer { flex-wrap: wrap; }
        .student-confirm .custom-modal-body { font-size: 14px; overflow-wrap: anywhere; }
        .student-confirm .custom-modal-title { display: flex; align-items: center; gap: 10px; }
        .student-confirm .custom-modal-title i { color: #dc3545; }
        html[data-theme="dark"] .student-confirm .custom-modal-title i { color: #ffadb5; }
        .form-label { font-size: 12px; font-weight: 700; color: #495057; margin-bottom: 7px; }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #dce4ef;
            min-height: 42px;
            font-size: 13px;
        }

        .view-value {
            min-height: 42px;
            padding: 10px 12px;
            border-radius: 8px;
            background: #f8faff;
            border: 1px solid #edf1f6;
            color: #495057;
            font-size: 13px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .contact-number-wrapper { display: flex; align-items: stretch; width: 100%; }

        .contact-prefix {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 48px;
            padding: 0 12px;
            background: #f1f3f5;
            border: 1px solid #dce4ef;
            border-right: 0;
            border-radius: 8px 0 0 8px;
            color: #899bbd;
            font-size: 13px;
            font-weight: 700;
        }

        .contact-number-input { border-radius: 0 8px 8px 0 !important; flex: 1; }
        .section-loading { display: none; font-size: 11px; color: #899bbd; margin-top: 5px; }
        .section-loading.show { display: block; }

        .toast-message {
            position: fixed;
            right: 25px;
            bottom: 25px;
            min-width: 300px;
            max-width: 420px;
            background: #fff;
            border-radius: 10px;
            padding: 13px 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: 0 10px 35px rgba(1,41,112,.15);
            z-index: 5000;
            animation: toastSlideIn .3s ease;
        }

        .toast-message.hide { animation: toastSlideOut .3s ease forwards; }
        .toast-success { border-left: 4px solid #198754; }
        .toast-error { border-left: 4px solid #dc3545; }

        .toast-icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            flex: 0 0 30px;
        }

        .toast-success .toast-icon { background: #198754; color: #fff; }
        .toast-error .toast-icon { background: #dc3545; color: #fff; }
        .toast-text { flex: 1; line-height: 1.5; font-size: 13px; }
        .toast-close { border: 0; background: transparent; font-size: 22px; line-height: 1; cursor: pointer; color: #777; }
        .footer { margin-top: 30px; }

        @keyframes toastSlideIn {
            from { opacity: 0; transform: translateX(100%); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes toastSlideOut {
            from { opacity: 1; transform: translateX(0); }
            to { opacity: 0; transform: translateX(100%); }
        }

        @media (max-width: 767px) {
            .main { padding-top: 80px; }
            .student-toolbar { align-items: stretch; }
            .student-toolbar-left { width: 100%; }
            .student-search { width: 100%; min-width: 0; }
            .filter-select { flex: 1; min-width: 120px; }
            .btn-add-student { width: 100%; justify-content: center; }
            .student-card .card-body { padding: 16px; }
            .toast-message { left: 15px; right: 15px; bottom: 15px; min-width: auto; }
        }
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
            <img src="../img/pita-optimized.png" alt="Polytechnic Institute of Tabaco Logo" width="60" height="60">
            <span class="d-none d-lg-block">PITA - Smart Scheduler</span>
        </a>
        <i class="bi bi-list toggle-sidebar-btn"></i>
    </div>
</header>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">
    <div class="pagetitle">
        <h1>Students</h1>
        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item">People</li>
                <li class="breadcrumb-item active"><a href="students.php">Students</a></li>
            </ol>
        </nav>
    </div>

    <?php if ($message !== ''): ?>
        <div
            id="toastMessage"
            class="toast-message <?= $messageType === 'success' ? 'toast-success' : 'toast-error' ?>"
            role="alert"
        >
            <div class="toast-icon"><?= $messageType === 'success' ? '✓' : '!' ?></div>
            <div class="toast-text"><?= htmlspecialchars($message) ?></div>
            <button type="button" class="toast-close" onclick="closeToast()">&times;</button>
        </div>
    <?php endif; ?>

    <section class="section">
        <div class="row">
            <div class="col-lg-4 col-md-6">
                <div class="card student-card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle d-flex align-items-center justify-content-center"
                                style="width:45px;height:45px;background:#eaf2ff;color:#0d6efd;">
                                <i class="bi bi-people"></i>
                            </div>
                            <div class="ms-3">
                                <div class="text-muted" style="font-size:12px;">Total Students</div>
                                <div class="fw-bold" style="font-size:22px;color:#012970;">
                                    <?= $totalStudents ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 col-md-6">
                <div class="card student-card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle d-flex align-items-center justify-content-center"
                                style="width:45px;height:45px;background:#e9f8f0;color:#198754;">
                                <i class="bi bi-check-circle"></i>
                            </div>
                            <div class="ms-3">
                                <div class="text-muted" style="font-size:12px;">Active Students</div>
                                <div class="fw-bold" style="font-size:22px;color:#198754;">
                                    <?= $activeStudents ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 col-md-6">
                <div class="card student-card">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="rounded-circle d-flex align-items-center justify-content-center"
                                style="width:45px;height:45px;background:#f3eaff;color:#6f42c1;">
                                <i class="bi bi-mortarboard"></i>
                            </div>
                            <div class="ms-3">
                                <div class="text-muted" style="font-size:12px;">Graduated Students</div>
                                <div class="fw-bold" style="font-size:22px;color:#6f42c1;">
                                    <?= $graduatedStudents ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="row">
            <div class="col-12">
                <div class="card student-card">
                    <div class="card-body">
                        <div class="student-toolbar">
                            <div class="student-toolbar-left">
                                <div class="student-search">
                                    <i class="bi bi-search"></i>
                                    <input type="text" id="studentSearch" class="form-control" placeholder="Search students...">
                                </div>

                                <select id="statusFilter" class="form-select filter-select">
                                    <option value="ALL">All Status</option>
                                    <option value="ACTIVE">Active</option>
                                    <option value="INACTIVE">Inactive</option>
                                    <option value="GRADUATED">Graduated</option>
                                    <option value="DROPPED">Dropped</option>
                                </select>

                                <select id="studentTypeFilter" class="form-select filter-select" aria-label="Filter by student type">
                                    <option value="ALL">All Student Types</option>
                                    <option value="REGULAR">Regular</option>
                                    <option value="IRREGULAR">Irregular</option>
                                    <option value="TRANSFEREE">Transferee</option>
                                    <option value="RETURNEE">Returnee</option>
                                </select>

                                <select id="programFilter" class="form-select filter-select">
                                    <option value="ALL">All Programs</option>
                                    <?php foreach ($programs as $program): ?>
                                        <option value="<?= (int)$program['id'] ?>">
                                            <?= htmlspecialchars($program['program_code']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button type="button" class="btn btn-primary btn-add-student" id="addStudentBtn">
                                <i class="bi bi-plus-lg"></i> Add Student
                            </button>
                            <a class="btn btn-outline-primary" href="import-data.php?type=students">
                                <i class="bi bi-upload" aria-hidden="true"></i> Import Data
                            </a>
                        </div>

                        <div class="student-table-wrapper">
                            <table class="table student-table" id="studentTable">
                                <thead>
                                    <tr>
                                        <th>Student No.</th>
                                        <th>Student</th>
                                        <th>Email</th>
                                        <th>Contact</th>
                                        <th>Program</th>
                                        <th>Year Level</th>
                                        <th>Section</th>
                                        <th>Student Type</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>

                                <tbody id="studentTableBody">
                                <?php if (empty($students)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">
                                            No students have been added yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($students as $student): ?>
                                        <?php
                                        $middleInitial = !empty($student['middle_name'])
                                            ? studentUpper(substr(trim($student['middle_name']), 0, 1)) . '.'
                                            : '';

                                        $displayName = studentName(
                                            $student['first_name'] ?? '',
                                            $middleInitial,
                                            $student['last_name'] ?? ''
                                        );

                                        $programDisplay = trim(
                                            ($student['program_code'] ?? '') . ' ' .
                                            ($student['program_name'] ?? '')
                                        );

                                        $yearDisplay = $student['year_name'] ?? '';
                                        if ($yearDisplay === '' && isset($student['year_number'])) {
                                            $yearDisplay = 'Year ' . $student['year_number'];
                                        }

                                        $sectionDisplay = $student['section_name'] ?? '';
                                        if ($sectionDisplay === '' && !empty($student['section_code'])) {
                                            $sectionDisplay = $student['section_code'];
                                        }

                                        $searchData = strtolower(implode(' ', [
                                            $student['student_number'] ?? '',
                                            $displayName,
                                            $student['first_name'] ?? '',
                                            $student['middle_name'] ?? '',
                                            $student['last_name'] ?? '',
                                            $student['email'] ?? '',
                                            $student['contact_number'] ?? '',
                                            $student['program_code'] ?? '',
                                            $student['program_name'] ?? '',
                                            $student['year_number'] ?? '',
                                            $student['year_name'] ?? '',
                                            $student['section_name'] ?? '',
                                            $student['section_code'] ?? ''
                                        ]));

                                        $statusClasses = [
                                            'ACTIVE' => 'active',
                                            'INACTIVE' => 'inactive',
                                            'GRADUATED' => 'graduated',
                                            'DROPPED' => 'dropped'
                                        ];

                                        $statusClass = $statusClasses[$student['status']] ?? 'inactive';
                                        $statusText = ucfirst(strtolower($student['status'] ?? 'Unknown'));
                                        $studentType = strtoupper(trim((string)($student['enrollment_type'] ?? '')));
                                        $studentTypeText = $studentType !== ''
                                            ? ucwords(strtolower(str_replace('_', ' ', $studentType)))
                                            : (!empty($student['registration_id']) ? 'Unclassified' : 'Not registered');

                                        $studentJson = json_encode(
                                            $student,
                                            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                                        );
                                        ?>
                                        <tr
                                            data-student-row="1"
                                            data-status="<?= htmlspecialchars($student['status']) ?>"
                                            data-student-type="<?= htmlspecialchars($studentType) ?>"
                                            data-program="<?= (int)($student['program_id'] ?? 0) ?>"
                                            data-search="<?= htmlspecialchars($searchData) ?>"
                                        >
                                            <td>
                                                <span class="student-number">
                                                    <?= htmlspecialchars($student['student_number'] ?? '') ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="student-name"><?= htmlspecialchars($displayName) ?></div>
                                            </td>
                                            <td>
                                                <span class="student-email">
                                                    <?= htmlspecialchars($student['email'] ?: '—') ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars($student['contact_number'] ?: '—') ?></td>
                                            <td><span class="program-name"><?= htmlspecialchars($programDisplay ?: '—') ?></span></td>
                                            <td><span class="year-level-name"><?= htmlspecialchars($yearDisplay ?: '—') ?></span></td>
                                            <td><span class="section-name"><?= htmlspecialchars($sectionDisplay ?: '—') ?></span></td>
                                            <td><?= htmlspecialchars($studentTypeText) ?></td>
                                            <td>
                                                <span class="status-badge <?= $statusClass ?>">
                                                    <span class="status-dot"></span>
                                                    <?= htmlspecialchars($statusText) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="student-actions">
                                                    <button
                                                        type="button"
                                                        class="student-action-btn view"
                                                        title="View"
                                                        onclick='viewStudent(<?= $studentJson ?>)'
                                                    >
                                                        <i class="bi bi-eye"></i>
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="student-action-btn edit"
                                                        title="Edit"
                                                        onclick='editStudent(<?= $studentJson ?>)'
                                                    >
                                                        <i class="bi bi-pencil"></i>
                                                    </button>

                                                    <?php if (!empty($student['registration_id'])): ?>
                                                        <a
                                                            href="subject-enrollment.php?registration_id=<?= (int)$student['registration_id'] ?>"
                                                            class="student-action-btn subjects"
                                                            title="Manage Subjects"
                                                            aria-label="Manage Subjects for <?= htmlspecialchars($displayName) ?>"
                                                        >
                                                            <i class="bi bi-journal-bookmark"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <button
                                                            type="button"
                                                            class="student-action-btn subjects disabled"
                                                            title="Register this student first"
                                                            aria-label="This student has no registration yet"
                                                            disabled
                                                        >
                                                            <i class="bi bi-journal-bookmark"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <button
                                                        type="button"
                                                        class="student-action-btn deactivate"
                                                        title="Deactivate"
                                                        aria-label="Deactivate <?= htmlspecialchars($displayName) ?>"
                                                        onclick='confirmStudentAction(<?= $studentJson ?>, "deactivate")'
                                                    >
                                                        <i class="bi bi-person-x" aria-hidden="true"></i>
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="student-action-btn delete"
                                                        title="Delete Student"
                                                        aria-label="Delete student <?= htmlspecialchars($displayName) ?>"
                                                        aria-haspopup="dialog"
                                                        onclick='confirmStudentAction(<?= $studentJson ?>, "delete_permanently")'
                                                    >
                                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="student-pagination-wrapper">
                            <div id="studentPaginationInfo" class="student-pagination-info"></div>
                            <div id="studentPagination" class="student-pagination"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- ADD / EDIT STUDENT MODAL -->
<div id="studentModalOverlay" class="modal-overlay">
    <div class="custom-modal">
        <div class="custom-modal-header">
            <div>
                <h5 class="custom-modal-title" id="studentModalTitle">Add Student</h5>
                <p class="custom-modal-subtitle" id="studentModalSubtitle">Add an official roster record. Students can claim it after their ID card matches.</p>
            </div>
            <button type="button" class="modal-close-btn" id="closeStudentModal">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="custom-modal-body">
            <form id="studentForm" method="POST" action="">
                <input type="hidden" id="studentId" name="id" value="">
                <input type="hidden" id="formAction" name="action" value="add">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="studentNumber">Student Number</label>
                        <input type="text" id="studentNumber" name="student_number"
                            class="form-control"
                            placeholder="00-0000" inputmode="numeric" autocomplete="off"
                            pattern="[0-9]{2}-[0-9]{4}" title="Enter two digits, a hyphen, then four digits."
                            maxlength="7" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="email">Email Address</label>
                        <input type="email" id="email" name="email" class="form-control"
                            placeholder="student@example.com">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="firstName">First Name</label>
                        <input type="text" id="firstName" name="first_name"
                            class="form-control text-uppercase"
                            placeholder="First name" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="middleName">Middle Name</label>
                        <input type="text" id="middleName" name="middle_name"
                            class="form-control text-uppercase"
                            placeholder="Middle name">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="lastName">Last Name</label>
                        <input type="text" id="lastName" name="last_name"
                            class="form-control text-uppercase"
                            placeholder="Last name" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="contactNumber">Contact Number</label>
                        <div class="contact-number-wrapper">
                            <span class="contact-prefix">09</span>
                            <input type="text" id="contactNumber" name="contact_number"
                                class="form-control contact-number-input" placeholder="XXXXXXXXX"
                                maxlength="9" inputmode="numeric" autocomplete="tel" pattern="[0-9]{9}"
                                title="Enter exactly 9 digits after 09">
                        </div>
                        <small class="text-muted">Enter the remaining 9 digits after 09.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="programId">Program</label>
                        <select id="programId" name="program_id" class="form-select" required>
                            <option value="">Select Program</option>
                            <?php foreach ($programs as $program): ?>
                                <option value="<?= (int)$program['id'] ?>">
                                    <?= htmlspecialchars($program['program_code'] . ' - ' . $program['program_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="yearLevelId">Year Level</label>
                        <select id="yearLevelId" name="year_level_id" class="form-select" required>
                            <option value="">Select Year Level</option>
                            <?php foreach ($yearLevels as $yearLevel): ?>
                                <option value="<?= (int)$yearLevel['id'] ?>">
                                    <?= htmlspecialchars(
                                        $yearLevel['year_name'] ?: 'Year ' . $yearLevel['year_number']
                                    ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="sectionId">Section / Block</label>
                        <select id="sectionId" name="section_id" class="form-select">
                            <option value="">Select Program and Year Level first</option>
                        </select>
                        <div id="sectionLoading" class="section-loading">Loading sections...</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="studentStatus">Status</label>
                        <select id="studentStatus" name="status" class="form-select" required>
                            <option value="ACTIVE">Active</option>
                            <option value="INACTIVE">Inactive</option>
                            <option value="GRADUATED">Graduated</option>
                            <option value="DROPPED">Dropped</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>

        <div class="custom-modal-footer">
            <button type="button" class="btn btn-light" id="cancelStudentModal">Cancel</button>
            <button type="submit" form="studentForm" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i><span id="studentSaveLabel">Save Student</span>
            </button>
        </div>
    </div>
</div>

<!-- VIEW STUDENT MODAL -->
<div id="viewStudentModalOverlay" class="modal-overlay">
    <div class="custom-modal">
        <div class="custom-modal-header">
            <div>
                <h5 class="custom-modal-title">Student Details</h5>
                <p class="custom-modal-subtitle">Student information</p>
            </div>
            <button type="button" class="modal-close-btn" id="closeViewStudentModal">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="custom-modal-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Student Number</label>
                    <div class="view-value" id="viewStudentNumber">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <div class="view-value" id="viewStatus">—</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">First Name</label>
                    <div class="view-value" id="viewFirstName">—</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Middle Name</label>
                    <div class="view-value" id="viewMiddleName">—</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Last Name</label>
                    <div class="view-value" id="viewLastName">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <div class="view-value" id="viewEmail">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Contact Number</label>
                    <div class="view-value" id="viewContact">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Program</label>
                    <div class="view-value" id="viewProgram">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Year Level</label>
                    <div class="view-value" id="viewYearLevel">—</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Section / Block</label>
                    <div class="view-value" id="viewSection">—</div>
                </div>
            </div>
        </div>

        <div class="custom-modal-footer">
            <button type="button" class="btn btn-primary" id="closeViewStudentModalButton">Close</button>
        </div>
    </div>
</div>

<dialog id="studentActionDialog" class="custom-modal student-confirm"
        aria-labelledby="studentActionTitle" aria-describedby="studentActionName studentActionDetails">
    <form method="post" id="studentActionForm">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action">
        <input type="hidden" name="id">
        <input type="hidden" name="student_number">
        <input type="hidden" name="linked_user_id">
        <input type="hidden" name="updated_at">
        <div class="custom-modal-header">
            <h2 class="custom-modal-title">
                <i id="studentActionIcon" aria-hidden="true"></i>
                <span id="studentActionTitle"></span>
            </h2>
            <button type="button" class="modal-close-btn" aria-label="Close" onclick="studentActionDialog.close()">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div class="custom-modal-body">
            <strong id="studentActionName"></strong>
            <p id="studentActionDetails" class="text-muted mt-2 mb-0"></p>
        </div>
        <div class="custom-modal-footer">
            <button type="button" class="btn btn-light" id="cancelStudentAction" onclick="studentActionDialog.close()" autofocus>Cancel</button>
            <button type="submit" class="btn btn-danger" id="confirmStudentActionBtn"></button>
        </div>
    </form>
</dialog>

<footer id="footer" class="footer">
    <div class="copyright">
        <strong><span>Smart Class Scheduling and Conflict Detection System</span></strong>
    </div>
    <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>

<a href="#" class="back-to-top d-flex align-items-center justify-content-center">
    <i class="bi bi-arrow-up-short"></i>
</a>

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>

<script>
'use strict';

const allSections = <?= $sectionsJson ?: '[]' ?>;

const studentModalOverlay = document.getElementById('studentModalOverlay');
const studentForm = document.getElementById('studentForm');
const studentModalTitle = document.getElementById('studentModalTitle');
const studentModalSubtitle = document.getElementById('studentModalSubtitle');
const studentSaveLabel = document.getElementById('studentSaveLabel');
const addStudentButton = document.getElementById('addStudentBtn');
const closeStudentButton = document.getElementById('closeStudentModal');
const cancelStudentButton = document.getElementById('cancelStudentModal');

const studentTableBody = document.getElementById('studentTableBody');
const studentSearch = document.getElementById('studentSearch');
const statusFilter = document.getElementById('statusFilter');
const studentTypeFilter = document.getElementById('studentTypeFilter');
const programFilter = document.getElementById('programFilter');
const studentPagination = document.getElementById('studentPagination');
const studentPaginationInfo = document.getElementById('studentPaginationInfo');

const contactNumberInput = document.getElementById('contactNumber');
const programIdInput = document.getElementById('programId');
const yearLevelIdInput = document.getElementById('yearLevelId');
const sectionIdInput = document.getElementById('sectionId');

const viewStudentOverlay = document.getElementById('viewStudentModalOverlay');
const closeViewStudentButton = document.getElementById('closeViewStudentModal');
const closeViewStudentButtonBottom = document.getElementById('closeViewStudentModalButton');

const studentActionDialog = document.getElementById('studentActionDialog');
const studentActionForm = document.getElementById('studentActionForm');
const confirmStudentActionButton = document.getElementById('confirmStudentActionBtn');

const ROWS_PER_PAGE = 10;
let currentStudentPage = 1;


const uppercaseStudentFields = [
    document.getElementById('firstName'),
    document.getElementById('middleName'),
    document.getElementById('lastName')
];

const studentNumberInput = document.getElementById('studentNumber');
studentNumberInput?.addEventListener('input', function () {
    const digits = this.value.replace(/\D/g, '').slice(0, 6);
    this.value = digits.length > 2
        ? digits.slice(0, 2) + '-' + digits.slice(2)
        : digits;
});

uppercaseStudentFields.forEach(field => {
    if (!field) return;

    field.addEventListener('input', function () {
        const start = this.selectionStart;
        const end = this.selectionEnd;
        const uppercaseValue = this.value.toLocaleUpperCase();

        if (this.value !== uppercaseValue) {
            this.value = uppercaseValue;

            if (start !== null && end !== null) {
                this.setSelectionRange(start, end);
            }
        }
    });
});

function openModal(element) {
    element.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal(element) {
    element.classList.remove('show');

    if (!document.querySelector('.modal-overlay.show')) {
        document.body.style.overflow = '';
    }
}

function closeToast() {
    const toast = document.getElementById('toastMessage');
    if (!toast) return;

    toast.classList.add('hide');
    setTimeout(() => toast.remove(), 300);
}

if (document.getElementById('toastMessage')) {
    setTimeout(closeToast, 4000);
}


contactNumberInput.addEventListener('input', function () {
    this.value = this.value.replace(/\D/g, '').slice(0, 9);
});

studentForm.addEventListener('submit', function (event) {

    uppercaseStudentFields.forEach(field => {
        if (field) {
            field.value = field.value.toLocaleUpperCase().trim();
        }
    });

    const digits = contactNumberInput.value.trim();

    if (digits !== '' && !/^\d{9}$/.test(digits)) {
        event.preventDefault();
        alert('Enter exactly 9 digits after 09.');
        contactNumberInput.focus();
        return;
    }

    if (!programIdInput.value) {
        event.preventDefault();
        alert('Please select a program.');
        programIdInput.focus();
        return;
    }

    if (!yearLevelIdInput.value) {
        event.preventDefault();
        alert('Please select a year level.');
        yearLevelIdInput.focus();
    }
});

function resetSectionOptions(message = 'Select Program and Year Level first') {
    sectionIdInput.innerHTML = '';

    const option = document.createElement('option');
    option.value = '';
    option.textContent = message;

    sectionIdInput.appendChild(option);
    sectionIdInput.disabled = true;
}

function loadSections(programId, yearLevelId, selectedSectionId = '') {
    sectionIdInput.innerHTML = '';

    if (!programId || !yearLevelId) {
        resetSectionOptions();
        return;
    }

    const matchingSections = allSections.filter(section =>
        String(section.program_id) === String(programId) &&
        String(section.year_level_id) === String(yearLevelId)
    );

    const defaultOption = document.createElement('option');
    defaultOption.value = '';
    defaultOption.textContent = matchingSections.length
        ? 'Select Section / Block'
        : 'No active sections found';

    sectionIdInput.appendChild(defaultOption);

    matchingSections.forEach(section => {
        const option = document.createElement('option');
        option.value = section.id;
        option.textContent = section.section_code || section.section_name || '';

        if (selectedSectionId && String(section.id) === String(selectedSectionId)) {
            option.selected = true;
        }

        sectionIdInput.appendChild(option);
    });

    sectionIdInput.disabled = matchingSections.length === 0;
}

programIdInput.addEventListener('change', () => {
    loadSections(programIdInput.value, yearLevelIdInput.value);
});

yearLevelIdInput.addEventListener('change', () => {
    loadSections(programIdInput.value, yearLevelIdInput.value);
});

function getStudentName(student) {
    const middle = student.middle_name ? student.middle_name.trim() : '';
    const middleInitial = middle ? middle.charAt(0).toUpperCase() + '.' : '';

    return [
        student.first_name || '',
        middleInitial,
        student.last_name || ''
    ].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
}

function getStudentProgram(student) {
    const code = student.program_code || '';
    const name = student.program_name || '';

    if (code && name) return code + ' - ' + name;
    return code || name || '—';
}

function getStudentYear(student) {
    if (student.year_name) return student.year_name;

    if (student.year_number !== null && student.year_number !== undefined) {
        return 'Year ' + student.year_number;
    }

    return '—';
}

function getStudentSection(student) {
    const name = student.section_name || '';
    const code = student.section_code || '';

    if (name && code && name !== code) {
        return name + ' (' + code + ')';
    }

    return name || code || '—';
}

function setText(id, value) {
    document.getElementById(id).textContent = value || '—';
}

function viewStudent(student) {
    setText('viewStudentNumber', student.student_number);
    setText('viewFirstName', student.first_name);
    setText('viewMiddleName', student.middle_name);
    setText('viewLastName', student.last_name);
    setText('viewEmail', student.email);
    setText('viewContact', student.contact_number);
    setText('viewProgram', getStudentProgram(student));
    setText('viewYearLevel', getStudentYear(student));
    setText('viewSection', getStudentSection(student));
    setText('viewStatus', student.status);

    openModal(viewStudentOverlay);
}

function closeViewStudentModal() {
    closeModal(viewStudentOverlay);
}

closeViewStudentButton.addEventListener('click', closeViewStudentModal);
closeViewStudentButtonBottom.addEventListener('click', closeViewStudentModal);

function editStudent(student) {
    document.getElementById('studentId').value = student.id || '';
    document.getElementById('formAction').value = 'edit';

    document.getElementById('studentNumber').value =
        (student.student_number || '').toLocaleUpperCase();

    document.getElementById('firstName').value =
        (student.first_name || '').toLocaleUpperCase();

    document.getElementById('middleName').value =
        (student.middle_name || '').toLocaleUpperCase();

    document.getElementById('lastName').value =
        (student.last_name || '').toLocaleUpperCase();

    document.getElementById('email').value = student.email || '';

    let contact = String(student.contact_number || '').trim();

    if (/^09\d{9}$/.test(contact)) {
        contact = contact.substring(2);
    } else {
        contact = contact.replace(/\D/g, '');

        if (contact.startsWith('09')) {
            contact = contact.substring(2);
        }

        contact = contact.slice(0, 9);
    }

    contactNumberInput.value = contact;

    programIdInput.value = student.program_id || '';
    yearLevelIdInput.value = student.year_level_id || '';

    loadSections(
        student.program_id || '',
        student.year_level_id || '',
        student.section_id || ''
    );

    document.getElementById('studentStatus').value = student.status || 'ACTIVE';
    studentModalTitle.textContent = 'Edit Student';
    studentModalSubtitle.textContent = 'Update this student’s information.';
    studentSaveLabel.textContent = 'Save Changes';

    openModal(studentModalOverlay);
}

function resetStudentForm() {
    studentForm.reset();

    document.getElementById('studentId').value = '';
    document.getElementById('formAction').value = 'add';
    document.getElementById('studentStatus').value = 'ACTIVE';

    contactNumberInput.value = '';
    resetSectionOptions();

    studentModalTitle.textContent = 'Add Student';
    studentModalSubtitle.textContent = 'Add an official roster record. Students can claim it after their ID card matches.';
    studentSaveLabel.textContent = 'Save Student';
}

addStudentButton.addEventListener('click', function () {
    resetStudentForm();
    openModal(studentModalOverlay);
});

function closeStudentModal() {
    closeModal(studentModalOverlay);
    resetStudentForm();
}

closeStudentButton.addEventListener('click', closeStudentModal);
cancelStudentButton.addEventListener('click', closeStudentModal);

studentModalOverlay.addEventListener('click', event => {
    if (event.target === studentModalOverlay) closeStudentModal();
});

viewStudentOverlay.addEventListener('click', event => {
    if (event.target === viewStudentOverlay) closeViewStudentModal();
});

function confirmStudentAction(student, action) {
    const deleting = action === 'delete_permanently';
    const protectedRecord = deleting && Boolean(student.registration_id || student.transfer_credit_id);
    const fields = studentActionForm.elements;
    fields.namedItem('action').value = protectedRecord ? '' : action;
    fields.namedItem('id').value = student.id;
    fields.namedItem('student_number').value = student.student_number;
    fields.namedItem('linked_user_id').value = student.user_id ?? '';
    fields.namedItem('updated_at').value = student.updated_at;

    let title = 'Deactivate student?';
    let details = 'This student will be marked inactive and stay on the roster.';
    if (protectedRecord) {
        title = 'Student cannot be deleted';
        details = 'This student has registrations or transfer credits. Use Deactivate to keep their academic history.';
    } else if (deleting) {
        title = 'Delete student?';
        details = 'This permanently removes the student from the roster.';
        if (student.user_id) {
            details += ' The linked student login will be disabled. Verified numbers stay reserved.';
        }
        details += ' This cannot be undone.';
    }

    document.getElementById('studentActionIcon').className = deleting ? 'bi bi-trash' : 'bi bi-person-x';
    setText('studentActionTitle', title);
    setText('studentActionName', getStudentName(student) + ' (' + student.student_number + ')');
    setText('studentActionDetails', details);
    setText('cancelStudentAction', protectedRecord ? 'Close' : 'Cancel');
    confirmStudentActionButton.textContent = deleting ? 'Delete Student' : 'Deactivate';
    confirmStudentActionButton.hidden = protectedRecord;
    confirmStudentActionButton.disabled = protectedRecord;
    studentActionDialog.showModal();
}

studentActionDialog.addEventListener('click', event => {
    if (event.target === studentActionDialog) studentActionDialog.close();
});

function getStudentRows() {
    return Array.from(
        studentTableBody.querySelectorAll('tr[data-student-row="1"]')
    );
}

function getFilteredStudentRows() {
    const searchValue = (studentSearch.value || '').toLowerCase().trim();
    const selectedStatus = statusFilter.value;
    const selectedStudentType = studentTypeFilter.value;
    const selectedProgram = programFilter.value;

    return getStudentRows().filter(row => {
        const searchData = (row.dataset.search || '').toLowerCase().trim();
        const rowStatus = row.dataset.status || '';
        const rowStudentType = row.dataset.studentType || '';
        const rowProgram = row.dataset.program || '';

        const matchesSearch = !searchValue || searchData.includes(searchValue);
        const matchesStatus = selectedStatus === 'ALL' || rowStatus === selectedStatus;
        const matchesStudentType = selectedStudentType === 'ALL' || rowStudentType === selectedStudentType;
        const matchesProgram = selectedProgram === 'ALL' || rowProgram === selectedProgram;

        return matchesSearch && matchesStatus && matchesStudentType && matchesProgram;
    });
}

function createStudentPageButton(label, page, disabled = false, active = false, title = '') {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'student-page-btn';

    if (active) button.classList.add('active');

    button.textContent = label;
    button.disabled = disabled;

    if (title) button.title = title;

    if (!disabled && !active) {
        button.addEventListener('click', function () {
            currentStudentPage = page;
            renderStudents();
        });
    }

    return button;
}

function renderStudentPagination(totalRows, totalPages, startIndex, endIndex) {
    studentPagination.innerHTML = '';

    if (totalRows === 0) {
        studentPaginationInfo.textContent = 'No students found';
        return;
    }

    studentPaginationInfo.textContent =
        'Showing ' + (startIndex + 1) + ' to ' + endIndex +
        ' of ' + totalRows + ' students';

    if (totalPages <= 1) return;

    studentPagination.appendChild(
        createStudentPageButton(
            '‹',
            currentStudentPage - 1,
            currentStudentPage === 1,
            false,
            'Previous'
        )
    );

    const pages = [];

    if (totalPages <= 7) {
        for (let i = 1; i <= totalPages; i++) pages.push(i);
    } else {
        pages.push(1);

        if (currentStudentPage > 4) pages.push('...');

        const start = Math.max(2, currentStudentPage - 1);
        const end = Math.min(totalPages - 1, currentStudentPage + 1);

        for (let i = start; i <= end; i++) pages.push(i);

        if (currentStudentPage < totalPages - 3) pages.push('...');

        pages.push(totalPages);
    }

    pages.forEach(page => {
        if (page === '...') {
            const span = document.createElement('span');
            span.className = 'student-page-ellipsis';
            span.textContent = '...';
            studentPagination.appendChild(span);
        } else {
            studentPagination.appendChild(
                createStudentPageButton(
                    String(page),
                    page,
                    false,
                    page === currentStudentPage
                )
            );
        }
    });

    studentPagination.appendChild(
        createStudentPageButton(
            '›',
            currentStudentPage + 1,
            currentStudentPage === totalPages,
            false,
            'Next'
        )
    );
}

function renderStudents() {
    const allRows = getStudentRows();
    const filteredRows = getFilteredStudentRows();
    const totalRows = filteredRows.length;
    const totalPages = Math.max(1, Math.ceil(totalRows / ROWS_PER_PAGE));

    currentStudentPage = Math.min(currentStudentPage, totalPages);

    allRows.forEach(row => row.style.display = 'none');

    const startIndex = (currentStudentPage - 1) * ROWS_PER_PAGE;
    const endIndex = Math.min(startIndex + ROWS_PER_PAGE, totalRows);

    filteredRows.slice(startIndex, endIndex).forEach(row => {
        row.style.display = '';
    });

    renderStudentPagination(totalRows, totalPages, startIndex, endIndex);
}

studentSearch.addEventListener('input', () => {
    currentStudentPage = 1;
    renderStudents();
});

statusFilter.addEventListener('change', () => {
    currentStudentPage = 1;
    renderStudents();
});

studentTypeFilter.addEventListener('change', () => {
    currentStudentPage = 1;
    renderStudents();
});

programFilter.addEventListener('change', () => {
    currentStudentPage = 1;
    renderStudents();
});

document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;

    if (studentModalOverlay.classList.contains('show')) {
        closeStudentModal();
    } else if (viewStudentOverlay.classList.contains('show')) {
        closeViewStudentModal();
    }
});

renderStudents();
</script>
</body>
</html>
