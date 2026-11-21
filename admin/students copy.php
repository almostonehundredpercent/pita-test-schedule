<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';

// =====================================================
// AUTHENTICATION CHECK
// =====================================================

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// =====================================================
// LOGGED-IN USER INFORMATION
// =====================================================

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role = $_SESSION['role'] ?? '';

// =====================================================
// DISPLAY ROLE
// =====================================================

switch ($role) {
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}

// =====================================================
// FIRST NAME
// =====================================================

$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

if (isset($_SESSION['student_flash_message'])) {

    $message =
        $_SESSION['student_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['student_flash_message']['type'] ?? 'success';

    unset($_SESSION['student_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setStudentFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['student_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD STUDENT
        // =================================================

        if ($action === 'add') {

            $studentNumber = trim(
                $_POST['student_number'] ?? ''
            );

            $firstNameInput = ucwords(
                strtolower(
                    trim($_POST['first_name'] ?? '')
                )
            );

            $middleName = trim(
                $_POST['middle_name'] ?? ''
            );

            $lastNameInput = ucwords(
                strtolower(
                    trim($_POST['last_name'] ?? '')
                )
            );

            $email = trim(
                $_POST['email'] ?? ''
            );

            $contactSuffix = preg_replace(
                '/\D/',
                '',
                $_POST['contact_number'] ?? ''
            );

            $programId = intval(
                $_POST['program_id'] ?? 0
            );

            $yearLevelId = intval(
                $_POST['year_level_id'] ?? 0
            );

            $sectionId = intval(
                $_POST['section_id'] ?? 0
            );

            $status = strtoupper(
                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )
            );

            // ---------------------------------------------
            // REQUIRED FIELDS
            // ---------------------------------------------

            if ($studentNumber === '') {

                throw new Exception(
                    'Please enter the student number.'
                );
            }

            if (
                $firstNameInput === '' ||
                $lastNameInput === ''
            ) {

                throw new Exception(
                    'Please enter the student first name and last name.'
                );
            }

            if ($programId <= 0) {

                throw new Exception(
                    'Please select a program.'
                );
            }

            if ($yearLevelId <= 0) {

                throw new Exception(
                    'Please select a year level.'
                );
            }

            // ---------------------------------------------
            // STATUS VALIDATION
            // ---------------------------------------------

            if (
                !in_array(
                    $status,
                    [
                        'ACTIVE',
                        'INACTIVE',
                        'GRADUATED',
                        'DROPPED'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid student status.'
                );
            }

            // ---------------------------------------------
            // EMAIL VALIDATION
            // ---------------------------------------------

            if (
                $email !== '' &&
                !filter_var(
                    $email,
                    FILTER_VALIDATE_EMAIL
                )
            ) {

                throw new Exception(
                    'Please enter a valid email address.'
                );
            }

            // ---------------------------------------------
            // CONTACT VALIDATION
            // ---------------------------------------------

            if ($contactSuffix !== '') {

                if (
                    !preg_match(
                        '/^\d{9}$/',
                        $contactSuffix
                    )
                ) {

                    throw new Exception(
                        'Contact number must contain exactly 9 digits after 09.'
                    );
                }

                $contactNumber =
                    '09' . $contactSuffix;

            } else {

                $contactNumber = null;
            }

            // ---------------------------------------------
            // STUDENT NUMBER UNIQUENESS
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM students
                 WHERE student_number = ?
                 LIMIT 1"
            );

            $check->execute([
                $studentNumber
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Student Number already exists.'
                );
            }

            // ---------------------------------------------
            // PROGRAM VALIDATION
            // ---------------------------------------------

            $programCheck = $pdo->prepare(
                "SELECT id
                 FROM programs
                 WHERE id = ?
                 AND status = 'ACTIVE'
                 LIMIT 1"
            );

            $programCheck->execute([
                $programId
            ]);

            if (!$programCheck->fetch()) {

                throw new Exception(
                    'The selected program is invalid or inactive.'
                );
            }

            // ---------------------------------------------
            // YEAR LEVEL VALIDATION
            // ---------------------------------------------

            $yearCheck = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE id = ?
                 LIMIT 1"
            );

            $yearCheck->execute([
                $yearLevelId
            ]);

            if (!$yearCheck->fetch()) {

                throw new Exception(
                    'The selected year level is invalid.'
                );
            }

            // ---------------------------------------------
            // SECTION VALIDATION
            // ---------------------------------------------

            if ($sectionId > 0) {

                $sectionCheck = $pdo->prepare(
                    "SELECT id
                     FROM sections
                     WHERE id = ?
                     AND program_id = ?
                     AND year_level_id = ?
                     AND status = 'ACTIVE'
                     LIMIT 1"
                );

                $sectionCheck->execute([
                    $sectionId,
                    $programId,
                    $yearLevelId
                ]);

                if (!$sectionCheck->fetch()) {

                    throw new Exception(
                        'The selected section does not belong to the selected program and year level.'
                    );
                }

            } else {

                $sectionId = null;
            }

            // ---------------------------------------------
            // INSERT STUDENT
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "INSERT INTO students
                (
                    user_id,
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
                )
                VALUES
                (
                    NULL,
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
                )"
            );

            $stmt->execute([

                ':student_number' =>
                    $studentNumber,

                ':first_name' =>
                    $firstNameInput,

                ':middle_name' =>
                    $middleName !== ''
                        ? ucwords(strtolower($middleName))
                        : null,

                ':last_name' =>
                    $lastNameInput,

                ':email' =>
                    $email !== ''
                        ? $email
                        : null,

                ':contact_number' =>
                    $contactNumber,

                ':program_id' =>
                    $programId,

                ':year_level_id' =>
                    $yearLevelId,

                ':section_id' =>
                    $sectionId,

                ':status' =>
                    $status
            ]);

            setStudentFlashMessage(
                'Student successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // EDIT STUDENT
        // =================================================

        elseif ($action === 'edit') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $studentNumber = trim(
                $_POST['student_number'] ?? ''
            );

            $firstNameInput = ucwords(
                strtolower(
                    trim($_POST['first_name'] ?? '')
                )
            );

            $middleName = trim(
                $_POST['middle_name'] ?? ''
            );

            $lastNameInput = ucwords(
                strtolower(
                    trim($_POST['last_name'] ?? '')
                )
            );

            $email = trim(
                $_POST['email'] ?? ''
            );

            $contactSuffix = preg_replace(
                '/\D/',
                '',
                $_POST['contact_number'] ?? ''
            );

            $programId = intval(
                $_POST['program_id'] ?? 0
            );

            $yearLevelId = intval(
                $_POST['year_level_id'] ?? 0
            );

            $sectionId = intval(
                $_POST['section_id'] ?? 0
            );

            $status = strtoupper(
                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )
            );

            // ---------------------------------------------
            // BASIC VALIDATION
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid student.'
                );
            }

            if ($studentNumber === '') {

                throw new Exception(
                    'Please enter the student number.'
                );
            }

            if (
                $firstNameInput === '' ||
                $lastNameInput === ''
            ) {

                throw new Exception(
                    'Please enter the student first name and last name.'
                );
            }

            if ($programId <= 0) {

                throw new Exception(
                    'Please select a program.'
                );
            }

            if ($yearLevelId <= 0) {

                throw new Exception(
                    'Please select a year level.'
                );
            }

            if (
                !in_array(
                    $status,
                    [
                        'ACTIVE',
                        'INACTIVE',
                        'GRADUATED',
                        'DROPPED'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid student status.'
                );
            }

            // ---------------------------------------------
            // EMAIL VALIDATION
            // ---------------------------------------------

            if (
                $email !== '' &&
                !filter_var(
                    $email,
                    FILTER_VALIDATE_EMAIL
                )
            ) {

                throw new Exception(
                    'Please enter a valid email address.'
                );
            }

            // ---------------------------------------------
            // CONTACT VALIDATION
            // ---------------------------------------------

            if ($contactSuffix !== '') {

                if (
                    !preg_match(
                        '/^\d{9}$/',
                        $contactSuffix
                    )
                ) {

                    throw new Exception(
                        'Contact number must contain exactly 9 digits after 09.'
                    );
                }

                $contactNumber =
                    '09' . $contactSuffix;

            } else {

                $contactNumber = null;
            }

            // ---------------------------------------------
            // STUDENT NUMBER UNIQUENESS
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM students
                 WHERE student_number = ?
                 AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $studentNumber,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another student already uses this Student Number.'
                );
            }

            // ---------------------------------------------
            // PROGRAM VALIDATION
            // ---------------------------------------------

            $programCheck = $pdo->prepare(
                "SELECT id
                 FROM programs
                 WHERE id = ?
                 AND status = 'ACTIVE'
                 LIMIT 1"
            );

            $programCheck->execute([
                $programId
            ]);

            if (!$programCheck->fetch()) {

                throw new Exception(
                    'The selected program is invalid or inactive.'
                );
            }

            // ---------------------------------------------
            // YEAR LEVEL VALIDATION
            // ---------------------------------------------

            $yearCheck = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE id = ?
                 LIMIT 1"
            );

            $yearCheck->execute([
                $yearLevelId
            ]);

            if (!$yearCheck->fetch()) {

                throw new Exception(
                    'The selected year level is invalid.'
                );
            }

            // ---------------------------------------------
            // SECTION VALIDATION
            // ---------------------------------------------

            if ($sectionId > 0) {

                $sectionCheck = $pdo->prepare(
                    "SELECT id
                     FROM sections
                     WHERE id = ?
                     AND program_id = ?
                     AND year_level_id = ?
                     AND status = 'ACTIVE'
                     LIMIT 1"
                );

                $sectionCheck->execute([
                    $sectionId,
                    $programId,
                    $yearLevelId
                ]);

                if (!$sectionCheck->fetch()) {

                    throw new Exception(
                        'The selected section does not belong to the selected program and year level.'
                    );
                }

            } else {

                $sectionId = null;
            }

            // ---------------------------------------------
            // UPDATE STUDENT
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE students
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
                    status = :status
                 WHERE id = :id"
            );

            $stmt->execute([

                ':student_number' =>
                    $studentNumber,

                ':first_name' =>
                    $firstNameInput,

                ':middle_name' =>
                    $middleName !== ''
                        ? ucwords(strtolower($middleName))
                        : null,

                ':last_name' =>
                    $lastNameInput,

                ':email' =>
                    $email !== ''
                        ? $email
                        : null,

                ':contact_number' =>
                    $contactNumber,

                ':program_id' =>
                    $programId,

                ':year_level_id' =>
                    $yearLevelId,

                ':section_id' =>
                    $sectionId,

                ':status' =>
                    $status,

                ':id' =>
                    $id
            ]);

            setStudentFlashMessage(
                'Student successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // DEACTIVATE STUDENT
        // =================================================

        elseif ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid student.'
                );
            }

            $stmt = $pdo->prepare(
                "UPDATE students
                 SET status = 'INACTIVE'
                 WHERE id = ?"
            );

            $stmt->execute([
                $id
            ]);

            setStudentFlashMessage(
                'Student has been deactivated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

    } catch (PDOException $e) {

        setStudentFlashMessage(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;

    } catch (Exception $e) {

        setStudentFlashMessage(
            $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;
    }
}

// =====================================================
// LOAD ACTIVE PROGRAMS
// =====================================================

$programs = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            program_code,
            program_name
         FROM programs
         WHERE status = 'ACTIVE'
         ORDER BY program_code ASC"
    );

    $programs =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load programs: ' .
        $e->getMessage();

    $messageType = 'danger';
}

