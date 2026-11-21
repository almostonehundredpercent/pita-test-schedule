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

if (isset($_SESSION['subject_flash_message'])) {

    $message =
        $_SESSION['subject_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['subject_flash_message']['type'] ?? 'success';

    unset($_SESSION['subject_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setSubjectFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['subject_flash_message'] = [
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
        // ADD SUBJECT
        // =================================================

        if ($action === 'add') {

            $subjectCode =
                strtoupper(
                    trim($_POST['subject_code'] ?? '')
                );

            $subjectName =
                trim($_POST['subject_name'] ?? '');

            $units =
                (float)($_POST['units'] ?? 0);

            $lectureHours =
                (float)($_POST['lecture_hours'] ?? 0);

            $laboratoryHours =
                (float)($_POST['laboratory_hours'] ?? 0);

            $roomType =
                strtoupper(
                    trim($_POST['room_type'] ?? 'REGULAR')
                );

            $description =
                trim($_POST['description'] ?? '');

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($subjectCode === '') {

                throw new Exception(
                    'Please enter the subject code.'
                );
            }

            if ($subjectName === '') {

                throw new Exception(
                    'Please enter the subject name.'
                );
            }

            if ($units < 0) {

                throw new Exception(
                    'Units cannot be negative.'
                );
            }

            if ($lectureHours < 0) {

                throw new Exception(
                    'Lecture hours cannot be negative.'
                );
            }

            if ($laboratoryHours < 0) {

                throw new Exception(
                    'Laboratory hours cannot be negative.'
                );
            }

            $allowedRoomTypes = [
                'REGULAR',
                'LABORATORY',
                'SPECIAL'
            ];

            if (!in_array(
                $roomType,
                $allowedRoomTypes,
                true
            )) {

                throw new Exception(
                    'Invalid room type.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE SUBJECT CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM subjects
                 WHERE LOWER(subject_code) = LOWER(?)
                 LIMIT 1"
            );

            $check->execute([
                $subjectCode
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Subject code already exists.'
                );
            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "INSERT INTO subjects
                (
                    subject_code,
                    subject_name,
                    units,
                    lecture_hours,
                    laboratory_hours,
                    room_type,
                    description,
                    status
                )
                VALUES
                (
                    :subject_code,
                    :subject_name,
                    :units,
                    :lecture_hours,
                    :laboratory_hours,
                    :room_type,
                    :description,
                    'ACTIVE'
                )"
            );

            $stmt->execute([
                ':subject_code' =>
                    $subjectCode,

                ':subject_name' =>
                    $subjectName,

                ':units' =>
                    $units,

                ':lecture_hours' =>
                    $lectureHours,

                ':laboratory_hours' =>
                    $laboratoryHours,

                ':room_type' =>
                    $roomType,

                ':description' =>
                    $description !== ''
                        ? $description
                        : null
            ]);

            setSubjectFlashMessage(
                'Subject successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // EDIT SUBJECT
        // =================================================

        elseif ($action === 'edit') {

            $id =
                intval($_POST['id'] ?? 0);

            $subjectCode =
                strtoupper(
                    trim($_POST['subject_code'] ?? '')
                );

            $subjectName =
                trim($_POST['subject_name'] ?? '');

            $units =
                (float)($_POST['units'] ?? 0);

            $lectureHours =
                (float)($_POST['lecture_hours'] ?? 0);

            $laboratoryHours =
                (float)($_POST['laboratory_hours'] ?? 0);

            $roomType =
                strtoupper(
                    trim($_POST['room_type'] ?? 'REGULAR')
                );

            $description =
                trim($_POST['description'] ?? '');

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid subject.'
                );
            }

            if ($subjectCode === '') {

                throw new Exception(
                    'Please enter the subject code.'
                );
            }

            if ($subjectName === '') {

                throw new Exception(
                    'Please enter the subject name.'
                );
            }

            if ($units < 0) {

                throw new Exception(
                    'Units cannot be negative.'
                );
            }

            if ($lectureHours < 0) {

                throw new Exception(
                    'Lecture hours cannot be negative.'
                );
            }

            if ($laboratoryHours < 0) {

                throw new Exception(
                    'Laboratory hours cannot be negative.'
                );
            }

            $allowedRoomTypes = [
                'REGULAR',
                'LABORATORY',
                'SPECIAL'
            ];

            if (!in_array(
                $roomType,
                $allowedRoomTypes,
                true
            )) {

                throw new Exception(
                    'Invalid room type.'
                );
            }

            // ---------------------------------------------
            // CHECK SUBJECT
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM subjects
                 WHERE id = ?
                 LIMIT 1"
            );

            $check->execute([
                $id
            ]);

            if (!$check->fetch()) {

                throw new Exception(
                    'Subject not found.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM subjects
                 WHERE LOWER(subject_code) = LOWER(?)
                 AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $subjectCode,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another subject already uses this subject code.'
                );
            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE subjects
                 SET
                    subject_code = :subject_code,
                    subject_name = :subject_name,
                    units = :units,
                    lecture_hours = :lecture_hours,
                    laboratory_hours = :laboratory_hours,
                    room_type = :room_type,
                    description = :description
                 WHERE id = :id"
            );

            $stmt->execute([
                ':subject_code' =>
                    $subjectCode,

                ':subject_name' =>
                    $subjectName,

                ':units' =>
                    $units,

                ':lecture_hours' =>
                    $lectureHours,

                ':laboratory_hours' =>
                    $laboratoryHours,

                ':room_type' =>
                    $roomType,

                ':description' =>
                    $description !== ''
                        ? $description
                        : null,

                ':id' =>
                    $id
            ]);

            setSubjectFlashMessage(
                'Subject successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // TOGGLE STATUS
        // =================================================

        elseif ($action === 'toggle_status') {

            $id =
                intval($_POST['id'] ?? 0);

            if ($id <= 0) {

                throw new Exception(
                    'Invalid subject.'
                );
            }

            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    subject_code,
                    subject_name,
                    status
                 FROM subjects
                 WHERE id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $id
            ]);

            $subject =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$subject) {

                throw new Exception(
                    'Subject not found.'
                );
            }

            $currentStatus =
                strtoupper(
                    trim(
                        $subject['status'] ?? ''
                    )
                );

            $newStatus =
                $currentStatus === 'ACTIVE'
                    ? 'INACTIVE'
                    : 'ACTIVE';

            $stmt = $pdo->prepare(
                "UPDATE subjects
                 SET status = ?
                 WHERE id = ?"
            );

            $stmt->execute([
                $newStatus,
                $id
            ]);

            $statusText =
                $newStatus === 'ACTIVE'
                    ? 'activated'
                    : 'deactivated';

            setSubjectFlashMessage(
                'Subject "' .
                $subject['subject_code'] .
                '" has been ' .
                $statusText .
                '.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

    } catch (PDOException $e) {

        setSubjectFlashMessage(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;

    } catch (Exception $e) {

        setSubjectFlashMessage(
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
// FETCH SUBJECTS
// =====================================================

$subjects = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            subject_code,
            subject_name,
            units,
            lecture_hours,
            laboratory_hours,
            room_type,
            description,
            status,
            created_at
         FROM subjects
         ORDER BY subject_code ASC"
    );

    $subjects =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load subjects from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $subjects = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalSubjects =
    count($subjects);

$activeSubjects = 0;
$inactiveSubjects = 0;

foreach ($subjects as $subject) {

    $subjectStatus =
        strtoupper(
            trim(
                $subject['status'] ?? ''
            )
        );

    if ($subjectStatus === 'ACTIVE') {

        $activeSubjects++;

    } else {

        $inactiveSubjects++;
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
        Subjects Management - PITA Smart Scheduler
    </title>

    <link
        href="../img/pita.ico"
        rel="icon"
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
        href="../assets/vendor/quill/quill.snow.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.bubble.css"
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

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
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

        .subject-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .subject-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .subject-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .subject-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .subject-search {
            position: relative;
            min-width: 300px;
        }

        .subject-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .subject-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .subject-search input:focus,
        .subject-filter:focus {
            border-color: #0d6efd;
            box-shadow:
                0 0 0 0.15rem
                rgba(13, 110, 253, 0.10);
        }

        .subject-filter {
            height: 42px;
            min-width: 145px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
            color: #495057;
            background-color: #fff;
            cursor: pointer;
        }

        .btn-add-subject {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .subject-table {
            margin-bottom: 0;
        }

        .subject-table thead th {
            background: #f8faff;
            color: #6c757d;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            border-bottom: 1px solid #e5ebf3;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .subject-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .subject-table tbody tr:hover {
            background: #fafcff;
        }

        .subject-code-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 30px;
            padding: 5px 10px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 12px;
            font-weight: 700;
        }

        .subject-name {
            font-weight: 700;
            color: #012970;
        }

        .subject-description {
            color: #899bbd;
            font-size: 11px;
            margin-top: 2px;
            max-width: 300px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .subject-hours {
            color: #495057;
            font-size: 12px;
            font-weight: 600;
        }

        /* =====================================================
           ROOM TYPE
        ===================================================== */

        .room-type-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 700;
        }

        .room-type-regular {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .room-type-laboratory {
            background: #e8f8f0;
            color: #198754;
        }

        .room-type-special {
            background: #fff7df;
            color: #b58100;
        }

        /* =====================================================
           STATUS
        ===================================================== */

        .subject-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .subject-status-active {
            background: #e8f8f0;
            color: #198754;
        }

        .subject-status-inactive {
            background: #ffe9e9;
            color: #dc3545;
        }

        /* =====================================================
           ACTIONS
        ===================================================== */

        .subject-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .subject-action-btn {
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

        .subject-action-btn:hover {
            transform: translateY(-1px);
        }

        .subject-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .subject-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .subject-action-btn.status:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .subject-action-btn.activate:hover {
            background: #e8f8f0;
            color: #198754;
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .subject-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid #edf1f6;
        }

        .subject-pagination-info {
            color: #899bbd;
            font-size: 12px;
        }

        .subject-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .subject-pagination button {
            min-width: 34px;
            height: 34px;
            padding: 0 10px;
            border: 1px solid #dce4ef;
            border-radius: 7px;
            background: #fff;
            color: #6c757d;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all .2s ease;
        }

        .subject-pagination button:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .subject-pagination button.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .subject-pagination button:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .pagination-ellipsis {
            min-width: 25px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        .subject-page-size {
            height: 34px;
            padding: 0 30px 0 10px;
            border: 1px solid #dce4ef;
            border-radius: 7px;
            background: #fff;
            color: #495057;
            font-size: 12px;
            cursor: pointer;
        }

        /* =====================================================
           EMPTY STATE
        ===================================================== */

        .empty-state {
            text-align: center;
            padding: 55px 20px;
            display: none;
        }

        .empty-state i {
            font-size: 45px;
            color: #c9d4e5;
            margin-bottom: 12px;
        }

        .empty-state h5 {
            color: #012970;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .empty-state p {
            color: #899bbd;
            font-size: 13px;
            margin: 0;
        }

        /* =====================================================
           MODALS
        ===================================================== */

        .subject-modal-overlay {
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

        .subject-modal-overlay.show {
            display: flex;
        }

        .subject-modal {
            width: 100%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow:
                0 15px 50px
                rgba(1, 41, 112, .20);
        }

        .subject-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .subject-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .subject-modal-subtitle {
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
        }

        .modal-close-btn:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .subject-modal-body {
            padding: 24px;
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

        textarea.form-control {
            min-height: 95px;
            resize: vertical;
        }

        .subject-modal-footer {
            padding: 16px 24px;
            border-top: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
        }

        .btn-modal {
            min-height: 40px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
        }

        .view-subject-value {
            min-height: 42px;
            padding: 11px 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #f8faff;
            color: #012970;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
        }

        .view-subject-description {
            min-height: 85px;
            padding: 11px 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #f8faff;
            color: #495057;
            font-size: 13px;
            line-height: 1.5;
        }

        /* =====================================================
           STATUS CONFIRMATION
        ===================================================== */

        .status-confirm-modal {
            max-width: 520px;
        }

        .status-confirm-content {
            display: flex;
            align-items: flex-start;
            gap: 18px;
        }

        .status-confirm-icon {
            width: 50px;
            height: 50px;
            min-width: 50px;
            border-radius: 50%;
            background: #eaf2ff;
            color: #0d6efd;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .status-confirm-text {
            flex: 1;
        }

        .status-confirm-text h5 {
            margin: 0 0 8px;
            color: #012970;
            font-size: 16px;
            font-weight: 700;
        }

        .status-confirm-text p {
            color: #6c757d;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 5px;
        }

        .status-confirm-text p strong {
            color: #012970;
        }

        .status-description {
            margin-top: 10px !important;
            margin-bottom: 0 !important;
            font-size: 12px !important;
        }

        /* =====================================================
           TOAST
        ===================================================== */

        .toast-message {
            position: fixed;
            right: 25px;
            bottom: 25px;
            min-width: 320px;
            max-width: 450px;
            padding: 16px 18px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 99999;
            box-shadow:
                0 8px 25px
                rgba(0, 0, 0, .18);
            font-size: 14px;
            font-weight: 500;
        }

        .toast-success {
            background: #fff;
            color: #198754;
            border-left: 5px solid #198754;
        }

        .toast-error {
            background: #fff;
            color: #dc3545;
            border-left: 5px solid #dc3545;
        }

        .toast-icon {
            width: 28px;
            height: 28px;
            min-width: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: currentColor;
            color: #fff;
        }

        .toast-text {
            flex: 1;
            line-height: 1.5;
        }

        .toast-close {
            border: none;
            background: transparent;
            font-size: 22px;
            cursor: pointer;
            color: #777;
        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 767px) {

            .subject-toolbar {
                align-items: stretch;
            }

            .subject-toolbar-left {
                width: 100%;
            }

            .subject-search {
                width: 100%;
                min-width: 0;
            }

            .subject-filter {
                width: 100%;
                min-width: 0;
            }

            .btn-add-subject {
                width: 100%;
                justify-content: center;
            }

            .subject-card .card-body {
                padding: 16px;
            }

            .subject-table-wrapper {
                overflow-x: auto;
            }

            .subject-table {
                min-width: 1100px;
            }

            .subject-pagination-wrapper {
                align-items: stretch;
                flex-direction: column;
            }

            .subject-pagination {
                justify-content: center;
                flex-wrap: wrap;
            }
        }

    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>

<body>

<!-- =====================================================
     HEADER
====================================================== -->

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
                alt="PITA"
                width="60" height="60"
            >

            <span class="d-none d-lg-block">
                PITA - Smart Scheduler
            </span>

        </a>

        <i class="bi bi-list toggle-sidebar-btn"></i>

    </div>

</header>


<!-- =====================================================
     SIDEBAR
====================================================== -->

<?php
include __DIR__ . '/includes/sidebar.php';
?>


<!-- =====================================================
     MAIN
====================================================== -->

<main
    id="main"
    class="main"
>

    <div class="pagetitle">

        <h1>
            Subjects
        </h1>

        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">
                    <a href="dashboard.php">
                        Home
                    </a>
                </li>

                <li class="breadcrumb-item">
                    Academic Management
                </li>

                <li class="breadcrumb-item active">
                    <a href="subjects.php">
                        Subjects
                    </a>
                </li>

            </ol>

        </nav>

    </div>


    <!-- =================================================
         TOAST
    ================================================== -->

    <?php if ($message !== ''): ?>

        <div
            id="toastMessage"
            class="toast-message <?= $messageType === 'success'
                ? 'toast-success'
                : 'toast-error' ?>"
        >

            <div class="toast-icon">

                <?= $messageType === 'success'
                    ? '✓'
                    : '!' ?>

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

                <div class="card subject-card">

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

                                <i class="bi bi-book"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Subjects
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalSubjects ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card subject-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#e8f8f0;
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
                                    Active Subjects
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $activeSubjects ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card subject-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#ffe9e9;
                                    color:#dc3545;
                                "
                            >

                                <i class="bi bi-x-circle"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Inactive Subjects
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $inactiveSubjects ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         SUBJECT TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card subject-card">

                    <div class="card-body">

                        <div class="subject-toolbar">

                            <div class="subject-toolbar-left">

                                <!-- SEARCH -->

                                <div class="subject-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="subjectSearch"
                                        class="form-control"
                                        placeholder="Search subjects..."
                                    >

                                </div>


                                <!-- STATUS FILTER -->

                                <select
                                    id="statusFilter"
                                    class="form-select subject-filter"
                                >

                                    <option value="">
                                        All Status
                                    </option>

                                    <option value="active">
                                        Active
                                    </option>

                                    <option value="inactive">
                                        Inactive
                                    </option>

                                </select>

                            </div>


                            <button
                                type="button"
                                class="btn btn-primary btn-add-subject"
                                id="addSubjectBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Subject

                            </button>

                        </div>


                        <!-- =================================================
                             TABLE
                        ================================================== -->

                        <div class="subject-table-wrapper">

                            <table
                                class="table subject-table"
                                id="subjectTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            #
                                        </th>

                                        <th>
                                            Subject Code
                                        </th>

                                        <th>
                                            Subject Name
                                        </th>

                                        <th>
                                            Units
                                        </th>

                                        <th>
                                            Lecture
                                        </th>

                                        <th>
                                            Laboratory
                                        </th>

                                        <th>
                                            Room Type
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="subjectTableBody">

                                    <?php if (empty($subjects)): ?>

                                        <tr id="noSubjectsRow">

                                            <td
                                                colspan="9"
                                                class="text-center text-muted py-4"
                                            >

                                                No subjects have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach (
                                            $subjects
                                            as $index => $subject
                                        ): ?>

                                            <?php

                                            /*
                                             * IMPORTANT:
                                             * Normalize status here.
                                             * This guarantees the JavaScript
                                             * filter receives either:
                                             *
                                             * active
                                             * inactive
                                             */

                                            $normalizedStatus =
                                                strtolower(
                                                    trim(
                                                        $subject['status'] ?? ''
                                                    )
                                                );

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
                                                            $subject['subject_code'] ?? '',
                                                            $subject['subject_name'] ?? '',
                                                            $subject['room_type'] ?? '',
                                                            $subject['description'] ?? '',
                                                            $subject['status'] ?? ''
                                                        ]
                                                    )
                                                );

                                            $roomType =
                                                strtoupper(
                                                    trim(
                                                        $subject['room_type'] ?? ''
                                                    )
                                                );

                                            if (
                                                $roomType === 'LABORATORY'
                                            ) {

                                                $roomClass =
                                                    'room-type-laboratory';

                                            } elseif (
                                                $roomType === 'SPECIAL'
                                            ) {

                                                $roomClass =
                                                    'room-type-special';

                                            } else {

                                                $roomClass =
                                                    'room-type-regular';
                                            }

                                            $statusClass =
                                                $normalizedStatus === 'active'
                                                    ? 'subject-status-active'
                                                    : 'subject-status-inactive';

                                            ?>

                                            <tr
                                                data-search="<?= htmlspecialchars(
                                                    $searchData,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                                data-status="<?= htmlspecialchars(
                                                    $normalizedStatus,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                            >

                                                <td>

                                                    <span
                                                        style="
                                                            font-weight:600;
                                                            color:#899bbd;
                                                        "
                                                    >

                                                        <?= $index + 1 ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="subject-code-badge">

                                                        <?= htmlspecialchars(
                                                            $subject['subject_code'] ?? ''
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="subject-name">

                                                        <?= htmlspecialchars(
                                                            $subject['subject_name'] ?? ''
                                                        ) ?>

                                                    </div>


                                                    <?php if (
                                                        !empty(
                                                            $subject['description']
                                                        )
                                                    ): ?>

                                                        <div
                                                            class="subject-description"
                                                            title="<?= htmlspecialchars(
                                                                $subject['description']
                                                            ) ?>"
                                                        >

                                                            <?= htmlspecialchars(
                                                                $subject['description']
                                                            ) ?>

                                                        </div>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <strong
                                                        style="
                                                            color:#012970;
                                                        "
                                                    >

                                                        <?= number_format(
                                                            (float)(
                                                                $subject['units'] ?? 0
                                                            ),
                                                            2
                                                        ) ?>

                                                    </strong>

                                                </td>


                                                <td>

                                                    <span class="subject-hours">

                                                        <?= number_format(
                                                            (float)(
                                                                $subject['lecture_hours'] ?? 0
                                                            ),
                                                            2
                                                        ) ?>

                                                        hrs

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="subject-hours">

                                                        <?= number_format(
                                                            (float)(
                                                                $subject['laboratory_hours'] ?? 0
                                                            ),
                                                            2
                                                        ) ?>

                                                        hrs

                                                    </span>

                                                </td>


                                                <td>

                                                    <span
                                                        class="room-type-badge <?= $roomClass ?>"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $roomType
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span
                                                        class="subject-status-badge <?= $statusClass ?>"
                                                    >

                                                        <i
                                                            class="bi <?= $normalizedStatus === 'active'
                                                                ? 'bi-check-circle-fill'
                                                                : 'bi-x-circle-fill' ?>"
                                                        ></i>

                                                        <?= htmlspecialchars(
                                                            strtoupper(
                                                                $normalizedStatus
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="subject-actions">

                                                        <!-- VIEW -->

                                                        <button
                                                            type="button"
                                                            class="subject-action-btn view"
                                                            title="View"
                                                            onclick='viewSubject(<?= json_encode(
                                                                $subject,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-eye"></i>

                                                        </button>


                                                        <!-- EDIT -->

                                                        <button
                                                            type="button"
                                                            class="subject-action-btn edit"
                                                            title="Edit"
                                                            onclick='editSubject(<?= json_encode(
                                                                $subject,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-pencil"></i>

                                                        </button>


                                                        <!-- STATUS -->

                                                        <button
                                                            type="button"
                                                            class="subject-action-btn <?= $normalizedStatus === 'active'
                                                                ? 'status'
                                                                : 'activate' ?>"
                                                            title="<?= $normalizedStatus === 'active'
                                                                ? 'Deactivate'
                                                                : 'Activate' ?>"
                                                            onclick='toggleSubjectStatus(<?= json_encode(
                                                                $subject,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i
                                                                class="bi <?= $normalizedStatus === 'active'
                                                                    ? 'bi-toggle-on'
                                                                    : 'bi-toggle-off' ?>"
                                                            ></i>

                                                        </button>

                                                    </div>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>


                        <!-- =================================================
                             PAGINATION
                        ================================================== -->

                        <div
                            id="subjectPaginationWrapper"
                            class="subject-pagination-wrapper"
                        >

                            <div
                                id="subjectPaginationInfo"
                                class="subject-pagination-info"
                            >
                                Showing 0 to 0 of 0 subjects
                            </div>


                            <div
                                class="d-flex align-items-center gap-2"
                            >

                                <select
                                    id="subjectPageSize"
                                    class="subject-page-size"
                                >

                                    <option value="10">
                                        10
                                    </option>

                                    <option value="25">
                                        25
                                    </option>

                                    <option value="50">
                                        50
                                    </option>

                                    <option value="100">
                                        100
                                    </option>

                                </select>


                                <div
                                    id="subjectPagination"
                                    class="subject-pagination"
                                ></div>

                            </div>

                        </div>


                        <!-- =================================================
                             EMPTY SEARCH STATE
                        ================================================== -->

                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-book"></i>

                            <h5>
                                No Subjects Found
                            </h5>

                            <p>
                                No subjects match your current search or filter.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT MODAL
====================================================== -->

<div
    id="subjectModalOverlay"
    class="subject-modal-overlay"
>

    <div class="subject-modal">

        <div class="subject-modal-header">

            <div>

                <h5
                    class="subject-modal-title"
                    id="subjectModalTitle"
                >
                    Add Subject
                </h5>

                <p class="subject-modal-subtitle">
                    Configure an academic subject.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeSubjectModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="subject-modal-body">

            <form
                id="subjectForm"
                method="POST"
            >

                <input
                    type="hidden"
                    id="subjectId"
                    name="id"
                >

                <input
                    type="hidden"
                    id="formAction"
                    name="action"
                    value="add"
                >


                <div class="row g-3">

                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="subjectCode"
                        >
                            Subject Code
                        </label>

                        <input
                            type="text"
                            id="subjectCode"
                            name="subject_code"
                            class="form-control"
                            placeholder="e.g. IT 101"
                            required
                        >

                    </div>


                    <div class="col-md-8">

                        <label
                            class="form-label"
                            for="subjectName"
                        >
                            Subject Name
                        </label>

                        <input
                            type="text"
                            id="subjectName"
                            name="subject_name"
                            class="form-control"
                            placeholder="e.g. Introduction to Computing"
                            required
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="units"
                        >
                            Units
                        </label>

                        <input
                            type="number"
                            id="units"
                            name="units"
                            class="form-control"
                            min="0"
                            step="0.01"
                            value="0"
                            required
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="lectureHours"
                        >
                            Lecture Hours
                        </label>

                        <input
                            type="number"
                            id="lectureHours"
                            name="lecture_hours"
                            class="form-control"
                            min="0"
                            step="0.01"
                            value="0"
                            required
                        >

                    </div>


                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="laboratoryHours"
                        >
                            Laboratory Hours
                        </label>

                        <input
                            type="number"
                            id="laboratoryHours"
                            name="laboratory_hours"
                            class="form-control"
                            min="0"
                            step="0.01"
                            value="0"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="roomType"
                        >
                            Room Type
                        </label>

                        <select
                            id="roomType"
                            name="room_type"
                            class="form-select"
                            required
                        >

                            <option value="REGULAR">
                                Regular
                            </option>

                            <option value="LABORATORY">
                                Laboratory
                            </option>

                            <option value="SPECIAL">
                                Special
                            </option>

                        </select>

                    </div>


                    <div class="col-12">

                        <label
                            class="form-label"
                            for="description"
                        >
                            Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            class="form-control"
                            placeholder="Enter subject description..."
                        ></textarea>

                    </div>

                </div>

            </form>

        </div>


        <div class="subject-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelSubjectModal"
            >
                Cancel
            </button>

            <button
                type="submit"
                form="subjectForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Subject

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW MODAL
====================================================== -->

<div
    id="viewSubjectModalOverlay"
    class="subject-modal-overlay"
>

    <div class="subject-modal">

        <div class="subject-modal-header">

            <div>

                <h5 class="subject-modal-title">
                    Subject Information
                </h5>

                <p class="subject-modal-subtitle">
                    View academic subject details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewSubjectModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="subject-modal-body">

            <div class="row g-3">

                <div class="col-md-4">

                    <label class="form-label">
                        Subject Code
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewSubjectCode"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-8">

                    <label class="form-label">
                        Subject Name
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewSubjectName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Units
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewUnits"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Lecture Hours
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewLectureHours"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-4">

                    <label class="form-label">
                        Laboratory Hours
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewLaboratoryHours"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Room Type
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewRoomType"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        class="view-subject-value"
                        id="viewStatus"
                    >
                        —
                    </div>

                </div>


                <div class="col-12">

                    <label class="form-label">
                        Description
                    </label>

                    <div
                        class="view-subject-description"
                        id="viewDescription"
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="subject-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewSubjectModalButton"
            >
                Close
            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     STATUS MODAL
====================================================== -->

<div
    id="statusSubjectModalOverlay"
    class="subject-modal-overlay"
>

    <div class="subject-modal status-confirm-modal">

        <div class="subject-modal-header">

            <div>

                <h5
                    class="subject-modal-title"
                    id="statusModalTitle"
                >
                    Change Subject Status
                </h5>

                <p class="subject-modal-subtitle">
                    Confirm this status change.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeStatusSubjectModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="subject-modal-body">

            <div class="status-confirm-content">

                <div class="status-confirm-icon">

                    <i
                        class="bi bi-toggle-on"
                        id="statusConfirmIcon"
                    ></i>

                </div>


                <div class="status-confirm-text">

                    <h5 id="statusModalQuestion">
                        Change this subject's status?
                    </h5>

                    <p>
                        Subject Code:
                        <strong id="statusSubjectCode">
                            —
                        </strong>
                    </p>

                    <p>
                        Subject:
                        <strong id="statusSubjectName">
                            —
                        </strong>
                    </p>

                    <p>
                        Units:
                        <strong id="statusSubjectUnits">
                            —
                        </strong>
                    </p>

                    <p>
                        Room Type:
                        <strong id="statusSubjectRoomType">
                            —
                        </strong>
                    </p>

                    <p
                        id="statusModalDescription"
                        class="status-description"
                    >
                        —
                    </p>

                </div>

            </div>

        </div>


        <div class="subject-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelStatusSubjectModal"
            >
                Cancel
            </button>

            <button
                type="button"
                class="btn btn-primary btn-modal"
                id="confirmStatusSubjectBtn"
            >
                Confirm
            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     FOOTER
====================================================== -->

<footer
    id="footer"
    class="footer"
>

    <div class="copyright">

        <strong>
            Smart Class Scheduling and Conflict Detection System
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


<!-- =====================================================
     JAVASCRIPT
====================================================== -->

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../js/main.min.js"></script>


<script>

// =====================================================
// GLOBAL VARIABLES
// =====================================================

let subjectToToggle = null;

let currentSubjectPage = 1;

let subjectPageSize = 10;


// =====================================================
// CLOSE TOAST
// =====================================================

function closeToast() {

    const toast =
        document.getElementById(
            "toastMessage"
        );

    if (!toast) {
        return;
    }

    toast.style.display = "none";
}


// =====================================================
// VIEW SUBJECT
// =====================================================

function viewSubject(subject) {

    document.getElementById(
        "viewSubjectCode"
    ).textContent =
        subject.subject_code || "—";


    document.getElementById(
        "viewSubjectName"
    ).textContent =
        subject.subject_name || "—";


    document.getElementById(
        "viewUnits"
    ).textContent =
        subject.units !== null &&
        subject.units !== undefined
            ? parseFloat(subject.units).toFixed(2)
            : "0.00";


    document.getElementById(
        "viewLectureHours"
    ).textContent =
        subject.lecture_hours !== null &&
        subject.lecture_hours !== undefined
            ? parseFloat(
                subject.lecture_hours
            ).toFixed(2) + " hrs"
            : "0.00 hrs";


    document.getElementById(
        "viewLaboratoryHours"
    ).textContent =
        subject.laboratory_hours !== null &&
        subject.laboratory_hours !== undefined
            ? parseFloat(
                subject.laboratory_hours
            ).toFixed(2) + " hrs"
            : "0.00 hrs";


    document.getElementById(
        "viewRoomType"
    ).textContent =
        subject.room_type || "—";


    document.getElementById(
        "viewStatus"
    ).textContent =
        subject.status || "—";


    document.getElementById(
        "viewDescription"
    ).textContent =
        subject.description ||
        "No description provided.";


    document
        .getElementById(
            "viewSubjectModalOverlay"
        )
        .classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE VIEW MODAL
// =====================================================

function closeViewSubjectModal() {

    document
        .getElementById(
            "viewSubjectModalOverlay"
        )
        .classList.remove("show");


    document.body.style.overflow =
        "";
}


// =====================================================
// EDIT SUBJECT
// =====================================================

function editSubject(subject) {

    document.getElementById(
        "subjectId"
    ).value =
        subject.id || "";


    document.getElementById(
        "formAction"
    ).value =
        "edit";


    document.getElementById(
        "subjectCode"
    ).value =
        subject.subject_code || "";


    document.getElementById(
        "subjectName"
    ).value =
        subject.subject_name || "";


    document.getElementById(
        "units"
    ).value =
        subject.units || 0;


    document.getElementById(
        "lectureHours"
    ).value =
        subject.lecture_hours || 0;


    document.getElementById(
        "laboratoryHours"
    ).value =
        subject.laboratory_hours || 0;


    document.getElementById(
        "roomType"
    ).value =
        subject.room_type || "REGULAR";


    document.getElementById(
        "description"
    ).value =
        subject.description || "";


    document.getElementById(
        "subjectModalTitle"
    ).textContent =
        "Edit Subject";


    document
        .getElementById(
            "subjectModalOverlay"
        )
        .classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// TOGGLE SUBJECT STATUS
// =====================================================

function toggleSubjectStatus(subject) {

    subjectToToggle =
        subject;


    const currentStatus =
        String(
            subject.status || ""
        )
        .trim()
        .toLowerCase();


    const newStatus =
        currentStatus === "active"
            ? "inactive"
            : "active";


    document.getElementById(
        "statusSubjectCode"
    ).textContent =
        subject.subject_code || "—";


    document.getElementById(
        "statusSubjectName"
    ).textContent =
        subject.subject_name || "—";


    document.getElementById(
        "statusSubjectUnits"
    ).textContent =
        subject.units !== null &&
        subject.units !== undefined
            ? parseFloat(
                subject.units
            ).toFixed(2)
            : "0.00";


    document.getElementById(
        "statusSubjectRoomType"
    ).textContent =
        subject.room_type || "REGULAR";


    document.getElementById(
        "statusModalTitle"
    ).textContent =
        newStatus === "active"
            ? "Activate Subject"
            : "Deactivate Subject";


    document.getElementById(
        "statusModalQuestion"
    ).textContent =
        newStatus === "active"
            ? "Activate this subject?"
            : "Deactivate this subject?";


    document.getElementById(
        "statusModalDescription"
    ).textContent =
        newStatus === "active"
            ? "This subject will become available for scheduling."
            : "This subject will no longer be available for new scheduling assignments.";


    const icon =
        document.getElementById(
            "statusConfirmIcon"
        );


    icon.className =
        newStatus === "active"
            ? "bi bi-toggle-off"
            : "bi bi-toggle-on";


    document
        .getElementById(
            "statusSubjectModalOverlay"
        )
        .classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE STATUS MODAL
// =====================================================

function closeStatusSubjectModal() {

    document
        .getElementById(
            "statusSubjectModalOverlay"
        )
        .classList.remove("show");


    document.body.style.overflow =
        "";


    subjectToToggle =
        null;
}


// =====================================================
// GET FILTERED SUBJECT ROWS
// =====================================================

function getFilteredSubjectRows(
    tableBody,
    searchInput,
    statusFilter
) {

    const searchValue =
        String(
            searchInput.value || ""
        )
        .toLowerCase()
        .trim();


    const selectedStatus =
        String(
            statusFilter.value || ""
        )
        .toLowerCase()
        .trim();


    const rows =
        Array.from(
            tableBody.querySelectorAll("tr")
        );


    return rows.filter(
        function (row) {

            // Ignore empty database row
            if (
                row.id === "noSubjectsRow"
            ) {
                return false;
            }


            // ---------------------------------------------
            // NORMALIZE SEARCH DATA
            // ---------------------------------------------

            const searchData =
                String(
                    row.dataset.search || ""
                )
                .toLowerCase()
                .trim();


            // ---------------------------------------------
            // NORMALIZE STATUS
            // ---------------------------------------------

            const rowStatus =
                String(
                    row.dataset.status || ""
                )
                .toLowerCase()
                .trim();


            // ---------------------------------------------
            // SEARCH
            // ---------------------------------------------

            const matchesSearch =
                searchValue === "" ||
                searchData.includes(
                    searchValue
                );


            // ---------------------------------------------
            // STATUS
            // ---------------------------------------------

            const matchesStatus =
                selectedStatus === "" ||
                rowStatus === selectedStatus;


            return (
                matchesSearch &&
                matchesStatus
            );

        }
    );
}


// =====================================================
// PAGINATION PAGE NUMBERS
// =====================================================

function getSubjectPaginationPages(
    totalPages,
    currentPage
) {

    if (totalPages <= 7) {

        return Array.from(
            {
                length: totalPages
            },
            function (_, index) {

                return index + 1;

            }
        );
    }


    const pages = [];

    pages.push(1);


    if (currentPage > 4) {

        pages.push("...");

    }


    const start =
        Math.max(
            2,
            currentPage - 1
        );


    const end =
        Math.min(
            totalPages - 1,
            currentPage + 1
        );


    for (
        let page = start;
        page <= end;
        page++
    ) {

        pages.push(page);

    }


    if (
        currentPage <
        totalPages - 3
    ) {

        pages.push("...");

    }


    pages.push(
        totalPages
    );


    return pages;
}


// =====================================================
// RENDER PAGINATION
// =====================================================

function renderSubjectPagination(
    filteredRows,
    tableBody,
    emptyState
) {

    const pagination =
        document.getElementById(
            "subjectPagination"
        );


    const paginationInfo =
        document.getElementById(
            "subjectPaginationInfo"
        );


    const paginationWrapper =
        document.getElementById(
            "subjectPaginationWrapper"
        );


    const totalRows =
        filteredRows.length;


    // ---------------------------------------------
    // TOTAL PAGES
    // ---------------------------------------------

    const totalPages =
        Math.max(
            1,
            Math.ceil(
                totalRows /
                subjectPageSize
            )
        );


    // ---------------------------------------------
    // CORRECT CURRENT PAGE
    // ---------------------------------------------

    if (
        currentSubjectPage >
        totalPages
    ) {

        currentSubjectPage =
            totalPages;
    }


    if (
        currentSubjectPage < 1
    ) {

        currentSubjectPage = 1;
    }


    // ---------------------------------------------
    // NO RESULTS
    // ---------------------------------------------

    if (totalRows === 0) {

        paginationWrapper.style.display =
            "none";


        pagination.innerHTML =
            "";


        paginationInfo.textContent =
            "Showing 0 to 0 of 0 subjects";


        emptyState.style.display =
            "block";


        tableBody
            .querySelectorAll("tr")
            .forEach(
                function (row) {

                    if (
                        row.id !==
                        "noSubjectsRow"
                    ) {

                        row.style.display =
                            "none";

                    }

                }
            );


        return;
    }


    // ---------------------------------------------
    // SHOW PAGINATION
    // ---------------------------------------------

    paginationWrapper.style.display =
        "flex";


    emptyState.style.display =
        "none";


    // ---------------------------------------------
    // RANGE
    // ---------------------------------------------

    const startIndex =
        (
            currentSubjectPage - 1
        ) *
        subjectPageSize;


    const endIndex =
        Math.min(
            startIndex +
            subjectPageSize,
            totalRows
        );


    paginationInfo.textContent =
        "Showing " +
        (startIndex + 1) +
        " to " +
        endIndex +
        " of " +
        totalRows +
        " subjects";


    // ---------------------------------------------
    // SHOW / HIDE ROWS
    // ---------------------------------------------

    tableBody
        .querySelectorAll("tr")
        .forEach(
            function (row) {

                if (
                    row.id ===
                    "noSubjectsRow"
                ) {

                    row.style.display =
                        "none";

                    return;
                }


                const filteredIndex =
                    filteredRows.indexOf(
                        row
                    );


                if (
                    filteredIndex >= startIndex &&
                    filteredIndex < endIndex
                ) {

                    row.style.display =
                        "";

                } else {

                    row.style.display =
                        "none";

                }

            }
        );


    // ---------------------------------------------
    // CLEAR PAGINATION
    // ---------------------------------------------

    pagination.innerHTML =
        "";


    // ---------------------------------------------
    // PREVIOUS BUTTON
    // ---------------------------------------------

    const previousButton =
        document.createElement(
            "button"
        );


    previousButton.type =
        "button";


    previousButton.innerHTML =
        '<i class="bi bi-chevron-left"></i>';


    previousButton.title =
        "Previous page";


    previousButton.disabled =
        currentSubjectPage === 1;


    previousButton.addEventListener(
        "click",
        function () {

            if (
                currentSubjectPage > 1
            ) {

                currentSubjectPage--;

                renderSubjectPagination(
                    filteredRows,
                    tableBody,
                    emptyState
                );

            }

        }
    );


    pagination.appendChild(
        previousButton
    );


    // ---------------------------------------------
    // PAGE NUMBERS
    // ---------------------------------------------

    const pages =
        getSubjectPaginationPages(
            totalPages,
            currentSubjectPage
        );


    pages.forEach(
        function (page) {

            if (page === "...") {

                const ellipsis =
                    document.createElement(
                        "span"
                    );


                ellipsis.className =
                    "pagination-ellipsis";


                ellipsis.textContent =
                    "...";


                pagination.appendChild(
                    ellipsis
                );


                return;
            }


            const pageButton =
                document.createElement(
                    "button"
                );


            pageButton.type =
                "button";


            pageButton.textContent =
                page;


            if (
                page ===
                currentSubjectPage
            ) {

                pageButton.classList.add(
                    "active"
                );

            }


            pageButton.addEventListener(
                "click",
                function () {

                    currentSubjectPage =
                        page;


                    renderSubjectPagination(
                        filteredRows,
                        tableBody,
                        emptyState
                    );

                }
            );


            pagination.appendChild(
                pageButton
            );

        }
    );


    // ---------------------------------------------
    // NEXT BUTTON
    // ---------------------------------------------

    const nextButton =
        document.createElement(
            "button"
        );


    nextButton.type =
        "button";


    nextButton.innerHTML =
        '<i class="bi bi-chevron-right"></i>';


    nextButton.title =
        "Next page";


    nextButton.disabled =
        currentSubjectPage ===
        totalPages;


    nextButton.addEventListener(
        "click",
        function () {

            if (
                currentSubjectPage <
                totalPages
            ) {

                currentSubjectPage++;


                renderSubjectPagination(
                    filteredRows,
                    tableBody,
                    emptyState
                );

            }

        }
    );


    pagination.appendChild(
        nextButton
    );
}


// =====================================================
// FILTER SUBJECTS
// =====================================================

function filterSubjects(
    tableBody,
    searchInput,
    statusFilter,
    emptyState
) {

    currentSubjectPage = 1;


    const filteredRows =
        getFilteredSubjectRows(
            tableBody,
            searchInput,
            statusFilter
        );


    renderSubjectPagination(
        filteredRows,
        tableBody,
        emptyState
    );
}


// =====================================================
// DOM READY
// =====================================================

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const overlay =
            document.getElementById(
                "subjectModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addSubjectBtn"
            );


        const closeButton =
            document.getElementById(
                "closeSubjectModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelSubjectModal"
            );


        const form =
            document.getElementById(
                "subjectForm"
            );


        const modalTitle =
            document.getElementById(
                "subjectModalTitle"
            );


        const searchInput =
            document.getElementById(
                "subjectSearch"
            );


        const tableBody =
            document.getElementById(
                "subjectTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        const statusFilter =
            document.getElementById(
                "statusFilter"
            );


        const subjectPageSizeSelect =
            document.getElementById(
                "subjectPageSize"
            );


        const viewOverlay =
            document.getElementById(
                "viewSubjectModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewSubjectModal"
            );


        const closeViewButtonBottom =
            document.getElementById(
                "closeViewSubjectModalButton"
            );


        const statusOverlay =
            document.getElementById(
                "statusSubjectModalOverlay"
            );


        const closeStatusButton =
            document.getElementById(
                "closeStatusSubjectModal"
            );


        const cancelStatusButton =
            document.getElementById(
                "cancelStatusSubjectModal"
            );


        const confirmStatusButton =
            document.getElementById(
                "confirmStatusSubjectBtn"
            );


        // =================================================
        // AUTO CLOSE TOAST
        // =================================================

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


        // =================================================
        // ADD SUBJECT
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                form.reset();


                document.getElementById(
                    "subjectId"
                ).value = "";


                document.getElementById(
                    "formAction"
                ).value = "add";


                document.getElementById(
                    "units"
                ).value = "0";


                document.getElementById(
                    "lectureHours"
                ).value = "0";


                document.getElementById(
                    "laboratoryHours"
                ).value = "0";


                document.getElementById(
                    "roomType"
                ).value = "REGULAR";


                modalTitle.textContent =
                    "Add Subject";


                overlay.classList.add(
                    "show"
                );


                document.body.style.overflow =
                    "hidden";

            }
        );


        // =================================================
        // CLOSE SUBJECT MODAL
        // =================================================

        function closeSubjectModal() {

            overlay.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            form.reset();


            document.getElementById(
                "subjectId"
            ).value = "";


            document.getElementById(
                "formAction"
            ).value = "add";


            modalTitle.textContent =
                "Add Subject";
        }


        closeButton.addEventListener(
            "click",
            closeSubjectModal
        );


        cancelButton.addEventListener(
            "click",
            closeSubjectModal
        );


        overlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === overlay
                ) {

                    closeSubjectModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(
            "click",
            closeViewSubjectModal
        );


        closeViewButtonBottom.addEventListener(
            "click",
            closeViewSubjectModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === viewOverlay
                ) {

                    closeViewSubjectModal();

                }

            }
        );


        // =================================================
        // STATUS MODAL
        // =================================================

        closeStatusButton.addEventListener(
            "click",
            closeStatusSubjectModal
        );


        cancelStatusButton.addEventListener(
            "click",
            closeStatusSubjectModal
        );


        statusOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === statusOverlay
                ) {

                    closeStatusSubjectModal();

                }

            }
        );


        // =================================================
        // CONFIRM STATUS CHANGE
        // =================================================

        confirmStatusButton.addEventListener(
            "click",
            function () {

                if (!subjectToToggle) {
                    return;
                }


                const statusForm =
                    document.createElement(
                        "form"
                    );


                statusForm.method =
                    "POST";


                statusForm.action =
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
                    "toggle_status";


                const idInput =
                    document.createElement(
                        "input"
                    );


                idInput.type =
                    "hidden";


                idInput.name =
                    "id";


                idInput.value =
                    subjectToToggle.id;


                statusForm.appendChild(
                    actionInput
                );


                statusForm.appendChild(
                    idInput
                );


                document.body.appendChild(
                    statusForm
                );


                statusForm.submit();

            }
        );


        // =================================================
        // ESCAPE KEY
        // =================================================

        document.addEventListener(
            "keydown",
            function (event) {

                if (
                    event.key !== "Escape"
                ) {
                    return;
                }


                if (
                    overlay.classList.contains(
                        "show"
                    )
                ) {

                    closeSubjectModal();

                    return;
                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewSubjectModal();

                    return;
                }


                if (
                    statusOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeStatusSubjectModal();

                }

            }
        );


        // =================================================
        // SEARCH FILTER
        // =================================================

        searchInput.addEventListener(
            "input",
            function () {

                filterSubjects(
                    tableBody,
                    searchInput,
                    statusFilter,
                    emptyState
                );

            }
        );


        // =================================================
        // STATUS FILTER
        // =================================================

        statusFilter.addEventListener(
            "change",
            function () {

                currentSubjectPage = 1;


                filterSubjects(
                    tableBody,
                    searchInput,
                    statusFilter,
                    emptyState
                );

            }
        );


        // =================================================
        // PAGE SIZE
        // =================================================

        subjectPageSizeSelect.addEventListener(
            "change",
            function () {

                subjectPageSize =
                    parseInt(
                        this.value,
                        10
                    ) || 10;


                currentSubjectPage = 1;


                filterSubjects(
                    tableBody,
                    searchInput,
                    statusFilter,
                    emptyState
                );

            }
        );


        // =================================================
        // SUBJECT CODE FORMAT
        // =================================================

        document
            .getElementById(
                "subjectCode"
            )
            .addEventListener(
                "input",
                function () {

                    this.value =
                        this.value
                            .replace(
                                /\s+/g,
                                " "
                            )
                            .replace(
                                /^\s+/,
                                ""
                            )
                            .toUpperCase();

                }
            );


        // =================================================
        // INITIAL TABLE RENDER
        // =================================================

        filterSubjects(
            tableBody,
            searchInput,
            statusFilter,
            emptyState
        );

    }
);

</script>

</body>

</html>