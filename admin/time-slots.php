<?php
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
// CURRENT PAGE
// =====================================================

$currentPage = basename($_SERVER['PHP_SELF']);

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

if (isset($_SESSION['time_slot_flash_message'])) {

    $message =
        $_SESSION['time_slot_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['time_slot_flash_message']['type'] ?? 'success';

    unset($_SESSION['time_slot_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setTimeSlotFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['time_slot_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

// =====================================================
// DAYS OF WEEK
// =====================================================

$daysOfWeek = [
    'MONDAY',
    'TUESDAY',
    'WEDNESDAY',
    'THURSDAY',
    'FRIDAY',
    'SATURDAY',
    'SUNDAY'
];

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD TIME SLOT
        // =================================================

        if ($action === 'add') {

            $dayOfWeek =
                strtoupper(
                    trim(
                        $_POST['day_of_week'] ?? ''
                    )
                );

            $startTime =
                trim(
                    $_POST['start_time'] ?? ''
                );

            $endTime =
                trim(
                    $_POST['end_time'] ?? ''
                );

            $status =
                strtoupper(
                    trim(
                        $_POST['status'] ?? 'AVAILABLE'
                    )
                );

            // ---------------------------------------------
            // REQUIRED FIELDS
            // ---------------------------------------------

            if (
                $dayOfWeek === '' ||
                $startTime === '' ||
                $endTime === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            // ---------------------------------------------
            // VALIDATE DAY
            // ---------------------------------------------

            if (
                !in_array(
                    $dayOfWeek,
                    $daysOfWeek,
                    true
                )
            ) {

                throw new Exception(
                    'Invalid day of the week.'
                );
            }

            // ---------------------------------------------
            // VALIDATE TIME FORMAT
            // ---------------------------------------------

            $startTimeObject =
                DateTime::createFromFormat(
                    'H:i',
                    $startTime
                );

            $endTimeObject =
                DateTime::createFromFormat(
                    'H:i',
                    $endTime
                );

            if (
                !$startTimeObject ||
                !$endTimeObject
            ) {

                throw new Exception(
                    'Please provide valid start and end times.'
                );
            }

            // ---------------------------------------------
            // TIME VALIDATION
            // ---------------------------------------------

            if (
                $endTime <= $startTime
            ) {

                throw new Exception(
                    'End time must be later than the start time.'
                );
            }

            // ---------------------------------------------
            // VALIDATE STATUS
            // ---------------------------------------------

            if (
                !in_array(
                    $status,
                    [
                        'AVAILABLE',
                        'UNAVAILABLE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid time slot status.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE TIME SLOT
            // ---------------------------------------------

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM time_slots
                     WHERE day_of_week = ?
                     AND start_time = ?
                     AND end_time = ?
                     LIMIT 1"
                );

            $check->execute([
                $dayOfWeek,
                $startTime,
                $endTime
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'A time slot with the same day and time already exists.'
                );
            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            $stmt =
                $pdo->prepare(
                    "INSERT INTO time_slots
                    (
                        day_of_week,
                        start_time,
                        end_time,
                        status
                    )
                    VALUES
                    (
                        :day_of_week,
                        :start_time,
                        :end_time,
                        :status
                    )"
                );

            $stmt->execute([

                ':day_of_week' =>
                    $dayOfWeek,

                ':start_time' =>
                    $startTime,

                ':end_time' =>
                    $endTime,

                ':status' =>
                    $status

            ]);

            setTimeSlotFlashMessage(
                'Time Slot successfully added.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // EDIT TIME SLOT
        // =================================================

        elseif ($action === 'edit') {

            $id =
                intval(
                    $_POST['id'] ?? 0
                );

            $dayOfWeek =
                strtoupper(
                    trim(
                        $_POST['day_of_week'] ?? ''
                    )
                );

            $startTime =
                trim(
                    $_POST['start_time'] ?? ''
                );

            $endTime =
                trim(
                    $_POST['end_time'] ?? ''
                );

            $status =
                strtoupper(
                    trim(
                        $_POST['status'] ?? 'AVAILABLE'
                    )
                );

            // ---------------------------------------------
            // VALIDATE ID
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid Time Slot.'
                );
            }

            // ---------------------------------------------
            // REQUIRED FIELDS
            // ---------------------------------------------

            if (
                $dayOfWeek === '' ||
                $startTime === '' ||
                $endTime === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            // ---------------------------------------------
            // VALIDATE DAY
            // ---------------------------------------------

            if (
                !in_array(
                    $dayOfWeek,
                    $daysOfWeek,
                    true
                )
            ) {

                throw new Exception(
                    'Invalid day of the week.'
                );
            }

            // ---------------------------------------------
            // VALIDATE TIME FORMAT
            // ---------------------------------------------

            $startTimeObject =
                DateTime::createFromFormat(
                    'H:i',
                    $startTime
                );

            $endTimeObject =
                DateTime::createFromFormat(
                    'H:i',
                    $endTime
                );

            if (
                !$startTimeObject ||
                !$endTimeObject
            ) {

                throw new Exception(
                    'Please provide valid start and end times.'
                );
            }

            // ---------------------------------------------
            // TIME VALIDATION
            // ---------------------------------------------

            if (
                $endTime <= $startTime
            ) {

                throw new Exception(
                    'End time must be later than the start time.'
                );
            }

            // ---------------------------------------------
            // VALIDATE STATUS
            // ---------------------------------------------

            if (
                !in_array(
                    $status,
                    [
                        'AVAILABLE',
                        'UNAVAILABLE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid time slot status.'
                );
            }

            $pdo->beginTransaction();
            $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
            if ($isPostgres) {
                // Serialize time changes with schedule creation, edits, and generation.
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }

            $originalStmt = $pdo->prepare('SELECT day_of_week, start_time, end_time FROM time_slots WHERE id = ? FOR UPDATE');
            $originalStmt->execute([$id]);
            $original = $originalStmt->fetch(PDO::FETCH_ASSOC);
            if (!$original) {
                throw new RuntimeException('This time slot no longer exists.');
            }

            $timeChanged = $dayOfWeek !== strtoupper((string)$original['day_of_week'])
                || $startTime !== substr((string)$original['start_time'], 0, 5)
                || $endTime !== substr((string)$original['end_time'], 0, 5);
            if ($timeChanged) {
                $booking = $pdo->prepare('SELECT 1 FROM schedules WHERE time_slot_id = ? LIMIT 1');
                $booking->execute([$id]);
                if ($booking->fetchColumn()) {
                    throw new RuntimeException('This time slot is already used by a class. Move the class in Class Schedules so room conflicts are checked.');
                }
            } else {
                // A status-only edit preserves the stored weekday and exact times.
                $dayOfWeek = $original['day_of_week'];
                $startTime = $original['start_time'];
                $endTime = $original['end_time'];
            }

            // ---------------------------------------------
            // CHECK DUPLICATE
            // ---------------------------------------------

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM time_slots
                     WHERE day_of_week = ?
                     AND start_time = ?
                     AND end_time = ?
                     AND id != ?
                     LIMIT 1"
                );

            $check->execute([
                $dayOfWeek,
                $startTime,
                $endTime,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another time slot with the same day and time already exists.'
                );
            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            $stmt =
                $pdo->prepare(
                    "UPDATE time_slots
                     SET
                        day_of_week = :day_of_week,
                        start_time = :start_time,
                        end_time = :end_time,
                        status = :status
                     WHERE id = :id"
                );

            $stmt->execute([

                ':day_of_week' =>
                    $dayOfWeek,

                ':start_time' =>
                    $startTime,

                ':end_time' =>
                    $endTime,

                ':status' =>
                    $status,

                ':id' =>
                    $id

            ]);

            $pdo->commit();
            setTimeSlotFlashMessage(
                'Time Slot successfully updated.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // MARK TIME SLOT UNAVAILABLE
        // =================================================

        elseif ($action === 'unavailable') {

            $id =
                intval(
                    $_POST['id'] ?? 0
                );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid Time Slot.'
                );
            }

            $stmt =
                $pdo->prepare(
                    "UPDATE time_slots
                     SET status = 'UNAVAILABLE'
                     WHERE id = ?"
                );

            $stmt->execute([
                $id
            ]);

            setTimeSlotFlashMessage(
                'Time Slot has been marked as unavailable.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // MARK TIME SLOT AVAILABLE
        // =================================================

        elseif ($action === 'available') {

            $id =
                intval(
                    $_POST['id'] ?? 0
                );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid Time Slot.'
                );
            }

            $stmt =
                $pdo->prepare(
                    "UPDATE time_slots
                     SET status = 'AVAILABLE'
                     WHERE id = ?"
                );

            $stmt->execute([
                $id
            ]);

            setTimeSlotFlashMessage(
                'Time Slot is now available.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }

    }

    // =====================================================
    // DATABASE ERROR
    // =====================================================

    catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setTimeSlotFlashMessage(
            'Database error: ' .
            $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' .
            $_SERVER['PHP_SELF']
        );

        exit;
    }

    // =====================================================
    // GENERAL ERROR
    // =====================================================

    catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setTimeSlotFlashMessage(
            $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' .
            $_SERVER['PHP_SELF']
        );

        exit;
    }
}

// =====================================================
// FETCH TIME SLOTS
// =====================================================

$timeSlots = [];

try {

    $stmt =
        adminPreparedQuery($pdo,
            "SELECT
                id,
                day_of_week,
                start_time,
                end_time,
                status
             FROM time_slots
             ORDER BY
                CASE day_of_week WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3 WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 WHEN 'SUNDAY' THEN 7 ELSE 8 END,
                start_time ASC"
        );

    $timeSlots =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $message =
        'Unable to load Time Slots from the database: ' .
        $e->getMessage();

    $messageType =
        'danger';

    $timeSlots = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalTimeSlots =
    count($timeSlots);

$availableTimeSlots = 0;

$unavailableTimeSlots = 0;

foreach (
    $timeSlots as $timeSlot
) {

    if (
        $timeSlot['status'] === 'AVAILABLE'
    ) {

        $availableTimeSlots++;

    } elseif (
        $timeSlot['status'] === 'UNAVAILABLE'
    ) {

        $unavailableTimeSlots++;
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
        Time Slots Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Time Slots Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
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
        href="https://fonts.googleapis.com/css?family=Open+Sans:400,500,600,700|Nunito:400,500,600,700|Poppins:400,500,600,700&amp;display=swap"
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
        href="../assets/vendor/quill/quill.snow.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/quill/quill.bubble.css"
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

        /* =====================================================
           TIME SLOT CARD
        ===================================================== */

        .time-slot-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .time-slot-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .time-slot-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .time-slot-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .time-slot-search {
            position: relative;
            min-width: 280px;
        }

        .time-slot-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .time-slot-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .time-slot-search input:focus {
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

        .btn-add-time-slot {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-time-slot i {
            font-size: 18px;
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .time-slot-table {
            margin-bottom: 0;
        }

        .time-slot-table thead th {
            background: #f8faff;
            color: #6c757d;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-bottom: 1px solid #e5ebf3;
            padding: 14px 12px;
            white-space: nowrap;
        }

        .time-slot-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .time-slot-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .time-slot-table tbody tr:hover {
            background: #fafcff;
        }

        /* =====================================================
           DAY BADGE
        ===================================================== */

        .day-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 11px;
            border-radius: 7px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 12px;
            font-weight: 700;
        }

        .day-badge i {
            font-size: 14px;
        }

        /* =====================================================
           TIME DISPLAY
        ===================================================== */

        .time-display {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #012970;
            font-size: 13px;
            font-weight: 700;
        }

        .time-display i {
            color: #899bbd;
        }

        .time-separator {
            color: #899bbd;
            margin: 0 3px;
        }

        /* =====================================================
           STATUS BADGES
        ===================================================== */

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-badge.available {
            background: #e9f8f0;
            color: #198754;
        }

        .status-badge.unavailable {
            background: #f1f3f5;
            color: #6c757d;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        /* =====================================================
           ACTIONS
        ===================================================== */

        .time-slot-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .time-slot-action-btn {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f4f7fb;
            color: #6c757d;
            transition: all 0.2s ease;
        }

        .time-slot-action-btn:hover {
            transform: translateY(-1px);
        }

        .time-slot-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .time-slot-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .time-slot-action-btn.available:hover {
            background: #e9f8f0;
            color: #198754;
        }

        .time-slot-action-btn.unavailable:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .time-slot-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .time-slot-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .time-slot-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .time-slot-page-btn {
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
            transition: all 0.2s ease;
        }

        .time-slot-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .time-slot-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .time-slot-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .time-slot-page-ellipsis {
            min-width: 28px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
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
           MODAL
        ===================================================== */

        .time-slot-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(1, 41, 112, 0.35);
            backdrop-filter: blur(2px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .time-slot-modal-overlay.show {
            display: flex;
        }

        .time-slot-modal {
            width: 100%;
            max-width: 650px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 14px;
            box-shadow:
                0 15px 50px
                rgba(1, 41, 112, 0.20);
            animation: modalSlideIn 0.2s ease;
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

        .time-slot-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .time-slot-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .time-slot-modal-subtitle {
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

        .time-slot-modal-body {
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
                0 0 0 0.15rem
                rgba(13, 110, 253, 0.10);
        }

        .time-slot-modal-footer {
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

        /* =====================================================
           VIEW MODAL
        ===================================================== */

        .view-time-slot-value {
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

        /* =====================================================
           CONFIRMATION MODAL
        ===================================================== */

        .confirm-time-slot-modal {
            max-width: 500px;
        }

        .confirm-content {
            display: flex;
            align-items: flex-start;
            gap: 18px;
        }

        .confirm-icon {
            width: 50px;
            height: 50px;
            min-width: 50px;
            border-radius: 50%;
            background: #fff3cd;
            color: #dc3545;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .confirm-icon.available-icon {
            background: #e9f8f0;
            color: #198754;
        }

        .confirm-text {
            flex: 1;
        }

        .confirm-text h5 {
            margin: 0 0 6px;
            color: #012970;
            font-size: 16px;
            font-weight: 700;
        }

        .confirm-text p {
            margin: 0 0 8px;
            color: #6c757d;
            font-size: 13px;
            line-height: 1.5;
        }

        .confirm-time-slot-name {
            display: inline-block;
            padding: 7px 10px;
            margin-bottom: 10px;
            border-radius: 7px;
            background: #eaf2ff;
            color: #012970;
            font-size: 13px;
            font-weight: 700;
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
                rgba(0, 0, 0, 0.18);
            animation:
                toastSlideIn 0.35s ease forwards;
            font-size: 14px;
            font-weight: 500;
        }

        .toast-success {
            background: #ffffff;
            color: #198754;
            border-left: 5px solid #198754;
        }

        .toast-error {
            background: #ffffff;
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
            font-weight: 700;
            font-size: 15px;
        }

        .toast-success .toast-icon {
            background: #198754;
            color: #ffffff;
        }

        .toast-error .toast-icon {
            background: #dc3545;
            color: #ffffff;
        }

        .toast-text {
            flex: 1;
            line-height: 1.5;
        }

        .toast-close {
            border: none;
            background: transparent;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            padding: 0 2px;
            color: #777;
        }

        .toast-close:hover {
            color: #222;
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

        .toast-message.hide {
            animation:
                toastSlideOut 0.3s ease forwards;
        }

        /* =====================================================
           FOOTER
        ===================================================== */

        .footer {
            margin-top: 30px;
        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 576px) {

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
                max-width: none;
            }

            .time-slot-pagination-wrapper {
                justify-content: center;
            }

            .time-slot-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .time-slot-toolbar {
                align-items: stretch;
            }

            .time-slot-toolbar-left {
                width: 100%;
            }

            .time-slot-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .btn-add-time-slot {
                width: 100%;
                justify-content: center;
            }

            .time-slot-card .card-body {
                padding: 16px;
            }

            .time-slot-table-wrapper {
                overflow-x: auto;
            }

            .time-slot-table {
                min-width: 850px;
            }

        }

    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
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
            Time Slots
        </h1>

        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">

                    <a href="dashboard.php">
                        Home
                    </a>

                </li>

                <li class="breadcrumb-item">
                    Scheduling
                </li>

                <li class="breadcrumb-item active">
                    <a href="time-slots.php">
                        Time Slots
                    </a>
                </li>

            </ol>

        </nav>

    </div>


    <!-- =================================================
         TOAST MESSAGE
    ================================================== -->

    <?php if ($message !== ''): ?>

        <div
            id="toastMessage"
            class="toast-message <?= $messageType === 'success' ? 'toast-success' : 'toast-error' ?>"
            role="alert"
            aria-live="polite"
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
                aria-label="Close"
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


            <!-- TOTAL -->

            <div class="col-lg-4 col-md-6">

                <div class="card time-slot-card">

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

                                <i class="bi bi-clock"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Time Slots
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalTimeSlots ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- AVAILABLE -->

            <div class="col-lg-4 col-md-6">

                <div class="card time-slot-card">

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
                                    Available
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >

                                    <?= $availableTimeSlots ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- UNAVAILABLE -->

            <div class="col-lg-4 col-md-6">

                <div class="card time-slot-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#f1f3f5;
                                    color:#6c757d;
                                "
                            >

                                <i class="bi bi-slash-circle"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Unavailable
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6c757d;
                                    "
                                >

                                    <?= $unavailableTimeSlots ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         TIME SLOT TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card time-slot-card">

                    <div class="card-body">

                        <div class="time-slot-toolbar">

                            <div class="time-slot-toolbar-left">

                                <!-- SEARCH -->

                                <div class="time-slot-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="timeSlotSearch"
                                        class="form-control"
                                        placeholder="Search time slots..."
                                    >

                                </div>


                                <!-- DAY FILTER -->

                                <select
                                    id="dayFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Days
                                    </option>

                                    <?php foreach (
                                        $daysOfWeek
                                        as $day
                                    ): ?>

                                        <option
                                            value="<?= htmlspecialchars($day) ?>"
                                        >

                                            <?= htmlspecialchars(
                                                ucfirst(
                                                    strtolower($day)
                                                )
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>


                                <!-- STATUS FILTER -->

                                <select
                                    id="statusFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Status
                                    </option>

                                    <option value="AVAILABLE">
                                        Available
                                    </option>

                                    <option value="UNAVAILABLE">
                                        Unavailable
                                    </option>

                                </select>

                            </div>


                            <!-- ADD -->

                            <button
                                type="button"
                                class="btn btn-primary btn-add-time-slot"
                                id="addTimeSlotBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Time Slot

                            </button>

                        </div>


                        <!-- =================================================
                             TABLE
                        ================================================== -->

                        <div class="time-slot-table-wrapper">

                            <table
                                class="table time-slot-table"
                                id="timeSlotTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Day
                                        </th>

                                        <th>
                                            Start Time
                                        </th>

                                        <th>
                                            End Time
                                        </th>

                                        <th>
                                            Duration
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>

                                <tbody
                                    id="timeSlotTableBody"
                                >

                                    <?php if (
                                        empty($timeSlots)
                                    ): ?>

                                        <tr
                                            id="noTimeSlotsRow"
                                        >

                                            <td
                                                colspan="6"
                                                class="text-center text-muted py-4"
                                            >

                                                No time slots have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach (
                                            $timeSlots
                                            as $timeSlot
                                        ): ?>

                                            <?php

                                            $startTime =
                                                substr(
                                                    $timeSlot['start_time'],
                                                    0,
                                                    5
                                                );

                                            $endTime =
                                                substr(
                                                    $timeSlot['end_time'],
                                                    0,
                                                    5
                                                );

                                            $startDateTime =
                                                new DateTime(
                                                    '2000-01-01 ' .
                                                    $startTime
                                                );

                                            $endDateTime =
                                                new DateTime(
                                                    '2000-01-01 ' .
                                                    $endTime
                                                );

                                            $durationMinutes =
                                                (
                                                    $endDateTime->getTimestamp() -
                                                    $startDateTime->getTimestamp()
                                                ) / 60;

                                            $durationHours =
                                                floor(
                                                    $durationMinutes / 60
                                                );

                                            $remainingMinutes =
                                                $durationMinutes % 60;

                                            if (
                                                $durationHours > 0 &&
                                                $remainingMinutes > 0
                                            ) {

                                                $durationText =
                                                    $durationHours .
                                                    ' hr ' .
                                                    $remainingMinutes .
                                                    ' min';

                                            } elseif (
                                                $durationHours > 0
                                            ) {

                                                $durationText =
                                                    $durationHours .
                                                    ' hr';

                                            } else {

                                                $durationText =
                                                    $remainingMinutes .
                                                    ' min';
                                            }

                                            $statusClass =
                                                strtolower(
                                                    $timeSlot['status']
                                                );

                                            $statusText =
                                                ucfirst(
                                                    strtolower(
                                                        $timeSlot['status']
                                                    )
                                                );

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
                                                            $timeSlot[
                                                                'day_of_week'
                                                            ],

                                                            $startTime,

                                                            $endTime,

                                                            $statusText
                                                        ]
                                                    )
                                                );

                                            ?>

                                            <tr
                                                data-time-slot-row="1"
                                                data-day="<?= htmlspecialchars(
                                                    $timeSlot['day_of_week']
                                                ) ?>"
                                                data-status="<?= htmlspecialchars(
                                                    $timeSlot['status']
                                                ) ?>"
                                                data-search="<?= htmlspecialchars(
                                                    $searchData
                                                ) ?>"
                                            >

                                                <!-- DAY -->

                                                <td>

                                                    <span
                                                        class="day-badge"
                                                    >

                                                        <i class="bi bi-calendar-day"></i>

                                                        <?= htmlspecialchars(
                                                            ucfirst(
                                                                strtolower(
                                                                    $timeSlot[
                                                                        'day_of_week'
                                                                    ]
                                                                )
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- START TIME -->

                                                <td>

                                                    <span
                                                        class="time-display"
                                                    >

                                                        <i class="bi bi-clock"></i>

                                                        <?= htmlspecialchars(
                                                            date(
                                                                'h:i A',
                                                                strtotime(
                                                                    $startTime
                                                                )
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- END TIME -->

                                                <td>

                                                    <span
                                                        class="time-display"
                                                    >

                                                        <i class="bi bi-clock-history"></i>

                                                        <?= htmlspecialchars(
                                                            date(
                                                                'h:i A',
                                                                strtotime(
                                                                    $endTime
                                                                )
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- DURATION -->

                                                <td>

                                                    <span
                                                        style="
                                                            color:#495057;
                                                            font-size:12px;
                                                            font-weight:600;
                                                        "
                                                    >

                                                        <?= htmlspecialchars(
                                                            $durationText
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- STATUS -->

                                                <td>

                                                    <span
                                                        class="status-badge <?= htmlspecialchars(
                                                            $statusClass
                                                        ) ?>"
                                                    >

                                                        <span
                                                            class="status-dot"
                                                        ></span>

                                                        <?= htmlspecialchars(
                                                            $statusText
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- ACTIONS -->

                                                <td>

                                                    <div
                                                        class="time-slot-actions"
                                                    >

                                                        <!-- VIEW -->

                                                        <button
                                                            type="button"
                                                            class="time-slot-action-btn view"
                                                            title="View"
                                                            onclick='viewTimeSlot(<?= json_encode(
                                                                $timeSlot,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i
                                                                class="bi bi-eye"
                                                            ></i>

                                                        </button>


                                                        <!-- EDIT -->

                                                        <button
                                                            type="button"
                                                            class="time-slot-action-btn edit"
                                                            title="Edit"
                                                            onclick='editTimeSlot(<?= json_encode(
                                                                $timeSlot,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i
                                                                class="bi bi-pencil"
                                                            ></i>

                                                        </button>


                                                        <?php if (
                                                            $timeSlot[
                                                                'status'
                                                            ] === 'AVAILABLE'
                                                        ): ?>

                                                            <!-- UNAVAILABLE -->

                                                            <button
                                                                type="button"
                                                                class="time-slot-action-btn unavailable"
                                                                title="Mark Unavailable"
                                                                onclick='changeTimeSlotStatus(
                                                                    <?= json_encode(
                                                                        $timeSlot,
                                                                        JSON_HEX_TAG |
                                                                        JSON_HEX_APOS |
                                                                        JSON_HEX_QUOT |
                                                                        JSON_HEX_AMP
                                                                    ) ?>,
                                                                    "unavailable"
                                                                )'
                                                            >

                                                                <i
                                                                    class="bi bi-slash-circle"
                                                                ></i>

                                                            </button>

                                                        <?php else: ?>

                                                            <!-- AVAILABLE -->

                                                            <button
                                                                type="button"
                                                                class="time-slot-action-btn available"
                                                                title="Mark Available"
                                                                onclick='changeTimeSlotStatus(
                                                                    <?= json_encode(
                                                                        $timeSlot,
                                                                        JSON_HEX_TAG |
                                                                        JSON_HEX_APOS |
                                                                        JSON_HEX_QUOT |
                                                                        JSON_HEX_AMP
                                                                    ) ?>,
                                                                    "available"
                                                                )'
                                                            >

                                                                <i
                                                                    class="bi bi-check-circle"
                                                                ></i>

                                                            </button>

                                                        <?php endif; ?>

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
                            class="time-slot-pagination-wrapper"
                        >

                            <div
                                id="timeSlotPaginationInfo"
                                class="time-slot-pagination-info"
                            ></div>

                            <div
                                id="timeSlotPagination"
                                class="time-slot-pagination"
                            ></div>

                        </div>


                        <!-- =================================================
                             EMPTY STATE
                        ================================================== -->

                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-clock-history"></i>

                            <h5>
                                No Time Slots Found
                            </h5>

                            <p>
                                No time slots match your current search or filter.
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
    id="timeSlotModalOverlay"
    class="time-slot-modal-overlay"
>

    <div class="time-slot-modal">

        <div class="time-slot-modal-header">

            <div>

                <h5
                    class="time-slot-modal-title"
                    id="timeSlotModalTitle"
                >
                    Add Time Slot
                </h5>

                <p class="time-slot-modal-subtitle">
                    Configure the day and time period.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeTimeSlotModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="time-slot-modal-body">

            <form
                id="timeSlotForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="timeSlotId"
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


                    <!-- DAY -->

                    <div class="col-12">

                        <label
                            class="form-label"
                            for="dayOfWeek"
                        >
                            Day of Week
                        </label>

                        <select
                            id="dayOfWeek"
                            name="day_of_week"
                            class="form-select"
                            required
                        >

                            <option
                                value=""
                                selected
                                disabled
                            >
                                Select Day
                            </option>

                            <?php foreach (
                                $daysOfWeek
                                as $day
                            ): ?>

                                <option
                                    value="<?= htmlspecialchars($day) ?>"
                                >

                                    <?= htmlspecialchars(
                                        ucfirst(
                                            strtolower($day)
                                        )
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- START TIME -->

                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="startTime"
                        >
                            Start Time
                        </label>

                        <input
                            type="time"
                            id="startTime"
                            name="start_time"
                            class="form-control"
                            required
                        >

                    </div>


                    <!-- END TIME -->

                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="endTime"
                        >
                            End Time
                        </label>

                        <input
                            type="time"
                            id="endTime"
                            name="end_time"
                            class="form-control"
                            required
                        >

                    </div>


                    <!-- STATUS -->

                    <div class="col-12">

                        <label
                            class="form-label"
                            for="timeSlotStatus"
                        >
                            Status
                        </label>

                        <select
                            id="timeSlotStatus"
                            name="status"
                            class="form-select"
                            required
                        >

                            <option value="AVAILABLE">
                                Available
                            </option>

                            <option value="UNAVAILABLE">
                                Unavailable
                            </option>

                        </select>

                    </div>

                </div>

            </form>

        </div>


        <div class="time-slot-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelTimeSlotModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="timeSlotForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Time Slot

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW MODAL
====================================================== -->

<div
    id="viewTimeSlotModalOverlay"
    class="time-slot-modal-overlay"
>

    <div class="time-slot-modal">

        <div class="time-slot-modal-header">

            <div>

                <h5 class="time-slot-modal-title">
                    Time Slot Information
                </h5>

                <p class="time-slot-modal-subtitle">
                    View time slot details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewTimeSlotModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="time-slot-modal-body">

            <div class="row g-3">


                <!-- DAY -->

                <div class="col-12">

                    <label class="form-label">
                        Day of Week
                    </label>

                    <div
                        class="view-time-slot-value"
                        id="viewDayOfWeek"
                    >
                        —
                    </div>

                </div>


                <!-- START -->

                <div class="col-md-6">

                    <label class="form-label">
                        Start Time
                    </label>

                    <div
                        class="view-time-slot-value"
                        id="viewStartTime"
                    >
                        —
                    </div>

                </div>


                <!-- END -->

                <div class="col-md-6">

                    <label class="form-label">
                        End Time
                    </label>

                    <div
                        class="view-time-slot-value"
                        id="viewEndTime"
                    >
                        —
                    </div>

                </div>


                <!-- DURATION -->

                <div class="col-md-6">

                    <label class="form-label">
                        Duration
                    </label>

                    <div
                        class="view-time-slot-value"
                        id="viewDuration"
                    >
                        —
                    </div>

                </div>


                <!-- STATUS -->

                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        id="viewTimeSlotStatus"
                        style="
                            min-height:42px;
                            display:flex;
                            align-items:center;
                        "
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="time-slot-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewTimeSlotModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     STATUS CONFIRMATION MODAL
====================================================== -->

<div
    id="statusTimeSlotModalOverlay"
    class="time-slot-modal-overlay"
>

    <div
        class="time-slot-modal confirm-time-slot-modal"
    >

        <div class="time-slot-modal-header">

            <div>

                <h5
                    class="time-slot-modal-title"
                    id="statusConfirmTitle"
                >
                    Change Time Slot Status
                </h5>

                <p class="time-slot-modal-subtitle">
                    Confirm the status change.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeStatusTimeSlotModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="time-slot-modal-body">

            <div class="confirm-content">

                <div
                    class="confirm-icon"
                    id="statusConfirmIcon"
                >

                    <i
                        class="bi bi-exclamation-triangle"
                    ></i>

                </div>


                <div class="confirm-text">

                    <h5 id="statusConfirmHeading">
                        Change status?
                    </h5>

                    <p>
                        You are about to change the status of:
                    </p>

                    <div
                        id="statusConfirmTimeSlotName"
                        class="confirm-time-slot-name"
                    >
                        —
                    </div>

                    <p id="statusConfirmDescription">
                        This will change the availability of this time slot.
                    </p>

                </div>

            </div>

        </div>


        <div class="time-slot-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelStatusTimeSlotModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmStatusTimeSlotBtn"
            >

                <i
                    class="bi bi-check-lg me-1"
                ></i>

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


<!-- =====================================================
     VENDOR JS
====================================================== -->

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../js/main.min.js?v=2"></script>


<script>

// =====================================================
// GLOBAL STATUS CHANGE DATA
// =====================================================

let timeSlotToChange = null;

let timeSlotChangeAction = null;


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

    toast.classList.add(
        "hide"
    );

    setTimeout(
        function () {

            if (toast) {

                toast.remove();

            }

        },
        300
    );
}


// =====================================================
// FORMAT TIME
// =====================================================

function formatTime(
    timeString
) {

    if (!timeString) {

        return "—";

    }

    const parts =
        timeString.split(":");

    if (
        parts.length < 2
    ) {

        return timeString;

    }

    let hour =
        parseInt(
            parts[0],
            10
        );

    const minute =
        parts[1];

    const ampm =
        hour >= 12
            ? "PM"
            : "AM";

    hour =
        hour % 12;

    if (
        hour === 0
    ) {

        hour = 12;

    }

    return (
        String(hour).padStart(2, "0") +
        ":" +
        minute +
        " " +
        ampm
    );

}


// =====================================================
// CALCULATE DURATION
// =====================================================

function calculateDuration(
    startTime,
    endTime
) {

    if (
        !startTime ||
        !endTime
    ) {

        return "—";

    }

    const startParts =
        startTime.split(":");

    const endParts =
        endTime.split(":");


    const startMinutes =
        (
            parseInt(
                startParts[0],
                10
            ) * 60
        ) +
        parseInt(
            startParts[1],
            10
        );


    const endMinutes =
        (
            parseInt(
                endParts[0],
                10
            ) * 60
        ) +
        parseInt(
            endParts[1],
            10
        );


    const difference =
        endMinutes -
        startMinutes;


    if (
        difference <= 0
    ) {

        return "—";

    }


    const hours =
        Math.floor(
            difference / 60
        );


    const minutes =
        difference % 60;


    if (
        hours > 0 &&
        minutes > 0
    ) {

        return (
            hours +
            " hr " +
            minutes +
            " min"
        );

    }


    if (
        hours > 0
    ) {

        return (
            hours +
            " hr"
        );

    }


    return (
        minutes +
        " min"
    );

}


// =====================================================
// STATUS HTML
// =====================================================

function getTimeSlotStatusHtml(
    status
) {

    status =
        status ||
        "AVAILABLE";


    const statusClass =
        status.toLowerCase();


    const statusText =
        status === "AVAILABLE"
            ? "Available"
            : "Unavailable";


    return `
        <span class="status-badge ${statusClass}">
            <span class="status-dot"></span>
            ${statusText}
        </span>
    `;

}


// =====================================================
// VIEW TIME SLOT
// =====================================================

function viewTimeSlot(
    timeSlot
) {

    document.getElementById(
        "viewDayOfWeek"
    ).textContent =
        capitalizeDay(
            timeSlot.day_of_week
        );


    document.getElementById(
        "viewStartTime"
    ).textContent =
        formatTime(
            timeSlot.start_time
        );


    document.getElementById(
        "viewEndTime"
    ).textContent =
        formatTime(
            timeSlot.end_time
        );


    document.getElementById(
        "viewDuration"
    ).textContent =
        calculateDuration(
            timeSlot.start_time,
            timeSlot.end_time
        );


    document.getElementById(
        "viewTimeSlotStatus"
    ).innerHTML =
        getTimeSlotStatusHtml(
            timeSlot.status
        );


    document.getElementById(
        "viewTimeSlotModalOverlay"
    ).classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CAPITALIZE DAY
// =====================================================

function capitalizeDay(
    day
) {

    if (!day) {

        return "—";

    }

    return (
        day.charAt(0).toUpperCase() +
        day.slice(1).toLowerCase()
    );

}


// =====================================================
// EDIT TIME SLOT
// =====================================================

function editTimeSlot(
    timeSlot
) {

    document.getElementById(
        "timeSlotId"
    ).value =
        timeSlot.id || "";


    document.getElementById(
        "formAction"
    ).value =
        "edit";


    document.getElementById(
        "dayOfWeek"
    ).value =
        timeSlot.day_of_week || "";


    document.getElementById(
        "startTime"
    ).value =
        timeSlot.start_time
            ? timeSlot.start_time.substring(
                0,
                5
            )
            : "";


    document.getElementById(
        "endTime"
    ).value =
        timeSlot.end_time
            ? timeSlot.end_time.substring(
                0,
                5
            )
            : "";


    document.getElementById(
        "timeSlotStatus"
    ).value =
        timeSlot.status ||
        "AVAILABLE";


    document.getElementById(
        "timeSlotModalTitle"
    ).textContent =
        "Edit Time Slot";


    document.getElementById(
        "timeSlotModalOverlay"
    ).classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CHANGE TIME SLOT STATUS
// =====================================================

function changeTimeSlotStatus(
    timeSlot,
    action
) {

    timeSlotToChange =
        timeSlot;

    timeSlotChangeAction =
        action;


    const overlay =
        document.getElementById(
            "statusTimeSlotModalOverlay"
        );


    const title =
        document.getElementById(
            "statusConfirmTitle"
        );


    const heading =
        document.getElementById(
            "statusConfirmHeading"
        );


    const description =
        document.getElementById(
            "statusConfirmDescription"
        );


    const icon =
        document.getElementById(
            "statusConfirmIcon"
        );


    const confirmButton =
        document.getElementById(
            "confirmStatusTimeSlotBtn"
        );


    document.getElementById(
        "statusConfirmTimeSlotName"
    ).textContent =
        capitalizeDay(
            timeSlot.day_of_week
        ) +
        " • " +
        formatTime(
            timeSlot.start_time
        ) +
        " - " +
        formatTime(
            timeSlot.end_time
        );


    if (
        action === "unavailable"
    ) {

        title.textContent =
            "Mark Time Slot Unavailable";

        heading.textContent =
            "Mark this time slot unavailable?";

        description.textContent =
            "This time slot will no longer be available for scheduling.";

        icon.classList.remove(
            "available-icon"
        );

        icon.innerHTML =
            '<i class="bi bi-exclamation-triangle"></i>';

        confirmButton.className =
            "btn btn-danger btn-modal";

        confirmButton.innerHTML =
            '<i class="bi bi-slash-circle me-1"></i> Mark Unavailable';

    } else {

        title.textContent =
            "Mark Time Slot Available";

        heading.textContent =
            "Make this time slot available?";

        description.textContent =
            "This time slot will become available for scheduling again.";

        icon.classList.add(
            "available-icon"
        );

        icon.innerHTML =
            '<i class="bi bi-check-circle"></i>';

        confirmButton.className =
            "btn btn-success btn-modal";

        confirmButton.innerHTML =
            '<i class="bi bi-check-lg me-1"></i> Make Available';

    }


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// DOM READY
// =====================================================

document.addEventListener(
    "DOMContentLoaded",
    function () {

        // =================================================
        // ELEMENTS
        // =================================================

        const modalOverlay =
            document.getElementById(
                "timeSlotModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addTimeSlotBtn"
            );


        const closeButton =
            document.getElementById(
                "closeTimeSlotModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelTimeSlotModal"
            );


        const form =
            document.getElementById(
                "timeSlotForm"
            );


        const searchInput =
            document.getElementById(
                "timeSlotSearch"
            );


        const dayFilter =
            document.getElementById(
                "dayFilter"
            );


        const statusFilter =
            document.getElementById(
                "statusFilter"
            );


        const tableBody =
            document.getElementById(
                "timeSlotTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        const pagination =
            document.getElementById(
                "timeSlotPagination"
            );


        const paginationInfo =
            document.getElementById(
                "timeSlotPaginationInfo"
            );


        const viewOverlay =
            document.getElementById(
                "viewTimeSlotModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewTimeSlotModal"
            );


        const closeViewBottomButton =
            document.getElementById(
                "closeViewTimeSlotModalButton"
            );


        const statusOverlay =
            document.getElementById(
                "statusTimeSlotModalOverlay"
            );


        const closeStatusButton =
            document.getElementById(
                "closeStatusTimeSlotModal"
            );


        const cancelStatusButton =
            document.getElementById(
                "cancelStatusTimeSlotModal"
            );


        const confirmStatusButton =
            document.getElementById(
                "confirmStatusTimeSlotBtn"
            );


        const modalTitle =
            document.getElementById(
                "timeSlotModalTitle"
            );


        const ROWS_PER_PAGE =
            10;


        let currentPage =
            1;


        // =================================================
        // TOAST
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
        // OPEN ADD MODAL
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                form.reset();


                document.getElementById(
                    "timeSlotId"
                ).value =
                    "";


                document.getElementById(
                    "formAction"
                ).value =
                    "add";


                document.getElementById(
                    "timeSlotStatus"
                ).value =
                    "AVAILABLE";


                modalTitle.textContent =
                    "Add Time Slot";


                modalOverlay.classList.add(
                    "show"
                );


                document.body.style.overflow =
                    "hidden";

            }
        );


        // =================================================
        // CLOSE ADD / EDIT MODAL
        // =================================================

        function closeTimeSlotModal() {

            modalOverlay.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            form.reset();


            document.getElementById(
                "timeSlotId"
            ).value =
                "";


            document.getElementById(
                "formAction"
            ).value =
                "add";


            document.getElementById(
                "timeSlotStatus"
            ).value =
                "AVAILABLE";


            modalTitle.textContent =
                "Add Time Slot";

        }


        closeButton.addEventListener(
            "click",
            closeTimeSlotModal
        );


        cancelButton.addEventListener(
            "click",
            closeTimeSlotModal
        );


        modalOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    modalOverlay
                ) {

                    closeTimeSlotModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL
        // =================================================

        function closeViewModal() {

            viewOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

        }


        closeViewButton.addEventListener(
            "click",
            closeViewModal
        );


        closeViewBottomButton.addEventListener(
            "click",
            closeViewModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    viewOverlay
                ) {

                    closeViewModal();

                }

            }
        );


        // =================================================
        // STATUS MODAL
        // =================================================

        function closeStatusModal() {

            statusOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

            timeSlotToChange =
                null;

            timeSlotChangeAction =
                null;

        }


        closeStatusButton.addEventListener(
            "click",
            closeStatusModal
        );


        cancelStatusButton.addEventListener(
            "click",
            closeStatusModal
        );


        statusOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    statusOverlay
                ) {

                    closeStatusModal();

                }

            }
        );


        // =================================================
        // CONFIRM STATUS CHANGE
        // =================================================

        confirmStatusButton.addEventListener(
            "click",
            function () {

                if (
                    !timeSlotToChange ||
                    !timeSlotChangeAction
                ) {

                    return;

                }


                const formElement =
                    document.createElement(
                        "form"
                    );


                formElement.method =
                    "POST";


                formElement.action =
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
                    timeSlotChangeAction;


                const idInput =
                    document.createElement(
                        "input"
                    );


                idInput.type =
                    "hidden";


                idInput.name =
                    "id";


                idInput.value =
                    timeSlotToChange.id;


                formElement.appendChild(
                    actionInput
                );


                formElement.appendChild(
                    idInput
                );


                document.body.appendChild(
                    formElement
                );


                formElement.submit();

            }
        );


        // =================================================
        // FORM VALIDATION
        // =================================================

        form.addEventListener(
            "submit",
            function (event) {

                const startTime =
                    document.getElementById(
                        "startTime"
                    ).value;


                const endTime =
                    document.getElementById(
                        "endTime"
                    ).value;


                if (
                    startTime &&
                    endTime &&
                    endTime <= startTime
                ) {

                    event.preventDefault();

                    alert(
                        "End time must be later than the start time."
                    );

                    return;

                }

            }
        );


        // =================================================
        // GET ROWS
        // =================================================

        function getTimeSlotRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-time-slot-row="1"]'
                )
            );

        }


        // =================================================
        // FILTER ROWS
        // =================================================

        function getFilteredTimeSlotRows() {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const selectedDay =
                dayFilter.value;


            const selectedStatus =
                statusFilter.value;


            return getTimeSlotRows()
                .filter(
                    function (row) {

                        const searchData =
                            (
                                row.dataset.search ||
                                ""
                            )
                            .toLowerCase()
                            .trim();


                        const rowDay =
                            row.dataset.day ||
                            "";


                        const rowStatus =
                            row.dataset.status ||
                            "";


                        const matchesSearch =
                            searchValue === "" ||
                            searchData.includes(
                                searchValue
                            );


                        const matchesDay =
                            selectedDay === "ALL" ||
                            rowDay === selectedDay;


                        const matchesStatus =
                            selectedStatus === "ALL" ||
                            rowStatus === selectedStatus;


                        return (
                            matchesSearch &&
                            matchesDay &&
                            matchesStatus
                        );

                    }
                );

        }


        // =================================================
        // CREATE PAGE BUTTON
        // =================================================

        function createPageButton(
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
                "time-slot-page-btn";


            if (active) {

                button.classList.add(
                    "active"
                );

            }


            button.textContent =
                label;


            button.disabled =
                disabled;


            if (title) {

                button.title =
                    title;

            }


            if (
                !disabled &&
                !active
            ) {

                button.addEventListener(
                    "click",
                    function () {

                        currentPage =
                            page;

                        renderTimeSlots();

                    }
                );

            }


            return button;

        }


        // =================================================
        // ADD PAGE BUTTON
        // =================================================

        function addPageButton(
            container,
            page,
            label = page,
            active = false
        ) {

            container.appendChild(
                createPageButton(
                    label,
                    page,
                    false,
                    active
                )
            );

        }


        // =================================================
        // ELLIPSIS
        // =================================================

        function addEllipsis(
            container
        ) {

            const span =
                document.createElement(
                    "span"
                );


            span.className =
                "time-slot-page-ellipsis";


            span.textContent =
                "...";


            container.appendChild(
                span
            );

        }


        // =================================================
        // RENDER PAGINATION
        // =================================================

        function renderPagination(
            totalRows,
            totalPages,
            startIndex,
            endIndex
        ) {

            pagination.innerHTML =
                "";


            if (
                totalRows === 0
            ) {

                paginationInfo.textContent =
                    "";

                return;

            }


            paginationInfo.textContent =
                "Showing " +
                (startIndex + 1) +
                " to " +
                endIndex +
                " of " +
                totalRows +
                " time slots";


            if (
                totalPages <= 1
            ) {

                return;

            }


            // -----------------------------------------
            // PREVIOUS
            // -----------------------------------------

            pagination.appendChild(
                createPageButton(
                    "‹",
                    currentPage - 1,
                    currentPage === 1,
                    false,
                    "Previous"
                )
            );


            // -----------------------------------------
            // PAGE NUMBERS
            // -----------------------------------------

            if (
                totalPages <= 7
            ) {

                for (
                    let page = 1;
                    page <= totalPages;
                    page++
                ) {

                    addPageButton(
                        pagination,
                        page,
                        page,
                        page === currentPage
                    );

                }

            } else {

                addPageButton(
                    pagination,
                    1,
                    1,
                    currentPage === 1
                );


                if (
                    currentPage > 4
                ) {

                    addEllipsis(
                        pagination
                    );

                }


                const startPage =
                    Math.max(
                        2,
                        currentPage - 1
                    );


                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentPage + 1
                    );


                for (
                    let page = startPage;
                    page <= endPage;
                    page++
                ) {

                    addPageButton(
                        pagination,
                        page,
                        page,
                        page === currentPage
                    );

                }


                if (
                    currentPage <
                    totalPages - 3
                ) {

                    addEllipsis(
                        pagination
                    );

                }


                addPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentPage === totalPages
                );

            }


            // -----------------------------------------
            // NEXT
            // -----------------------------------------

            pagination.appendChild(
                createPageButton(
                    "›",
                    currentPage + 1,
                    currentPage === totalPages,
                    false,
                    "Next"
                )
            );

        }


        // =================================================
        // RENDER TIME SLOTS
        // =================================================

        function renderTimeSlots() {

            const allRows =
                getTimeSlotRows();


            const filteredRows =
                getFilteredTimeSlotRows();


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
                currentPage >
                totalPages
            ) {

                currentPage =
                    totalPages;

            }


            const startIndex =
                (
                    currentPage - 1
                ) *
                ROWS_PER_PAGE;


            const endIndex =
                Math.min(
                    startIndex +
                    ROWS_PER_PAGE,
                    totalRows
                );


            const visibleRows =
                filteredRows.slice(
                    startIndex,
                    endIndex
                );


            // -----------------------------------------
            // HIDE ALL
            // -----------------------------------------

            allRows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );


            // -----------------------------------------
            // SHOW CURRENT PAGE
            // -----------------------------------------

            visibleRows.forEach(
                function (row) {

                    row.style.display =
                        "";

                }
            );


            // -----------------------------------------
            // HIDE ORIGINAL EMPTY ROW
            // -----------------------------------------

            const noTimeSlotsRow =
                document.getElementById(
                    "noTimeSlotsRow"
                );


            if (
                noTimeSlotsRow
            ) {

                noTimeSlotsRow.style.display =
                    "none";

            }


            // -----------------------------------------
            // EMPTY STATE
            // -----------------------------------------

            if (
                totalRows === 0
            ) {

                emptyState.style.display =
                    "block";

            } else {

                emptyState.style.display =
                    "none";

            }


            // -----------------------------------------
            // PAGINATION
            // -----------------------------------------

            renderPagination(
                totalRows,
                totalPages,
                startIndex,
                endIndex
            );

        }


        // =================================================
        // SEARCH
        // =================================================

        searchInput.addEventListener(
            "input",
            function () {

                currentPage =
                    1;

                renderTimeSlots();

            }
        );


        // =================================================
        // DAY FILTER
        // =================================================

        dayFilter.addEventListener(
            "change",
            function () {

                currentPage =
                    1;

                renderTimeSlots();

            }
        );


        // =================================================
        // STATUS FILTER
        // =================================================

        statusFilter.addEventListener(
            "change",
            function () {

                currentPage =
                    1;

                renderTimeSlots();

            }
        );


        // =================================================
        // ESC KEY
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
                    modalOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeTimeSlotModal();

                    return;

                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewModal();

                    return;

                }


                if (
                    statusOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeStatusModal();

                }

            }
        );


        // =================================================
        // INITIAL RENDER
        // =================================================

        renderTimeSlots();

    }
);

</script>

</body>

</html>