// =====================================================
// LOAD YEAR LEVELS
// =====================================================

$yearLevels = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            year_number,
            year_name
         FROM year_levels
         ORDER BY year_number ASC"
    );

    $yearLevels =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load year levels: ' .
        $e->getMessage();

    $messageType = 'danger';
}

// =====================================================
// LOAD ACTIVE SECTIONS
// =====================================================
// IMPORTANT:
// No get-sections.php is used.
// All active sections are loaded directly here.
// =====================================================

$sections = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            program_id,
            year_level_id,
            section_name,
            section_code
         FROM sections
         WHERE status = 'ACTIVE'
         ORDER BY section_name ASC, section_code ASC"
    );

    $sections =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load sections: ' .
        $e->getMessage();

    $messageType = 'danger';
}

// =====================================================
// LOAD STUDENTS
// =====================================================

$students = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            s.*,

            p.program_code,
            p.program_name,

            yl.year_number,
            yl.year_name,

            sec.section_name,
            sec.section_code

         FROM students s

         LEFT JOIN programs p
            ON s.program_id = p.id

         LEFT JOIN year_levels yl
            ON s.year_level_id = yl.id

         LEFT JOIN sections sec
            ON s.section_id = sec.id

         ORDER BY
            s.last_name ASC,
            s.first_name ASC"
    );

    $students =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load students from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $students = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalStudents =
    count($students);

$activeStudents = 0;
$inactiveStudents = 0;
$graduatedStudents = 0;
$droppedStudents = 0;

foreach ($students as $student) {

    switch ($student['status']) {

        case 'ACTIVE':
            $activeStudents++;
            break;

        case 'INACTIVE':
            $inactiveStudents++;
            break;

        case 'GRADUATED':
            $graduatedStudents++;
            break;

        case 'DROPPED':
            $droppedStudents++;
            break;
    }
}

// =====================================================
// JSON DATA FOR JAVASCRIPT
// =====================================================

$sectionsJson = json_encode(
    $sections,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
);

