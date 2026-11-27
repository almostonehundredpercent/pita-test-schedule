
<?php

session_start();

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
require_once __DIR__ . '/schedule_conflict_helper.php';

$canSetAvailability = in_array($role, ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true);
$teachingDays = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

if (isset($_SESSION['instructor_flash_message'])) {

    $message =
        $_SESSION['instructor_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['instructor_flash_message']['type'] ?? 'success';

    unset($_SESSION['instructor_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setInstructorFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['instructor_flash_message'] = [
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
        // ADD INSTRUCTOR
        // =================================================

        if ($action === 'add') {

            $employeeNumber = trim(
                $_POST['employee_number'] ?? ''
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

    
            $contactNumber = trim(
                $_POST['contact_number'] ?? ''
            );

            $department = trim(
                $_POST['department'] ?? ''
            );

            $employmentStatus = strtoupper(
                trim(
                    $_POST['employment_status'] ?? 'FULL_TIME'
                )
            );

            $status = strtoupper(
                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )
            );


            if (
                $firstNameInput === '' ||
                $lastNameInput === ''
            ) {

                throw new Exception(
                    'Please enter the instructor first name and last name.'
                );
            }

            if (
                !in_array(
                    $employmentStatus,
                    [
                        'FULL_TIME',
                        'PART_TIME',
                        'CONTRACTUAL'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid employment status.'
                );
            }

            if (
                !in_array(
                    $status,
                    [
                        'ACTIVE',
                        'INACTIVE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid instructor status.'
                );
            }

            if (
                $email !== '' &&
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {

                throw new Exception(
                    'Please enter a valid email address.'
                );
            }

            if ($contactNumber !== '') {

                if (!preg_match('/^\d{9}$/', $contactNumber)) {

                    throw new Exception(
                        'Contact number must contain exactly 9 digits after 09.'
                    );
                }

                // Add fixed Philippine mobile prefix.
                $contactNumber = '09' . $contactNumber;
            }

   
            if ($employeeNumber !== '') {

                $check = $pdo->prepare(
                    "SELECT id
                     FROM instructors
                     WHERE employee_number = ?
                     LIMIT 1"
                );

                $check->execute([
                    $employeeNumber
                ]);

                if ($check->fetch()) {

                    throw new Exception(
                        'Employee Number already exists.'
                    );
                }
            }


            $periods = [];
            if ($canSetAvailability && $status === 'ACTIVE') {
                $subjectId = filter_input(INPUT_POST, 'availability_subject_id', FILTER_VALIDATE_INT);
                $yearId = filter_input(INPUT_POST, 'availability_year_id', FILTER_VALIDATE_INT);
                $semesterId = filter_input(INPUT_POST, 'availability_semester_id', FILTER_VALIDATE_INT);
                $selectedDays = $_POST['availability_days'] ?? [];
                $hours = $_POST['availability_hours'] ?? [];
                if (!$subjectId || !$yearId || !$semesterId ||
                    !is_array($selectedDays) || !$selectedDays || !is_array($hours)) {
                    throw new RuntimeException('Choose a subject, academic year, semester, and at least one teaching day.');
                }

                foreach ($selectedDays as $day) {
                    if (!in_array($day, $teachingDays, true) || isset($periods[$day])) {
                        throw new RuntimeException('Choose teaching days from Monday through Saturday.');
                    }
                    $start = $hours[$day]['start'] ?? '';
                    $end = $hours[$day]['end'] ?? '';
                    $timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
                    if (!is_string($start) || !is_string($end) ||
                        !preg_match($timePattern, $start) || !preg_match($timePattern, $end) || $start >= $end) {
                        throw new RuntimeException('Enter a start and later end time for ' . ucfirst(strtolower($day)) . '.');
                    }
                    $periods[$day] = [$start, $end];
                }

                $checkSelection = $pdo->prepare("
                    SELECT EXISTS(SELECT 1 FROM subjects WHERE id = ? AND status = 'ACTIVE')
                        AND EXISTS(SELECT 1 FROM academic_years WHERE id = ?)
                        AND EXISTS(SELECT 1 FROM semesters WHERE id = ?)
                ");
                $checkSelection->execute([$subjectId, $yearId, $semesterId]);
                if (!(int)$checkSelection->fetchColumn()) {
                    throw new RuntimeException('Select an active subject and an existing academic year and semester.');
                }

                upgradeInstructorAvailability($pdo);
                $pdo->beginTransaction();
            }

            $stmt = $pdo->prepare(
                "INSERT INTO instructors
                (
                    employee_number,
                    first_name,
                    middle_name,
                    last_name,
                    email,
                    contact_number,
                    department,
                    employment_status,
                    status
                )
                VALUES
                (
                    :employee_number,
                    :first_name,
                    :middle_name,
                    :last_name,
                    :email,
                    :contact_number,
                    :department,
                    :employment_status,
                    :status
                )"
            );

            $stmt->execute([

                ':employee_number' =>
                    $employeeNumber !== ''
                        ? $employeeNumber
                        : null,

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
                    $contactNumber !== ''
                        ? $contactNumber
                        : null,

                ':department' =>
                    $department !== ''
                        ? $department
                        : null,

                ':employment_status' =>
                    $employmentStatus,

                ':status' =>
                    $status
            ]);

            if ($periods) {
                $newInstructorId = (int)$pdo->lastInsertId();
                $insertAvailability = $pdo->prepare("
                    INSERT INTO instructor_availability
                        (instructor_id, subject_id, academic_year_id, semester_id, day_of_week, start_time, end_time, availability)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'AVAILABLE')
                ");
                foreach ($periods as $day => [$start, $end]) {
                    $insertAvailability->execute([$newInstructorId, $subjectId, $yearId, $semesterId, $day, $start, $end]);
                }
                $pdo->commit();
            }

            setInstructorFlashMessage(
                $periods ? 'Instructor and semester availability saved.' : 'Instructor successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        elseif ($action === 'edit') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $employeeNumber = trim(
                $_POST['employee_number'] ?? ''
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


            $contactNumber = trim(
                $_POST['contact_number'] ?? ''
            );

            $department = trim(
                $_POST['department'] ?? ''
            );

            $employmentStatus = strtoupper(
                trim(
                    $_POST['employment_status'] ?? 'FULL_TIME'
                )
            );

            $status = strtoupper(
                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid instructor.'
                );
            }

            if (
                $firstNameInput === '' ||
                $lastNameInput === ''
            ) {

                throw new Exception(
                    'Please enter the instructor first name and last name.'
                );
            }

            if (
                !in_array(
                    $employmentStatus,
                    [
                        'FULL_TIME',
                        'PART_TIME',
                        'CONTRACTUAL'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid employment status.'
                );
            }

            if (
                !in_array(
                    $status,
                    [
                        'ACTIVE',
                        'INACTIVE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid instructor status.'
                );
            }

            if (
                $email !== '' &&
                !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) {

                throw new Exception(
                    'Please enter a valid email address.'
                );
            }


            if ($contactNumber !== '') {

                if (!preg_match('/^\d{9}$/', $contactNumber)) {

                    throw new Exception(
                        'Contact number must contain exactly 9 digits after 09.'
                    );
                }

                // Add fixed Philippine mobile prefix.
                $contactNumber = '09' . $contactNumber;
            }


            if ($employeeNumber !== '') {

                $check = $pdo->prepare(
                    "SELECT id
                     FROM instructors
                     WHERE employee_number = ?
                     AND id != ?
                     LIMIT 1"
                );

                $check->execute([
                    $employeeNumber,
                    $id
                ]);

                if ($check->fetch()) {

                    throw new Exception(
                        'Another instructor already uses this Employee Number.'
                    );
                }
            }

            $stmt = $pdo->prepare(
                "UPDATE instructors
                 SET
                    employee_number = :employee_number,
                    first_name = :first_name,
                    middle_name = :middle_name,
                    last_name = :last_name,
                    email = :email,
                    contact_number = :contact_number,
                    department = :department,
                    employment_status = :employment_status,
                    status = :status
                 WHERE id = :id"
            );

            $stmt->execute([

                ':employee_number' =>
                    $employeeNumber !== ''
                        ? $employeeNumber
                        : null,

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
                    $contactNumber !== ''
                        ? $contactNumber
                        : null,

                ':department' =>
                    $department !== ''
                        ? $department
                        : null,

                ':employment_status' =>
                    $employmentStatus,

                ':status' =>
                    $status,

                ':id' =>
                    $id
            ]);

            setInstructorFlashMessage(
                'Instructor successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        elseif ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid instructor.'
                );
            }

            $stmt = $pdo->prepare(
                "UPDATE instructors
                 SET status = 'INACTIVE'
                 WHERE id = ?"
            );

            $stmt->execute([
                $id
            ]);

            setInstructorFlashMessage(
                'Instructor has been deactivated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setInstructorFlashMessage(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setInstructorFlashMessage(
            $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;
    }
}


$instructors = [];
$availabilitySubjects = $availabilityYears = $availabilitySemesters = [];
if ($canSetAvailability) {
    $availabilitySubjects = $pdo->query("
        SELECT id, subject_code, subject_name FROM subjects WHERE status = 'ACTIVE' ORDER BY subject_code
    ")->fetchAll();
    $availabilityYears = $pdo->query('SELECT id, academic_year FROM academic_years ORDER BY academic_year DESC')->fetchAll();
    $availabilitySemesters = $pdo->query('SELECT id, semester_name FROM semesters ORDER BY id')->fetchAll();
}

try {

    $stmt = $pdo->query(
        "SELECT
            id,
            user_id,
            employee_number,
            first_name,
            middle_name,
            last_name,
            email,
            contact_number,
            department,
            employment_status,
            status,
            created_at,
            updated_at
         FROM instructors
         ORDER BY last_name ASC, first_name ASC"
    );

    $instructors =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load instructors from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $instructors = [];
}


$totalInstructors = count($instructors);

$activeInstructors = 0;
$inactiveInstructors = 0;

$fullTimeInstructors = 0;

foreach ($instructors as $instructor) {

    if ($instructor['status'] === 'ACTIVE') {
        $activeInstructors++;
    } else {
        $inactiveInstructors++;
    }

    if (
        $instructor['employment_status'] ===
        'FULL_TIME'
    ) {
        $fullTimeInstructors++;
    }
}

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
        Instructors Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Instructor Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <link
        href="../assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="../assets/img/pita.png"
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
        href="../assets/vendor/bootstrap-icons/bootstrap-icons.css"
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
        href="../assets/css/style.css"
        rel="stylesheet"
    >

    <style>
        .teaching-day { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .teaching-day:checked + .btn { background: #0d6efd; border-color: #0d6efd; color: #fff; }
        .teaching-day:focus-visible + .btn { outline: 2px solid #0d6efd; outline-offset: 2px; }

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

        .instructor-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .instructor-card .card-body {
            padding: 24px;
        }

        .instructor-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .instructor-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .instructor-search {
            position: relative;
            min-width: 280px;
        }

        .instructor-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .instructor-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .instructor-search input:focus {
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

        .btn-add-instructor {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-instructor i {
            font-size: 18px;
        }

        .instructor-table-wrapper {
            overflow-x: auto;
        }

        .instructor-table {
            margin-bottom: 0;
            min-width: 1000px;
        }

        .instructor-table thead th {
            background: #f8faff;
            color: #495057;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            border-bottom: 1px solid #edf1f6;
            white-space: nowrap;
        }

        .instructor-table tbody td {
            vertical-align: middle;
            font-size: 13px;
            color: #495057;
        }

        .employee-number {
            font-weight: 700;
            color: #012970;
        }

        .instructor-name {
            font-weight: 700;
            color: #012970;
        }

        .instructor-email {
            font-size: 12px;
            color: #899bbd;
        }

        .department-name {
            color: #495057;
            font-weight: 600;
        }

        .employment-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #f3eaff;
            color: #6f42c1;
            font-size: 10px;
            font-weight: 700;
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

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .instructor-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .instructor-action-btn {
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

        .instructor-action-btn:hover {
            transform: translateY(-1px);
        }

        .instructor-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .instructor-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .instructor-action-btn.delete:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .instructor-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .instructor-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .instructor-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .instructor-page-btn {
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

        .instructor-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .instructor-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .instructor-page-btn:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .instructor-page-ellipsis {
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
            max-width: 700px;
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

            .instructor-toolbar {
                align-items: stretch;
            }

            .instructor-toolbar-left {
                width: 100%;
            }

            .instructor-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .btn-add-instructor {
                width: 100%;
                justify-content: center;
            }

            .instructor-card .card-body {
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
                src="../assets/img/pita.png"
                alt="Polytechnic Institute of Tabaco Logo"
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
            Instructors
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
                    <a href="instructors.php">
                        Instructors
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


    <section class="section">

        <div class="row">

            <div class="col-lg-4 col-md-6">

                <div class="card instructor-card">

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
                                    Total Instructors
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >
                                    <?= $totalInstructors ?>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card instructor-card">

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
                                    Active Instructors
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >
                                    <?= $activeInstructors ?>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card instructor-card">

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

                                <i class="bi bi-person-badge"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Full-Time Instructors
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6f42c1;
                                    "
                                >
                                    <?= $fullTimeInstructors ?>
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

                <div class="card instructor-card">

                    <div class="card-body">

                        <div class="instructor-toolbar">

                            <div class="instructor-toolbar-left">

                                <div class="instructor-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="instructorSearch"
                                        class="form-control"
                                        placeholder="Search instructors..."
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

                                </select>

                                <select
                                    id="employmentFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Employment
                                    </option>

                                    <option value="FULL_TIME">
                                        Full-Time
                                    </option>

                                    <option value="PART_TIME">
                                        Part-Time
                                    </option>

                                    <option value="CONTRACTUAL">
                                        Contractual
                                    </option>

                                </select>

                            </div>


                            <div class="d-flex flex-wrap gap-2">
                                <?php if ($canSetAvailability): ?>
                                    <a href="instructor-availability.php" class="btn btn-outline-primary btn-add-instructor">
                                        Set Instructor Availability
                                    </a>
                                <?php endif; ?>
                                <button type="button" class="btn btn-primary btn-add-instructor" id="addInstructorBtn">
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                    Add Instructor
                                </button>
                            </div>

                        </div>


                        <div class="instructor-table-wrapper">

                            <table
                                class="table instructor-table"
                                id="instructorTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Employee No.
                                        </th>

                                        <th>
                                            Instructor
                                        </th>

                                        <th>
                                            Email
                                        </th>

                                        <th>
                                            Contact
                                        </th>

                                        <th>
                                            Department
                                        </th>

                                        <th>
                                            Employment
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>

                                <tbody id="instructorTableBody">

                                    <?php if (empty($instructors)): ?>

                                        <tr>

                                            <td
                                                colspan="8"
                                                class="text-center text-muted py-4"
                                            >

                                                No instructors have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($instructors as $instructor): ?>

                                            <?php

                                            $middleInitial = '';

                                            if (
                                                !empty(
                                                    $instructor['middle_name']
                                                )
                                            ) {

                                                $middleInitial =
                                                    strtoupper(
                                                        substr(
                                                            trim(
                                                                $instructor['middle_name']
                                                            ),
                                                            0,
                                                            1
                                                        )
                                                    ) . '.';
                                            }

                                            $displayName =
                                                trim(
                                                    $instructor['first_name'] .
                                                    ' ' .
                                                    $middleInitial .
                                                    ' ' .
                                                    $instructor['last_name']
                                                );

                                            $employmentLabel =
                                                str_replace(
                                                    '_',
                                                    ' ',
                                                    $instructor['employment_status']
                                                );

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
                                                            $instructor['employee_number'] ?? '',
                                                            $displayName,
                                                            $instructor['email'] ?? '',
                                                            $instructor['contact_number'] ?? '',
                                                            $instructor['department'] ?? '',
                                                            $employmentLabel
                                                        ]
                                                    )
                                                );

                                            $statusClass =
                                                $instructor['status'] === 'ACTIVE'
                                                    ? 'active'
                                                    : 'inactive';

                                            $statusText =
                                                $instructor['status'] === 'ACTIVE'
                                                    ? 'Active'
                                                    : 'Inactive';

                                            ?>

                                            <tr
                                                data-instructor-row="1"
                                                data-status="<?= htmlspecialchars($instructor['status']) ?>"
                                                data-employment="<?= htmlspecialchars($instructor['employment_status']) ?>"
                                                data-search="<?= htmlspecialchars($searchData) ?>"
                                            >

                                                <td>

                                                    <span class="employee-number">

                                                        <?= htmlspecialchars(
                                                            $instructor['employee_number']
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="instructor-name">

                                                        <?= htmlspecialchars(
                                                            $displayName
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span class="instructor-email">

                                                        <?= htmlspecialchars(
                                                            $instructor['email']
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <?= htmlspecialchars(
                                                        $instructor['contact_number']
                                                        ?: '—'
                                                    ) ?>

                                                </td>


                                                <td>

                                                    <span class="department-name">

                                                        <?= htmlspecialchars(
                                                            $instructor['department']
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="employment-badge">

                                                        <?= htmlspecialchars(
                                                            ucwords(
                                                                str_replace(
                                                                    '_',
                                                                    ' ',
                                                                    $instructor['employment_status']
                                                                )
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span
                                                        class="status-badge <?= $statusClass ?>"
                                                    >

                                                        <span class="status-dot"></span>

                                                        <?= $statusText ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="instructor-actions">

                                                        <?php if ($instructor['status'] === 'ACTIVE' && in_array($role, ['SUPER_ADMIN', 'SCHEDULING_ADMIN'], true)): ?>
                                                            <a class="btn btn-sm btn-outline-primary text-nowrap"
                                                               href="instructor-availability.php?instructor_id=<?= (int)$instructor['id'] ?>">
                                                                Set Availability
                                                            </a>
                                                        <?php endif; ?>

                                                        <button
                                                            type="button"
                                                            class="instructor-action-btn view"
                                                            title="View"
                                                            onclick='viewInstructor(<?= json_encode(
                                                                $instructor,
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
                                                            class="instructor-action-btn edit"
                                                            title="Edit"
                                                            onclick='editInstructor(<?= json_encode(
                                                                $instructor,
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
                                                            class="instructor-action-btn delete"
                                                            title="Deactivate"
                                                            onclick='deleteInstructor(<?= json_encode(
                                                                $instructor,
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


                        <div class="instructor-pagination-wrapper">

                            <div
                                id="instructorPaginationInfo"
                                class="instructor-pagination-info"
                            ></div>

                            <div
                                id="instructorPagination"
                                class="instructor-pagination"
                            ></div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>



<div
    id="instructorModalOverlay"
    class="modal-overlay"
>

    <div class="custom-modal">

        <div class="custom-modal-header">

            <div>

                <h5
                    class="custom-modal-title"
                    id="instructorModalTitle"
                >
                    Add Instructor
                </h5>

                <p class="custom-modal-subtitle">
                    Add an instructor to the scheduling system.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeInstructorModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="custom-modal-body">

            <form
                id="instructorForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="instructorId"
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
                            for="employeeNumber"
                        >
                            Employee Number
                        </label>

                        <input
                            type="text"
                            id="employeeNumber"
                            name="employee_number"
                            class="form-control"
                            placeholder="e.g. EMP-001"
                            maxlength="50"
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="department"
                        >
                            Department
                        </label>

                        <input
                            type="text"
                            id="department"
                            name="department"
                            class="form-control"
                            placeholder="e.g. Information Technology"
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
                            for="email"
                        >
                            Email Address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="instructor@example.com"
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
                            for="employmentStatus"
                        >
                            Employment Status
                        </label>

                        <select
                            id="employmentStatus"
                            name="employment_status"
                            class="form-select"
                            required
                        >

                            <option value="FULL_TIME">
                                Full-Time
                            </option>

                            <option value="PART_TIME">
                                Part-Time
                            </option>

                            <option value="CONTRACTUAL">
                                Contractual
                            </option>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="instructorStatus"
                        >
                            Status
                        </label>

                        <select
                            id="instructorStatus"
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

                        </select>

                    </div>

                </div>

                <?php if ($canSetAvailability): ?>
                    <fieldset id="newInstructorAvailability" class="mt-4" hidden disabled>
                        <legend class="fs-5">Semester Availability</legend>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="newInstructorSubject">Subject</label>
                                <select id="newInstructorSubject" name="availability_subject_id" class="form-select" required>
                                    <option value=""><?= $availabilitySubjects ? 'Choose a subject' : 'No active subjects' ?></option>
                                    <?php foreach ($availabilitySubjects as $subject): ?>
                                        <option value="<?= (int)$subject['id'] ?>">
                                            <?= htmlspecialchars($subject['subject_code'] . ' · ' . $subject['subject_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="newInstructorYear">Academic year</label>
                                <select id="newInstructorYear" name="availability_year_id" class="form-select" required>
                                    <option value="">Choose an academic year</option>
                                    <?php foreach ($availabilityYears as $year): ?>
                                        <option value="<?= (int)$year['id'] ?>"><?= htmlspecialchars($year['academic_year']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="newInstructorSemester">Semester</label>
                                <select id="newInstructorSemester" name="availability_semester_id" class="form-select" required>
                                    <option value="">Choose a semester</option>
                                    <?php foreach ($availabilitySemesters as $semester): ?>
                                        <option value="<?= (int)$semester['id'] ?>"><?= htmlspecialchars(ucwords(strtolower($semester['semester_name']))) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <fieldset id="newInstructorTeachingDays" class="mt-3" hidden disabled>
                            <legend class="fs-6">Teaching days</legend>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($teachingDays as $day): ?>
                                    <input class="teaching-day" id="new-teaching-<?= $day ?>" type="checkbox"
                                           name="availability_days[]" value="<?= $day ?>" aria-controls="new-hours-<?= $day ?>">
                                    <label class="btn btn-sm btn-outline-primary" for="new-teaching-<?= $day ?>"><?= ucfirst(strtolower($day)) ?></label>
                                <?php endforeach; ?>
                            </div>
                            <?php foreach ($teachingDays as $day): ?>
                                <fieldset class="mt-3" id="new-hours-<?= $day ?>" hidden disabled>
                                    <legend class="fs-6"><?= ucfirst(strtolower($day)) ?></legend>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <label class="form-label" for="new-start-<?= $day ?>">Start time</label>
                                            <input class="form-control" type="time" id="new-start-<?= $day ?>"
                                                   name="availability_hours[<?= $day ?>][start]" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="new-end-<?= $day ?>">End time</label>
                                            <input class="form-control" type="time" id="new-end-<?= $day ?>"
                                                   name="availability_hours[<?= $day ?>][end]" required>
                                        </div>
                                    </div>
                                </fieldset>
                            <?php endforeach; ?>
                            <p class="text-danger mt-2 mb-0" id="newInstructorDaysError" role="alert" hidden>Choose at least one teaching day.</p>
                        </fieldset>
                    </fieldset>
                <?php endif; ?>
            </form>

        </div>


        <div class="custom-modal-footer">

            <button
                type="button"
                class="btn btn-light"
                id="cancelInstructorModal"
            >
                Cancel
            </button>

            <button
                type="submit"
                form="instructorForm"
                class="btn btn-primary"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Instructor

            </button>

        </div>

    </div>

</div>




<div
    id="viewInstructorModalOverlay"
    class="modal-overlay"
>

    <div class="custom-modal">

        <div class="custom-modal-header">

            <div>

                <h5 class="custom-modal-title">
                    Instructor Details
                </h5>

                <p class="custom-modal-subtitle">
                    Instructor information
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewInstructorModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="custom-modal-body">

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">
                        Employee Number
                    </label>

                    <div
                        class="view-value"
                        id="viewEmployeeNumber"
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
                        Department
                    </label>

                    <div
                        class="view-value"
                        id="viewDepartment"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Employment Status
                    </label>

                    <div
                        class="view-value"
                        id="viewEmployment"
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
                id="closeViewInstructorModalButton"
            >
                Close
            </button>

        </div>

    </div>

</div>


<div
    id="deleteInstructorModalOverlay"
    class="modal-overlay"
>

    <div
        class="custom-modal"
        style="max-width:480px;"
    >

        <div class="custom-modal-header">

            <div>

                <h5 class="custom-modal-title">
                    Deactivate Instructor
                </h5>

                <p class="custom-modal-subtitle">
                    Confirm instructor deactivation.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeDeleteInstructorModal"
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
                    Deactivate this instructor?
                </h5>

                <p
                    class="text-muted"
                    style="font-size:13px;"
                >

                    <strong id="deleteInstructorName">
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
                id="cancelDeleteInstructorModal"
            >
                Cancel
            </button>

            <button
                type="button"
                class="btn btn-danger"
                id="confirmDeleteInstructorBtn"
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



<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/js/main.js"></script>


<script>



const instructorModalOverlay =
    document.getElementById(
        "instructorModalOverlay"
    );

const instructorForm =
    document.getElementById(
        "instructorForm"
    );

const newInstructorAvailability = document.getElementById('newInstructorAvailability');
const newInstructorDays = document.getElementById('newInstructorTeachingDays');
const newInstructorDaysError = document.getElementById('newInstructorDaysError');
const newTeachingDayButtons = [...instructorForm.querySelectorAll('.teaching-day')];

function refreshNewInstructorAvailability() {
    if (!newInstructorAvailability) return;

    const isActiveAddition = document.getElementById('formAction').value === 'add' &&
        document.getElementById('instructorStatus').value === 'ACTIVE';
    const hasName = document.getElementById('firstName').value.trim() &&
        document.getElementById('lastName').value.trim();
    const showAvailability = Boolean(isActiveAddition && hasName);
    newInstructorAvailability.hidden = !showAvailability;
    newInstructorAvailability.disabled = !showAvailability;

    const hasSubject = Boolean(document.getElementById('newInstructorSubject').value);
    newInstructorDays.hidden = !hasSubject;
    newInstructorDays.disabled = !hasSubject;
    newTeachingDayButtons.forEach((day) => {
        const hours = document.getElementById(day.getAttribute('aria-controls'));
        hours.hidden = !day.checked;
        hours.disabled = !day.checked;
    });
    newInstructorDaysError.hidden = true;
}

instructorForm.addEventListener('input', refreshNewInstructorAvailability);
instructorForm.addEventListener('change', refreshNewInstructorAvailability);
instructorForm.addEventListener('submit', (event) => {
    if (!newInstructorAvailability || newInstructorAvailability.disabled ||
        newTeachingDayButtons.some((day) => day.checked)) {
        return;
    }
    event.preventDefault();
    newInstructorDaysError.hidden = false;
    newTeachingDayButtons[0].focus();
});

const instructorModalTitle =
    document.getElementById(
        "instructorModalTitle"
    );

const addInstructorButton =
    document.getElementById(
        "addInstructorBtn"
    );

const closeInstructorButton =
    document.getElementById(
        "closeInstructorModal"
    );

const cancelInstructorButton =
    document.getElementById(
        "cancelInstructorModal"
    );

const instructorTableBody =
    document.getElementById(
        "instructorTableBody"
    );

const instructorSearch =
    document.getElementById(
        "instructorSearch"
    );

const statusFilter =
    document.getElementById(
        "statusFilter"
    );

const employmentFilter =
    document.getElementById(
        "employmentFilter"
    );

const instructorPagination =
    document.getElementById(
        "instructorPagination"
    );

const instructorPaginationInfo =
    document.getElementById(
        "instructorPaginationInfo"
    );




const contactNumberInput =
    document.getElementById(
        "contactNumber"
    );


const ROWS_PER_PAGE = 10;

let currentInstructorPage = 1;




const viewInstructorOverlay =
    document.getElementById(
        "viewInstructorModalOverlay"
    );

const closeViewInstructorButton =
    document.getElementById(
        "closeViewInstructorModal"
    );

const closeViewInstructorButtonBottom =
    document.getElementById(
        "closeViewInstructorModalButton"
    );




const deleteInstructorOverlay =
    document.getElementById(
        "deleteInstructorModalOverlay"
    );

const closeDeleteInstructorButton =
    document.getElementById(
        "closeDeleteInstructorModal"
    );

const cancelDeleteInstructorButton =
    document.getElementById(
        "cancelDeleteInstructorModal"
    );

const confirmDeleteInstructorButton =
    document.getElementById(
        "confirmDeleteInstructorBtn"
    );

let instructorToDelete = null;


contactNumberInput.addEventListener(
    "input",
    function () {

        // Allow numbers only.
        this.value =
            this.value.replace(
                /\D/g,
                ""
            );

        // Maximum 9 editable digits.
        if (this.value.length > 9) {

            this.value =
                this.value.substring(
                    0,
                    9
                );
        }
    }
);


instructorForm.addEventListener(
    "submit",
    function (event) {

        const remainingDigits =
            contactNumberInput.value.trim();


        if (remainingDigits === "") {
            return;
        }


        if (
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
    }
);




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



function getInstructorName(instructor) {

    const middle =
        instructor.middle_name
            ? instructor.middle_name.trim()
            : "";

    const middleInitial =
        middle !== ""
            ? middle.charAt(0).toUpperCase() + "."
            : "";

    return (
        instructor.first_name +
        " " +
        middleInitial +
        " " +
        instructor.last_name
    )
        .replace(/\s+/g, " ")
        .trim();
}



function viewInstructor(instructor) {

    document.getElementById(
        "viewEmployeeNumber"
    ).textContent =
        instructor.employee_number || "—";

    document.getElementById(
        "viewFirstName"
    ).textContent =
        instructor.first_name || "—";

    document.getElementById(
        "viewMiddleName"
    ).textContent =
        instructor.middle_name || "—";

    document.getElementById(
        "viewLastName"
    ).textContent =
        instructor.last_name || "—";

    document.getElementById(
        "viewEmail"
    ).textContent =
        instructor.email || "—";

    document.getElementById(
        "viewContact"
    ).textContent =
        instructor.contact_number || "—";

    document.getElementById(
        "viewDepartment"
    ).textContent =
        instructor.department || "—";

    document.getElementById(
        "viewEmployment"
    ).textContent =
        instructor.employment_status
            ? instructor.employment_status
                .replace(/_/g, " ")
            : "—";

    document.getElementById(
        "viewStatus"
    ).textContent =
        instructor.status || "—";

    viewInstructorOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}




function closeViewInstructorModal() {

    viewInstructorOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow = "";
}



function editInstructor(instructor) {

    document.getElementById(
        "instructorId"
    ).value =
        instructor.id || "";

    document.getElementById(
        "formAction"
    ).value =
        "edit";

    document.getElementById(
        "employeeNumber"
    ).value =
        instructor.employee_number || "";

    document.getElementById(
        "firstName"
    ).value =
        instructor.first_name || "";

    document.getElementById(
        "middleName"
    ).value =
        instructor.middle_name || "";

    document.getElementById(
        "lastName"
    ).value =
        instructor.last_name || "";

    document.getElementById(
        "email"
    ).value =
        instructor.email || "";


    let existingContact =
        instructor.contact_number || "";

    existingContact =
        String(existingContact).trim();

    if (
        existingContact.startsWith("09") &&
        existingContact.length === 11
    ) {

        existingContact =
            existingContact.substring(2);

    } else {

        existingContact =
            existingContact.replace(
                /\D/g,
                ""
            );

        if (existingContact.startsWith("09")) {

            existingContact =
                existingContact.substring(2);

        }

        existingContact =
            existingContact.substring(
                0,
                9
            );
    }

    document.getElementById(
        "contactNumber"
    ).value =
        existingContact;


    document.getElementById(
        "department"
    ).value =
        instructor.department || "";

    document.getElementById(
        "employmentStatus"
    ).value =
        instructor.employment_status ||
        "FULL_TIME";

    document.getElementById(
        "instructorStatus"
    ).value =
        instructor.status ||
        "ACTIVE";

    instructorModalTitle.textContent =
        "Edit Instructor";

    refreshNewInstructorAvailability();
    instructorModalOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}




addInstructorButton.addEventListener(
    "click",
    function () {

        instructorForm.reset();

        document.getElementById(
            "instructorId"
        ).value = "";

        document.getElementById(
            "formAction"
        ).value = "add";

        document.getElementById(
            "employmentStatus"
        ).value = "FULL_TIME";

        document.getElementById(
            "instructorStatus"
        ).value = "ACTIVE";


        contactNumberInput.value = "";

        instructorModalTitle.textContent =
            "Add Instructor";

        refreshNewInstructorAvailability();
        instructorModalOverlay.classList.add(
            "show"
        );

        document.body.style.overflow =
            "hidden";
    }
);



function closeInstructorModal() {

    instructorModalOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow = "";

    instructorForm.reset();

    document.getElementById(
        "instructorId"
    ).value = "";

    document.getElementById(
        "formAction"
    ).value = "add";

    instructorModalTitle.textContent =
        "Add Instructor";
}

closeInstructorButton.addEventListener(
    "click",
    closeInstructorModal
);

cancelInstructorButton.addEventListener(
    "click",
    closeInstructorModal
);



instructorModalOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            instructorModalOverlay
        ) {

            closeInstructorModal();

        }

    }
);



viewInstructorOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            viewInstructorOverlay
        ) {

            closeViewInstructorModal();

        }

    }
);



closeViewInstructorButton.addEventListener(
    "click",
    closeViewInstructorModal
);

closeViewInstructorButtonBottom.addEventListener(
    "click",
    closeViewInstructorModal
);



function deleteInstructor(instructor) {

    instructorToDelete =
        instructor;

    document.getElementById(
        "deleteInstructorName"
    ).textContent =
        getInstructorName(
            instructor
        );

    deleteInstructorOverlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}


function closeDeleteInstructorModal() {

    deleteInstructorOverlay.classList.remove(
        "show"
    );

    document.body.style.overflow = "";

    instructorToDelete = null;
}

closeDeleteInstructorButton.addEventListener(
    "click",
    closeDeleteInstructorModal
);

cancelDeleteInstructorButton.addEventListener(
    "click",
    closeDeleteInstructorModal
);



deleteInstructorOverlay.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            deleteInstructorOverlay
        ) {

            closeDeleteInstructorModal();

        }

    }
);


confirmDeleteInstructorButton.addEventListener(
    "click",
    function () {

        if (!instructorToDelete) {
            return;
        }

        const form =
            document.createElement(
                "form"
            );

        form.method = "POST";
        form.action = "";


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
            instructorToDelete.id;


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


function getInstructorRows() {

    return Array.from(
        instructorTableBody.querySelectorAll(
            'tr[data-instructor-row="1"]'
        )
    );
}


function getFilteredInstructorRows() {

    const searchValue =
        (
            instructorSearch.value ||
            ""
        )
        .toLowerCase()
        .trim();

    const selectedStatus =
        statusFilter.value;

    const selectedEmployment =
        employmentFilter.value;

    return getInstructorRows().filter(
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

            const rowEmployment =
                row.dataset.employment ||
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

            const matchesEmployment =
                selectedEmployment === "ALL" ||
                rowEmployment ===
                selectedEmployment;

            return (
                matchesSearch &&
                matchesStatus &&
                matchesEmployment
            );

        }
    );
}



function createInstructorPageButton(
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

    button.type = "button";

    button.className =
        "instructor-page-btn";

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

                currentInstructorPage =
                    page;

                renderInstructors();

            }
        );
    }

    return button;
}


function addInstructorEllipsis(
    container
) {

    const span =
        document.createElement(
            "span"
        );

    span.className =
        "instructor-page-ellipsis";

    span.textContent =
        "...";

    container.appendChild(
        span
    );
}



function renderInstructorPagination(
    totalRows,
    totalPages,
    startIndex,
    endIndex
) {

    instructorPagination.innerHTML =
        "";

    if (totalRows === 0) {

        instructorPaginationInfo.textContent =
            "";

        return;
    }

    instructorPaginationInfo.textContent =
        "Showing " +
        (startIndex + 1) +
        " to " +
        endIndex +
        " of " +
        totalRows +
        " instructors";

    if (totalPages <= 1) {
        return;
    }


    // PREVIOUS

    instructorPagination.appendChild(
        createInstructorPageButton(
            "‹",
            currentInstructorPage - 1,
            currentInstructorPage === 1,
            false,
            "Previous"
        )
    );


    // PAGE NUMBERS

    const pages = [];

    if (totalPages <= 7) {

        for (
            let i = 1;
            i <= totalPages;
            i++
        ) {

            pages.push(i);

        }

    } else {

        pages.push(1);

        if (currentInstructorPage > 4) {
            pages.push("...");
        }

        const start =
            Math.max(
                2,
                currentInstructorPage - 1
            );

        const end =
            Math.min(
                totalPages - 1,
                currentInstructorPage + 1
            );

        for (
            let i = start;
            i <= end;
            i++
        ) {

            pages.push(i);

        }

        if (
            currentInstructorPage <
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

            if (page === "...") {

                addInstructorEllipsis(
                    instructorPagination
                );

            } else {

                instructorPagination.appendChild(
                    createInstructorPageButton(
                        page,
                        page,
                        false,
                        page ===
                        currentInstructorPage
                    )
                );

            }

        }
    );


    // NEXT

    instructorPagination.appendChild(
        createInstructorPageButton(
            "›",
            currentInstructorPage + 1,
            currentInstructorPage === totalPages,
            false,
            "Next"
        )
    );
}



function renderInstructors() {

    const allRows =
        getInstructorRows();

    const filteredRows =
        getFilteredInstructorRows();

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
        currentInstructorPage >
        totalPages
    ) {

        currentInstructorPage =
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
            currentInstructorPage - 1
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


    renderInstructorPagination(
        totalRows,
        totalPages,
        startIndex,
        endIndex
    );
}



instructorSearch.addEventListener(
    "input",
    function () {

        currentInstructorPage =
            1;

        renderInstructors();

    }
);

statusFilter.addEventListener(
    "change",
    function () {

        currentInstructorPage =
            1;

        renderInstructors();

    }
);

employmentFilter.addEventListener(
    "change",
    function () {

        currentInstructorPage =
            1;

        renderInstructors();

    }
);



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
            instructorModalOverlay.classList.contains(
                "show"
            )
        ) {

            closeInstructorModal();

            return;
        }

        if (
            viewInstructorOverlay.classList.contains(
                "show"
            )
        ) {

            closeViewInstructorModal();

            return;
        }

        if (
            deleteInstructorOverlay.classList.contains(
                "show"
            )
        ) {

            closeDeleteInstructorModal();

        }

    }
);



renderInstructors();

</script>

</body>

</html>