$studentsJson = json_encode(
    $students,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP
);

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Students Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Student Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <link
        href="../img/pita.ico"
        rel="icon"
    >

    <link
        href="../img/pita-optimized.png"
        rel="apple-touch-icon"
    >

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >

    <link
        href="../bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/boxicons/css/boxicons.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/remixicon/remixicon.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/simple-datatables/style.css"
        rel="stylesheet"
    >

    <link
        href="../css/style.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #f6f9ff;
        }

        .main {
            padding-top: 90px;
        }

        .pagetitle h1 {
            font-weight: 700;
            color: #012970;
        }

        .header {
            box-shadow:
                0 2px 12px
                rgba(1, 41, 112, 0.08);
        }

        .header .logo img {
            max-height: 38px;
            margin-right: 8px;
        }

        .header .logo span {
            font-size: 18px;
            font-weight: 700;
            color: #012970;
        }

        .sidebar {
            box-shadow:
                0 0 20px
                rgba(1, 41, 112, 0.05);
        }

        .sidebar-nav .nav-link {
            margin: 5px 10px;
            border-radius: 8px;
            font-weight: 600;
        }

        .sidebar-nav .nav-link i {
            font-size: 18px;
        }

        .student-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .student-card .card-body {
            padding: 24px;
        }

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

        .student-search {
            position: relative;
            min-width: 280px;
        }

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

        .student-search input:focus {
            border-color: #0d6efd;
            box-shadow:
                0 0 0 0.15rem
                rgba(13, 110, 253, 0.10);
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

        .btn-add-student i {
            font-size: 18px;
        }

        .student-table-wrapper {
            overflow-x: auto;
        }

        .student-table {
            margin-bottom: 0;
            min-width: 1150px;
        }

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

        .student-number {
            font-weight: 700;
            color: #012970;
        }

        .student-name {
            font-weight: 700;
            color: #012970;
        }

        .student-email {
            font-size: 12px;
            color: #899bbd;
        }

        .program-name {
            color: #495057;
            font-weight: 600;
        }

        .year-level-name {
            color: #495057;
            font-weight: 600;
        }

        .section-name {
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

        .status-badge.active {
            background: #e9f8f0;
            color: #198754;
        }

        .status-badge.inactive {
            background: #f1f3f5;
            color: #6c757d;
        }

        .status-badge.graduated {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .status-badge.dropped {
            background: #ffe9e9;
            color: #dc3545;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .student-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .student-action-btn {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f4f7fb;
            color: #6c757d;
            transition: all .2s ease;
        }

        .student-action-btn:hover {
            transform: translateY(-1px);
        }

        .student-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .student-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .student-action-btn.delete:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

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

        .student-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .student-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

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

        .student-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .student-page-btn:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .student-page-ellipsis {
            min-width: 28px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(1, 41, 112, .35);
            backdrop-filter: blur(2px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.show {
            display: flex;
        }

        .custom-modal {
            width: 100%;
            max-width: 750px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow:
                0 15px 50px
                rgba(1, 41, 112, .20);
            animation: modalSlideIn .2s ease;
        }

        @keyframes modalSlideIn {

            from {
                opacity: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .custom-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .custom-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .custom-modal-subtitle {
            margin: 3px 0 0;
            color: #899bbd;
            font-size: 11px;
        }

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

        .modal-close-btn:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .custom-modal-body {
            padding: 24px;
        }

        .custom-modal-footer {
            padding: 18px 24px;
            border-top: 1px solid #edf1f6;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .form-label {
            font-size: 12px;
            font-weight: 700;
            color: #495057;
            margin-bottom: 7px;
        }

        .form-control,
        .form-select {
            border-radius: 8px;
            border: 1px solid #dce4ef;
            min-height: 42px;
            font-size: 13px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #0d6efd;
            box-shadow:
                0 0 0 .15rem
                rgba(13, 110, 253, .10);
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
        }

        /* =================================================
           CONTACT NUMBER
        ================================================= */

        .contact-number-wrapper {
            display: flex;
            align-items: stretch;
            width: 100%;
        }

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

        .contact-number-input {
            border-radius: 0 8px 8px 0 !important;
            flex: 1;
        }

        .contact-number-input:focus {
            position: relative;
            z-index: 2;
        }

        /* =================================================
           SECTION LOADING
        ================================================= */

        .section-loading {
            display: none;
            font-size: 11px;
            color: #899bbd;
            margin-top: 5px;
        }

        .section-loading.show {
            display: block;
        }

        /* =================================================
           TOAST
        ================================================= */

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
            box-shadow:
                0 10px 35px
                rgba(1, 41, 112, .15);
            z-index: 5000;
            animation: toastSlideIn .3s ease;
        }

        .toast-message.hide {
            animation:
                toastSlideOut .3s ease forwards;
        }

        .toast-success {
            border-left: 4px solid #198754;
        }

        .toast-error {
            border-left: 4px solid #dc3545;
        }

        .toast-icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        .toast-success .toast-icon {
            background: #198754;
            color: #fff;
        }

        .toast-error .toast-icon {
            background: #dc3545;
            color: #fff;
        }

        .toast-text {
            flex: 1;
            line-height: 1.5;
            font-size: 13px;
        }

        .toast-close {
            border: 0;
            background: transparent;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            color: #777;
        }

        .footer {
            margin-top: 30px;
        }

        @keyframes toastSlideIn {

            from {
                opacity: 0;
                transform: translateX(100%);
            }

            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes toastSlideOut {

            from {
                opacity: 1;
                transform: translateX(0);
            }

            to {
                opacity: 0;
                transform: translateX(100%);
            }
        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .student-toolbar {
                align-items: stretch;
            }

            .student-toolbar-left {
                width: 100%;
            }

            .student-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
                min-width: 120px;
            }

            .btn-add-student {
                width: 100%;
                justify-content: center;
            }

            .student-card .card-body {
                padding: 16px;
            }

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
            }
        }

    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>

<body>

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>

    <div
        class="d-flex align-items-center justify-content-between"
    >

        <a
            href="dashboard.php"
            class="logo d-flex align-items-center"
        >

            <img
                src="../img/pita-optimized.png"
                alt="Polytechnic Institute of Tabaco Logo"
                width="60" height="60"
            >

            <span class="d-none d-lg-block">
                PITA - Smart Scheduler
            </span>

        </a>

        <i class="bi bi-list toggle-sidebar-btn"></i>

    </div>

</header>

<?php
include __DIR__ . '/includes/sidebar.php';
?>

<main
    id="main"
    class="main"
>

    <div class="pagetitle">

        <h1>
            Students
        </h1>

        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">
                    <a href="dashboard.php">
                        Home
                    </a>
                </li>

                <li class="breadcrumb-item">
                    People
                </li>

                <li class="breadcrumb-item active">
                    <a href="students.php">
                        Students
                    </a>
                </li>

            </ol>

        </nav>

    </div>


    <?php if ($message !== ''): ?>

        <div
            id="toastMessage"
            class="toast-message <?= $messageType === 'success' ? 'toast-success' : 'toast-error' ?>"
            role="alert"
        >

            <div class="toast-icon">

                <?= $messageType === 'success' ? '✓' : '!' ?>

            </div>

            <div class="toast-text">

                <?= htmlspecialchars($message) ?>

            </div>

            <button
                type="button"
                class="toast-close"
                onclick="closeToast()"
            >

                &times;

            </button>

        </div>

    <?php endif; ?>


    <!-- =================================================
         STATISTICS
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-lg-4 col-md-6">

                <div class="card student-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#eaf2ff;
                                    color:#0d6efd;
                                "
                            >

                                <i class="bi bi-people"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Students
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >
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

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#e9f8f0;
                                    color:#198754;
                                "
                            >

                                <i class="bi bi-check-circle"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Active Students
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >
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

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#f3eaff;
                                    color:#6f42c1;
                                "
                            >

                                <i class="bi bi-mortarboard"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Graduated Students
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6f42c1;
                                    "
                                >
                                    <?= $graduatedStudents ?>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         STUDENT TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card student-card">

                    <div class="card-body">

                        <div class="student-toolbar">

                            <div class="student-toolbar-left">

                                <div class="student-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="studentSearch"
                                        class="form-control"
                                        placeholder="Search students..."
                                    >

                                </div>


                                <select
                                    id="statusFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Status
                                    </option>

                                    <option value="ACTIVE">
                                        Active
                                    </option>

                                    <option value="INACTIVE">
                                        Inactive
                                    </option>

                                    <option value="GRADUATED">
                                        Graduated
                                    </option>

                                    <option value="DROPPED">
                                        Dropped
                                    </option>

                                </select>


                                <select
                                    id="programFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Programs
                                    </option>

                                    <?php foreach ($programs as $program): ?>

                                        <option
                                            value="<?= (int)$program['id'] ?>"
                                        >

                                            <?= htmlspecialchars(
                                                $program['program_code']
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>


                            <button
                                type="button"
                                class="btn btn-primary btn-add-student"
                                id="addStudentBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Student

                            </button>

                        </div>


                        <div class="student-table-wrapper">

                            <table
                                class="table student-table"
                                id="studentTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Student No.
                                        </th>

                                        <th>
                                            Student
                                        </th>

                                        <th>
                                            Email
                                        </th>

                                        <th>
                                            Contact
                                        </th>

                                        <th>
                                            Program
                                        </th>

                                        <th>
                                            Year Level
                                        </th>

                                        <th>
                                            Section
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="studentTableBody">

                                    <?php if (empty($students)): ?>

                                        <tr>

                                            <td
                                                colspan="9"
                                                class="text-center text-muted py-4"
                                            >

                                                No students have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($students as $student): ?>

                                            <?php

                                            $middleInitial = '';

                                            if (
                                                !empty(
                                                    $student['middle_name']
                                                )
                                            ) {

                                                $middleInitial =
                                                    strtoupper(
                                                        substr(
                                                            trim(
                                                                $student['middle_name']
                                                            ),
                                                            0,
                                                            1
                                                        )
                                                    ) . '.';
                                            }

                                            $displayName =
                                                trim(
                                                    $student['first_name'] .
                                                    ' ' .
                                                    $middleInitial .
                                                    ' ' .
                                                    $student['last_name']
                                                );

                                            $programDisplay =
                                                trim(
                                                    ($student['program_code'] ?? '') .
                                                    ' ' .
                                                    ($student['program_name'] ?? '')
                                                );

                                            $yearDisplay =
                                                $student['year_name'] ??
                                                '';

                                            if (
                                                $yearDisplay === '' &&
                                                isset($student['year_number'])
                                            ) {

                                                $yearDisplay =
                                                    'Year ' .
                                                    $student['year_number'];
                                            }

                                            $sectionDisplay =
                                                $student['section_name'] ??
                                                '';

                                            if (
                                                $sectionDisplay === '' &&
                                                !empty($student['section_code'])
                                            ) {

                                                $sectionDisplay =
                                                    $student['section_code'];
                                            }

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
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
                                                        ]
                                                    )
                                                );

                                            switch ($student['status']) {

                                                case 'ACTIVE':
                                                    $statusClass = 'active';
                                                    $statusText = 'Active';
                                                    break;

                                                case 'INACTIVE':
                                                    $statusClass = 'inactive';
                                                    $statusText = 'Inactive';
                                                    break;

                                                case 'GRADUATED':
                                                    $statusClass = 'graduated';
                                                    $statusText = 'Graduated';
                                                    break;

                                                case 'DROPPED':
                                                    $statusClass = 'dropped';
                                                    $statusText = 'Dropped';
                                                    break;

                                                default:
                                                    $statusClass = 'inactive';
                                                    $statusText = $student['status'];
                                                    break;
                                            }

                                            ?>

                                            <tr
                                                data-student-row="1"
                                                data-status="<?= htmlspecialchars($student['status']) ?>"
                                                data-program="<?= (int)($student['program_id'] ?? 0) ?>"
                                                data-search="<?= htmlspecialchars($searchData) ?>"
                                            >

                                                <td>

                                                    <span class="student-number">

                                                        <?= htmlspecialchars(
                                                            $student['student_number']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="student-name">

                                                        <?= htmlspecialchars(
                                                            $displayName
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span class="student-email">

                                                        <?= htmlspecialchars(
                                                            $student['email']
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <?= htmlspecialchars(
                                                        $student['contact_number']
                                                        ?: '—'
                                                    ) ?>

                                                </td>


                                                <td>

                                                    <span class="program-name">

                                                        <?= htmlspecialchars(
                                                            $programDisplay
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="year-level-name">

                                                        <?= htmlspecialchars(
                                                            $yearDisplay
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="section-name">

                                                        <?= htmlspecialchars(
                                                            $sectionDisplay
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span
                                                        class="status-badge <?= $statusClass ?>"
                                                    >

                                                        <span class="status-dot"></span>

                                                        <?= htmlspecialchars(
                                                            $statusText
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="student-actions">

                                                        <button
                                                            type="button"
                                                            class="student-action-btn view"
                                                            title="View"
                                                            onclick='viewStudent(<?= json_encode(
                                                                $student,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-eye"></i>

                                                        </button>


                                                        <button
                                                            type="button"
                                                            class="student-action-btn edit"
                                                            title="Edit"
                                                            onclick='editStudent(<?= json_encode(
                                                                $student,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-pencil"></i>

                                                        </button>


                                                        <button
                                                            type="button"
                                                            class="student-action-btn delete"
                                                            title="Deactivate"
                                                            onclick='deleteStudent(<?= json_encode(
                                                                $student,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-trash"></i>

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

                            <div
                                id="studentPaginationInfo"
                                class="student-pagination-info"
                            ></div>

                            <div
                                id="studentPagination"
                                class="student-pagination"
                            ></div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT STUDENT MODAL
====================================================== -->

<div
    id="studentModalOverlay"
    class="modal-overlay"
>

    <div class="custom-modal">

        <div class="custom-modal-header">

            <div>

                <h5
                    class="custom-modal-title"
                    id="studentModalTitle"
                >
                    Add Student
                </h5>

                <p class="custom-modal-subtitle">
                    Add a student to the scheduling system.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeStudentModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="custom-modal-body">

            <form
                id="studentForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="studentId"
                    name="id"
                    value=""
                >

                <input
                    type="hidden"
                    id="formAction"
                    name="action"
                    value="add"
                >


                <div class="row g-3">

                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="studentNumber"
                        >
                            Student Number
                        </label>

                        <input
                            type="text"
                            id="studentNumber"
                            name="student_number"
                            class="form-control"
                            placeholder="e.g. 2026-0001"
                            maxlength="50"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="email"
                        >
                            Email Address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="student@example.com"
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="firstName"
                        >
                            First Name
                        </label>

                        <input
                            type="text"
                            id="firstName"
                            name="first_name"
                            class="form-control"
                            placeholder="First name"
                            required
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="middleName"
                        >
                            Middle Name
                        </label>

                        <input
                            type="text"
                            id="middleName"
                            name="middle_name"
                            class="form-control"
                            placeholder="Middle name"
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="lastName"
                        >
                            Last Name
                        </label>

                        <input
                            type="text"
                            id="lastName"
                            name="last_name"
                            class="form-control"
                            placeholder="Last name"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="contactNumber"
                        >
                            Contact Number
                        </label>

                        <div class="contact-number-wrapper">

                            <span class="contact-prefix">
                                09
                            </span>

                            <input
                                type="text"
                                id="contactNumber"
                                name="contact_number"
                                class="form-control contact-number-input"
                                placeholder="XXXXXXXXX"
                                maxlength="9"
                                inputmode="numeric"
                                autocomplete="tel"
                            >

                        </div>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="programId"
                        >
                            Program
                        </label>

                        <select
                            id="programId"
                            name="program_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Program
                            </option>

                            <?php foreach ($programs as $program): ?>

                                <option
                                    value="<?= (int)$program['id'] ?>"
                                >

                                    <?= htmlspecialchars(
                                        $program['program_code'] .
                                        ' - ' .
                                        $program['program_name']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="yearLevelId"
                        >
                            Year Level
                        </label>

                        <select
                            id="yearLevelId"
                            name="year_level_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select Year Level
                            </option>

                            <?php foreach ($yearLevels as $yearLevel): ?>

                                <option
                                    value="<?= (int)$yearLevel['id'] ?>"
                                >

                                    <?= htmlspecialchars(
                                        $yearLevel['year_name']
                                        ?: 'Year ' .
                                        $yearLevel['year_number']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="sectionId"
                        >
                            Section / Block
                        </label>

                        <select
                            id="sectionId"
                            name="section_id"
                            class="form-select"
                            disabled
                        >

                            <option value="">
                                Select Program and Year Level first
                            </option>

                        </select>

                        <div
                            id="sectionLoading"
                            class="section-loading"
                        >
                            Loading sections...
                        </div>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="studentStatus"
                        >
                            Status
                        </label>

                        <select
                            id="studentStatus"
                            name="status"
                            class="form-select"
                            required
                        >

                            <option value="ACTIVE">
                                Active
                            </option>

                            <option value="INACTIVE">
                                Inactive
                            </option>

                            <option value="GRADUATED">
                                Graduated
                            </option>

                            <option value="DROPPED">
                                Dropped
                            </option>

                        </select>

                    </div>

                </div>

            </form>

        </div>


        <div class="custom-modal-footer">

            <button
                type="button"
                class="btn btn-light"
                id="cancelStudentModal"
            >
                Cancel
            </button>

            <button
                type="submit"
                form="studentForm"
                class="btn btn-primary"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Student

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW STUDENT MODAL
====================================================== -->

<div
    id="viewStudentModalOverlay"
    class="modal-overlay"
>

    <div class="custom-modal">

        <div class="custom-modal-header">

            <div>

                <h5 class="custom-modal-title">
                    Student Details
                </h5>

                <p class="custom-modal-subtitle">
                    Student information
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewStudentModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="custom-modal-body">

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">
                        Student Number
                    </label>

                    <div
                        class="view-value"
                        id="viewStudentNumber"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        class="view-value"
                        id="viewStatus"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        First Name
                    </label>

                    <div
                        class="view-value"
                        id="viewFirstName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Middle Name
                    </label>

                    <div
                        class="view-value"
                        id="viewMiddleName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Last Name
                    </label>

                    <div
                        class="view-value"
                        id="viewLastName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Email
                    </label>

                    <div
                        class="view-value"
                        id="viewEmail"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Contact Number
                    </label>

                    <div
                        class="view-value"
                        id="viewContact"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Program
                    </label>

                    <div
                        class="view-value"
                        id="viewProgram"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Year Level
                    </label>

                    <div
                        class="view-value"
                        id="viewYearLevel"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Section / Block
                    </label>

                    <div
                        class="view-value"
                        id="viewSection"
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="custom-modal-footer">

            <button
                type="button"
                class="btn btn-primary"
                id="closeViewStudentModalButton"
            >
                Close
            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     DEACTIVATE STUDENT MODAL
====================================================== -->

<div
    id="deleteStudentModalOverlay"
    class="modal-overlay"
>

    <div
        class="custom-modal"
        style="max-width:480px;"
    >

        <div class="custom-modal-header">

            <div>

                <h5 class="custom-modal-title">
                    Deactivate Student
                </h5>

                <p class="custom-modal-subtitle">
                    Confirm student deactivation.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeDeleteStudentModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="custom-modal-body">

            <div class="text-center">

                <div
                    class="rounded-circle d-flex align-items-center justify-content-center mx-auto mb-3"
                    style="
                        width:55px;
                        height:55px;
                        background:#ffe9e9;
                        color:#dc3545;
                        font-size:24px;
                    "
                >

                    <i class="bi bi-exclamation-triangle"></i>

                </div>

                <h5
                    style="
                        color:#012970;
                        font-weight:700;
                    "
                >
                    Deactivate this student?
                </h5>

                <p
                    class="text-muted"
                    style="font-size:13px;"
                >

                    <strong id="deleteStudentName">
                        —
                    </strong>

                    will be marked as inactive.

                </p>

            </div>

        </div>


        <div class="custom-modal-footer">

            <button
                type="button"
                class="btn btn-light"
                id="cancelDeleteStudentModal"
            >
                Cancel
            </button>

            <button
                type="button"
                class="btn btn-danger"
                id="confirmDeleteStudentBtn"
            >

                <i class="bi bi-trash me-1"></i>

                Deactivate

            </button>

        </div>

    </div>

</div>


<footer
    id="footer"
    class="footer"
>

    <div class="copyright">

        <strong>

            <span>
                Smart Class Scheduling and
                Conflict Detection System
            </span>

        </strong>

    </div>

    <div class="credits">
        Polytechnic Institute of Tabaco
    </div>

</footer>


<a
    href="#"
    class="back-to-top d-flex align-items-center justify-content-center"
>

    <i class="bi bi-arrow-up-short"></i>

</a>


<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../js/main.min.js"></script>


<script>

// =====================================================
// SERVER DATA
// =====================================================

const allSections =
    <?= $sectionsJson ?: '[]' ?>;

const studentsData =
    <?= $studentsJson ?: '[]' ?>;


// =====================================================
// ELEMENTS
// =====================================================

const studentModalOverlay =
    document.getElementById(
        "studentModalOverlay"
    );

const studentForm =
    document.getElementById(
        "studentForm"
    );

const studentModalTitle =
    document.getElementById(
        "studentModalTitle"
    );

const addStudentButton =
    document.getElementById(
        "addStudentBtn"
    );

const closeStudentButton =
    document.getElementById(
        "closeStudentModal"
    );

const cancelStudentButton =
    document.getElementById(
        "cancelStudentModal"
    );

const studentTableBody =
    document.getElementById(
        "studentTableBody"
    );

const studentSearch =
    document.getElementById(
        "studentSearch"
    );

const statusFilter =
    document.getElementById(
        "statusFilter"
    );

const programFilter =
    document.getElementById(
        "programFilter"
    );

const studentPagination =
    document.getElementById(
        "studentPagination"
    );

const studentPaginationInfo =
    document.getElementById(
        "studentPaginationInfo"
    );

const contactNumberInput =
    document.getElementById(
        "contactNumber"
    );

const programIdInput =
    document.getElementById(
        "programId"
    );

const yearLevelIdInput =
    document.getElementById(
        "yearLevelId"
    );

const sectionIdInput =
    document.getElementById(
        "sectionId"
    );

const sectionLoading =
    document.getElementById(
        "sectionLoading"
    );


// =====================================================
// CONSTANTS
// =====================================================

const ROWS_PER_PAGE = 10;

let currentStudentPage = 1;

let studentToDelete = null;


// =====================================================
// VIEW MODAL
// =====================================================

const viewStudentOverlay =
    document.getElementById(
        "viewStudentModalOverlay"
    );

const closeViewStudentButton =
    document.getElementById(
        "closeViewStudentModal"
    );

const closeViewStudentButtonBottom =
    document.getElementById(
        "closeViewStudentModalButton"
    );


// =====================================================
// DELETE MODAL
// =====================================================

const deleteStudentOverlay =
    document.getElementById(
        "deleteStudentModalOverlay"
    );

const closeDeleteStudentButton =
    document.getElementById(
        "closeDeleteStudentModal"
    );

const cancelDeleteStudentButton =
    document.getElementById(
        "cancelDeleteStudentModal"
    );

const confirmDeleteStudentButton =
    document.getElementById(
        "confirmDeleteStudentBtn"
    );


// =====================================================
// CONTACT NUMBER INPUT
// =====================================================

contactNumberInput.addEventListener(
    "input",
    function () {

        this.value =
            this.value.replace(
                /\D/g,
                ""
            );

        if (this.value.length > 9) {

            this.value =
                this.value.substring(
                    0,
                    9
                );
        }
    }
);


// =====================================================
// FORM VALIDATION
// =====================================================

studentForm.addEventListener(
    "submit",
    function (event) {

        const remainingDigits =
            contactNumberInput.value.trim();

        if (
            remainingDigits !== "" &&
            !/^\d{9}$/.test(
                remainingDigits
            )
        ) {

            event.preventDefault();

            alert(
                "Please enter exactly 9 digits after 09.\n\n" +
                "Example: 09171234567"
            );

            contactNumberInput.focus();

            return;
        }

        if (
            !programIdInput.value
        ) {

            event.preventDefault();

            alert(
                "Please select a program."
            );

            programIdInput.focus();

            return;
        }

        if (
            !yearLevelIdInput.value
        ) {

            event.preventDefault();

            alert(
                "Please select a year level."
            );

            yearLevelIdInput.focus();

            return;
        }

    }
);


// =====================================================
// TOAST
// =====================================================

function closeToast() {

    const toast =
        document.getElementById(
            "toastMessage"
        );

    if (!toast) {
        return;
    }

    toast.classList.add("hide");

    setTimeout(
        function () {

            if (toast) {
                toast.remove();
            }

        },
        300
    );
}

const toast =
    document.getElementById(
        "toastMessage"
    );

if (toast) {

    setTimeout(
        function () {

            closeToast();

        },
        4000
    );
}


// =====================================================
// LOAD SECTIONS
// =====================================================

function loadSections(
    programId,
    yearLevelId,
    selectedSectionId = ""
) {

    sectionIdInput.innerHTML = "";

    sectionIdInput.disabled = true;

    sectionLoading.classList.remove(
        "show"
    );

    if (
        !programId ||
        !yearLevelId
    ) {

        const option =
            document.createElement(
                "option"
            );

        option.value = "";

        option.textContent =
            "Select Program and Year Level first";

        sectionIdInput.appendChild(
            option
        );

        return;
    }

    const matchingSections =
        allSections.filter(
            function (section) {

                return (
                    String(
                        section.program_id
                    ) ===
                    String(programId)

                    &&

                    String(
                        section.year_level_id
                    ) ===
                    String(yearLevelId)
                );

            }
        );

    sectionIdInput.innerHTML = "";

    const defaultOption =
        document.createElement(
            "option"
        );

    defaultOption.value = "";

    defaultOption.textContent =
        matchingSections.length > 0
            ? "Select Section / Block"
            : "No active sections found";

    sectionIdInput.appendChild(
        defaultOption
    );


    matchingSections.forEach(
        function (section) {

            const option =
                document.createElement(
                    "option"
                );

            option.value =
                section.id;

            option.textContent =
                section.section_code ||
                section.section_name ||
                "";

            if (
                selectedSectionId &&
                String(section.id) ===
                String(selectedSectionId)
            ) {

                option.selected =
                    true;
            }

            sectionIdInput.appendChild(
                option
            );

        }
    );

    sectionIdInput.disabled =
        matchingSections.length === 0;
}


// =====================================================
// PROGRAM/YEAR LEVEL CHANGE
// =====================================================

programIdInput.addEventListener(
    "change",
    function () {

        loadSections(
            programIdInput.value,
            yearLevelIdInput.value
        );

    }
);

yearLevelIdInput.addEventListener(
    "change",
    function () {

        loadSections(
            programIdInput.value,
            yearLevelIdInput.value
        );

    }
);


// =====================================================
// STUDENT NAME
// =====================================================

function getStudentName(student) {

    const middle =
        student.middle_name
            ? student.middle_name.trim()
            : "";

    const middleInitial =
        middle !== ""
            ? middle.charAt(0).toUpperCase() + "."
            : "";

    return (
        student.first_name +
        " " +
        middleInitial +
        " " +
        student.last_name
    )
        .replace(
            /\s+/g,
            " "
        )
        .trim();
}


// =====================================================
// PROGRAM DISPLAY
// =====================================================

function getStudentProgram(student) {

    const code =
        student.program_code ||
        "";

    const name =
        student.program_name ||
        "";

    if (code && name) {
        return code + " - " + name;
    }

    return code || name || "—";
}


// =====================================================
// YEAR DISPLAY
// =====================================================

function getStudentYear(student) {

    if (
        student.year_name
    ) {

        return student.year_name;
    }

    if (
        student.year_number !==
        null &&
        student.year_number !==
        undefined
    ) {

        return (
            "Year " +
            student.year_number
        );
    }

    return "—";
}


// =====================================================
// SECTION DISPLAY
// =====================================================

function getStudentSection(student) {

    const name =
        student.section_name ||
        "";

    const code =
        student.section_code ||
        "";

    if (
        name &&
        code &&
        name !== code
    ) {

        return (
            name +
            " (" +
            code +
            ")"
        );
    }

    return (
        name ||
        code ||
        "—"
    );
}


// =====================================================
// VIEW STUDENT
// =====================================================

function viewStudent(student) {

    document.getElementById(
        "viewStudentNumber"
    ).textContent =
        student.student_number ||
        "—";

    document.getElementById(
        "viewFirstName"
    ).textContent =
        student.first_name ||
        "—";

    document.getElementById(
        "viewMiddleName"
    ).textContent =
        student.middle_name ||
        "—";

    document.getElementById(
        "viewLastName"
    ).textContent =
        student.last_name ||
        "—";

    document.getElementById(
        "viewEmail"
    ).textContent =
        student.email ||
        "—";

    document.getElementById(
        "viewContact"
    ).textContent =
        student.contact_number ||
        "—";

    document.getElementById(
        "viewProgram"
    ).textContent =
        getStudentProgram(
            student
        );

    document.getElementById(
        "viewYearLevel"
    ).textContent =
        getStudentYear(
            student
        );

    document.getElementById(
        "viewSection"
    ).textContent =
        getStudentSection(
            student
        );

    document.getElementById(
        "viewStatus"
    ).textContent =
        student.status ||
        "—";

    viewStudentOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE VIEW MODAL
// =====================================================

function closeViewStudentModal() {

    viewStudentOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow = "";
}

closeViewStudentButton.addEventListener(
    "click",
    closeViewStudentModal
);

closeViewStudentButtonBottom.addEventListener(
    "click",
    closeViewStudentModal
);


// =====================================================
// EDIT STUDENT
// =====================================================

function editStudent(student) {

    document.getElementById(
        "studentId"
    ).value =
        student.id || "";

    document.getElementById(
        "formAction"
    ).value =
        "edit";

    document.getElementById(
        "studentNumber"
    ).value =
        student.student_number || "";

    document.getElementById(
        "firstName"
    ).value =
        student.first_name || "";

    document.getElementById(
        "middleName"
    ).value =
        student.middle_name || "";

    document.getElementById(
        "lastName"
    ).value =
        student.last_name || "";

    document.getElementById(
        "email"
    ).value =
        student.email || "";


    // ---------------------------------------------
    // CONTACT NUMBER
    // ---------------------------------------------

    let existingContact =
        student.contact_number ||
        "";

    existingContact =
        String(
            existingContact
        ).trim();

    if (
        existingContact.startsWith("09") &&
        existingContact.length === 11
    ) {

        existingContact =
            existingContact.substring(
                2
            );

    } else {

        existingContact =
            existingContact.replace(
                /\D/g,
                ""
            );

        if (
            existingContact.startsWith(
                "09"
            )
        ) {

            existingContact =
                existingContact.substring(
                    2
                );
        }

        existingContact =
            existingContact.substring(
                0,
                9
            );
    }

    contactNumberInput.value =
        existingContact;


    // ---------------------------------------------
    // PROGRAM
    // ---------------------------------------------

    programIdInput.value =
        student.program_id ||
        "";


    // ---------------------------------------------
    // YEAR LEVEL
    // ---------------------------------------------

    yearLevelIdInput.value =
        student.year_level_id ||
        "";


    // ---------------------------------------------
    // SECTION
    // ---------------------------------------------

    loadSections(
        student.program_id || "",
        student.year_level_id || "",
        student.section_id || ""
    );


    // ---------------------------------------------
    // STATUS
    // ---------------------------------------------

    document.getElementById(
        "studentStatus"
    ).value =
        student.status ||
        "ACTIVE";


    studentModalTitle.textContent =
        "Edit Student";

    studentModalOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}


// =====================================================
// ADD STUDENT
// =====================================================

addStudentButton.addEventListener(
    "click",
    function () {

        studentForm.reset();

        document.getElementById(
            "studentId"
        ).value = "";

        document.getElementById(
            "formAction"
        ).value =
            "add";

        document.getElementById(
            "studentStatus"
        ).value =
            "ACTIVE";

        contactNumberInput.value =
            "";

        sectionIdInput.innerHTML = "";

        const option =
            document.createElement(
                "option"
            );

        option.value = "";

        option.textContent =
            "Select Program and Year Level first";

        sectionIdInput.appendChild(
            option
        );

        sectionIdInput.disabled =
            true;

        studentModalTitle.textContent =
            "Add Student";

        studentModalOverlay.classList.add(
            "show"
        );

        document.body.style.overflow =
            "hidden";
    }
);


// =====================================================
// CLOSE STUDENT MODAL
// =====================================================

function closeStudentModal() {

    studentModalOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

    studentForm.reset();

    document.getElementById(
        "studentId"
    ).value =
        "";

    document.getElementById(
        "formAction"
    ).value =
        "add";

    document.getElementById(
        "studentStatus"
    ).value =
        "ACTIVE";

    contactNumberInput.value =
        "";

    sectionIdInput.innerHTML =
        "";

    const option =
        document.createElement(
            "option"
        );

    option.value = "";

    option.textContent =
        "Select Program and Year Level first";

    sectionIdInput.appendChild(
        option
    );

    sectionIdInput.disabled =
        true;

    studentModalTitle.textContent =
        "Add Student";
}

closeStudentButton.addEventListener(
    "click",
    closeStudentModal
);

cancelStudentButton.addEventListener(
    "click",
    closeStudentModal
);


// =====================================================
// MODAL BACKDROP CLICKS
// =====================================================

studentModalOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            studentModalOverlay
        ) {

            closeStudentModal();
        }

    }
);


viewStudentOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            viewStudentOverlay
        ) {

            closeViewStudentModal();
        }

    }
);


// =====================================================
// DELETE / DEACTIVATE STUDENT
// =====================================================

function deleteStudent(student) {

    studentToDelete =
        student;

    document.getElementById(
        "deleteStudentName"
    ).textContent =
        getStudentName(
            student
        );

    deleteStudentOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE DELETE MODAL
// =====================================================

function closeDeleteStudentModal() {

    deleteStudentOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

    studentToDelete =
        null;
}

closeDeleteStudentButton.addEventListener(
    "click",
    closeDeleteStudentModal
);

cancelDeleteStudentButton.addEventListener(
    "click",
    closeDeleteStudentModal
);


deleteStudentOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            deleteStudentOverlay
        ) {

            closeDeleteStudentModal();
        }

    }
);


// =====================================================
// CONFIRM DEACTIVATION
// =====================================================

confirmDeleteStudentButton.addEventListener(
    "click",
    function () {

        if (!studentToDelete) {
            return;
        }

        const form =
            document.createElement(
                "form"
            );

        form.method =
            "POST";

        form.action =
            "";


        const actionInput =
            document.createElement(
                "input"
            );

        actionInput.type =
            "hidden";

        actionInput.name =
            "action";

        actionInput.value =
            "delete";


        const idInput =
            document.createElement(
                "input"
            );

        idInput.type =
            "hidden";

        idInput.name =
            "id";

        idInput.value =
            studentToDelete.id;


        form.appendChild(
            actionInput
        );

        form.appendChild(
            idInput
        );

        document.body.appendChild(
            form
        );

        form.submit();
    }
);


// =====================================================
// TABLE ROWS
// =====================================================

function getStudentRows() {

    return Array.from(
        studentTableBody.querySelectorAll(
            'tr[data-student-row="1"]'
        )
    );
}


// =====================================================
// FILTERED ROWS
// =====================================================

function getFilteredStudentRows() {

    const searchValue =
        (
            studentSearch.value ||
            ""
        )
        .toLowerCase()
        .trim();

    const selectedStatus =
        statusFilter.value;

    const selectedProgram =
        programFilter.value;

    return getStudentRows().filter(
        function (row) {

            const searchData =
                (
                    row.dataset.search ||
                    ""
                )
                .toLowerCase()
                .trim();

            const rowStatus =
                row.dataset.status ||
                "";

            const rowProgram =
                row.dataset.program ||
                "";

            const matchesSearch =
                searchValue === "" ||
                searchData.includes(
                    searchValue
                );

            const matchesStatus =
                selectedStatus === "ALL" ||
                rowStatus ===
                selectedStatus;

            const matchesProgram =
                selectedProgram === "ALL" ||
                rowProgram ===
                selectedProgram;

            return (
                matchesSearch &&
                matchesStatus &&
                matchesProgram
            );
        }
    );
}


// =====================================================
// PAGINATION BUTTON
// =====================================================

function createStudentPageButton(
    label,
    page,
    disabled = false,
    active = false,
    title = ""
) {

    const button =
        document.createElement(
            "button"
        );

    button.type =
        "button";

    button.className =
        "student-page-btn";

    if (active) {

        button.classList.add(
            "active"
        );
    }

    button.textContent =
        label;

    if (title) {

        button.title =
            title;
    }

    button.disabled =
        disabled;

    if (
        !disabled &&
        !active
    ) {

        button.addEventListener(
            "click",
            function () {

                currentStudentPage =
                    page;

                renderStudents();
            }
        );
    }

    return button;
}


// =====================================================
// PAGINATION ELLIPSIS
// =====================================================

function addStudentEllipsis(
    container
) {

    const span =
        document.createElement(
            "span"
        );

    span.className =
        "student-page-ellipsis";

    span.textContent =
        "...";

    container.appendChild(
        span
    );
}


// =====================================================
// RENDER PAGINATION
// =====================================================

function renderStudentPagination(
    totalRows,
    totalPages,
    startIndex,
    endIndex
) {

    studentPagination.innerHTML =
        "";

    if (
        totalRows === 0
    ) {

        studentPaginationInfo.textContent =
            "";

        return;
    }

    studentPaginationInfo.textContent =
        "Showing " +
        (startIndex + 1) +
        " to " +
        endIndex +
        " of " +
        totalRows +
        " students";

    if (
        totalPages <= 1
    ) {

        return;
    }


    // PREVIOUS

    studentPagination.appendChild(
        createStudentPageButton(
            "‹",
            currentStudentPage - 1,
            currentStudentPage === 1,
            false,
            "Previous"
        )
    );


    // PAGE NUMBERS

    const pages = [];

    if (
        totalPages <= 7
    ) {

        for (
            let i = 1;
            i <= totalPages;
            i++
        ) {

            pages.push(i);
        }

    } else {

        pages.push(1);

        if (
            currentStudentPage > 4
        ) {

            pages.push("...");
        }

        const start =
            Math.max(
                2,
                currentStudentPage - 1
            );

        const end =
            Math.min(
                totalPages - 1,
                currentStudentPage + 1
            );

        for (
            let i = start;
            i <= end;
            i++
        ) {

            pages.push(i);
        }

        if (
            currentStudentPage <
            totalPages - 3
        ) {

            pages.push("...");
        }

        pages.push(
            totalPages
        );
    }


    pages.forEach(
        function (page) {

            if (
                page === "..."
            ) {

                addStudentEllipsis(
                    studentPagination
                );

            } else {

                studentPagination.appendChild(
                    createStudentPageButton(
                        page,
                        page,
                        false,
                        page ===
                        currentStudentPage
                    )
                );
            }

        }
    );


    // NEXT

    studentPagination.appendChild(
        createStudentPageButton(
            "›",
            currentStudentPage + 1,
            currentStudentPage ===
                totalPages,
            false,
            "Next"
        )
    );
}


// =====================================================
// RENDER STUDENTS
// =====================================================

function renderStudents() {

    const allRows =
        getStudentRows();

    const filteredRows =
        getFilteredStudentRows();

    const totalRows =
        filteredRows.length;

    const totalPages =
        Math.max(
            1,
            Math.ceil(
                totalRows /
                ROWS_PER_PAGE
            )
        );

    if (
        currentStudentPage >
        totalPages
    ) {

        currentStudentPage =
            totalPages;
    }


    allRows.forEach(
        function (row) {

            row.style.display =
                "none";
        }
    );


    const startIndex =
        (
            currentStudentPage - 1
        ) *
        ROWS_PER_PAGE;

    const endIndex =
        Math.min(
            startIndex +
            ROWS_PER_PAGE,
            totalRows
        );


    filteredRows
        .slice(
            startIndex,
            endIndex
        )
        .forEach(
            function (row) {

                row.style.display =
                    "";
            }
        );


    renderStudentPagination(
        totalRows,
        totalPages,
        startIndex,
        endIndex
    );
}


// =====================================================
// SEARCH
// =====================================================

studentSearch.addEventListener(
    "input",
    function () {

        currentStudentPage =
            1;

        renderStudents();
    }
);


// =====================================================
// STATUS FILTER
// =====================================================

statusFilter.addEventListener(
    "change",
    function () {

        currentStudentPage =
            1;

        renderStudents();
    }
);


// =====================================================
// PROGRAM FILTER
// =====================================================

programFilter.addEventListener(
    "change",
    function () {

        currentStudentPage =
            1;

        renderStudents();
    }
);


// =====================================================
// ESCAPE KEY
// =====================================================

document.addEventListener(
    "keydown",
    function (event) {

        if (
            event.key !==
            "Escape"
        ) {

            return;
        }


        if (
            studentModalOverlay.classList.contains(
                "show"
            )
        ) {

            closeStudentModal();

            return;
        }


        if (
            viewStudentOverlay.classList.contains(
                "show"
            )
        ) {

            closeViewStudentModal();

            return;
        }


        if (
            deleteStudentOverlay.classList.contains(
                "show"
            )
        ) {

            closeDeleteStudentModal();
        }

    }
);


// =====================================================
// INITIAL RENDER
// =====================================================

renderStudents();

</script>

</body>

</html>
