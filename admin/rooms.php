<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/room-code.php';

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

// =====================================================
// READ ONE-TIME FLASH MESSAGE
// =====================================================

if (isset($_SESSION['room_flash_message'])) {

    $message =
        $_SESSION['room_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['room_flash_message']['type'] ?? 'success';

    unset($_SESSION['room_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setRoomFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['room_flash_message'] = [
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
        // ADD ROOM
        // =================================================

        if ($action === 'add') {

            $roomCode = normalizeRoomCode(
                (string)($_POST['room_code'] ?? '')
            );

            $roomName = trim(
                $_POST['room_name'] ?? ''
            );

            $building = trim(
                $_POST['building'] ?? ''
            );

            $floor = trim(
                $_POST['floor'] ?? ''
            );

            $roomType = strtoupper(
                trim($_POST['room_type'] ?? 'CLASSROOM')
            );

            $capacity = intval(
                $_POST['capacity'] ?? 0
            );

            $equipment = trim(
                $_POST['equipment'] ?? ''
            );

            $status = strtoupper(
                trim($_POST['status'] ?? 'AVAILABLE')
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if (
                $roomCode === '' ||
                $roomName === '' ||
                $roomType === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            if (
                !in_array(
                    $roomType,
                    [
                        'CLASSROOM',
                        'LABORATORY',
                        'SPECIAL'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid room type.'
                );
            }

            if (
                !in_array(
                    $status,
                    [
                        'AVAILABLE',
                        'UNAVAILABLE',
                        'MAINTENANCE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid room status.'
                );
            }

            if ($capacity < 0) {

                throw new Exception(
                    'Room capacity cannot be negative.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE ROOM CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM rooms
                 WHERE room_code = ?
                 LIMIT 1"
            );

            $check->execute([
                $roomCode
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Room Code already exists.'
                );
            }

            // ---------------------------------------------
            // INSERT ROOM
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "INSERT INTO rooms
                (
                    room_code,
                    room_name,
                    building,
                    floor,
                    room_type,
                    capacity,
                    equipment,
                    status
                )
                VALUES
                (
                    :room_code,
                    :room_name,
                    :building,
                    :floor,
                    :room_type,
                    :capacity,
                    :equipment,
                    :status
                )"
            );

            $stmt->execute([
                ':room_code' => $roomCode,
                ':room_name' => $roomName,
                ':building' => $building !== '' ? $building : null,
                ':floor' => $floor !== '' ? $floor : null,
                ':room_type' => $roomType,
                ':capacity' => $capacity,
                ':equipment' => $equipment !== '' ? $equipment : null,
                ':status' => $status
            ]);

            setRoomFlashMessage(
                'Room successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // EDIT ROOM
        // =================================================

        elseif ($action === 'edit') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $roomCode = normalizeRoomCode(
                (string)($_POST['room_code'] ?? '')
            );

            $roomName = trim(
                $_POST['room_name'] ?? ''
            );

            $building = trim(
                $_POST['building'] ?? ''
            );

            $floor = trim(
                $_POST['floor'] ?? ''
            );

            $roomType = strtoupper(
                trim($_POST['room_type'] ?? 'CLASSROOM')
            );

            $capacity = intval(
                $_POST['capacity'] ?? 0
            );

            $equipment = trim(
                $_POST['equipment'] ?? ''
            );

            $status = strtoupper(
                trim($_POST['status'] ?? 'AVAILABLE')
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid room.'
                );
            }

            if (
                $roomCode === '' ||
                $roomName === '' ||
                $roomType === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            if (
                !in_array(
                    $roomType,
                    [
                        'CLASSROOM',
                        'LABORATORY',
                        'SPECIAL'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid room type.'
                );
            }

            if (
                !in_array(
                    $status,
                    [
                        'AVAILABLE',
                        'UNAVAILABLE',
                        'MAINTENANCE'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid room status.'
                );
            }

            if ($capacity < 0) {

                throw new Exception(
                    'Room capacity cannot be negative.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE ROOM CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM rooms
                 WHERE room_code = ?
                 AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $roomCode,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another room already uses this Room Code.'
                );
            }

            // ---------------------------------------------
            // UPDATE ROOM
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE rooms
                 SET
                    room_code = :room_code,
                    room_name = :room_name,
                    building = :building,
                    floor = :floor,
                    room_type = :room_type,
                    capacity = :capacity,
                    equipment = :equipment,
                    status = :status
                 WHERE id = :id"
            );

            $stmt->execute([
                ':room_code' => $roomCode,
                ':room_name' => $roomName,
                ':building' => $building !== '' ? $building : null,
                ':floor' => $floor !== '' ? $floor : null,
                ':room_type' => $roomType,
                ':capacity' => $capacity,
                ':equipment' => $equipment !== '' ? $equipment : null,
                ':status' => $status,
                ':id' => $id
            ]);

            setRoomFlashMessage(
                'Room successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // DELETE / DEACTIVATE ROOM
        // =================================================

        elseif ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid room.'
                );
            }

            $stmt = $pdo->prepare(
                "UPDATE rooms
                 SET status = 'UNAVAILABLE'
                 WHERE id = ?"
            );

            $stmt->execute([
                $id
            ]);

            setRoomFlashMessage(
                'Room has been marked as unavailable.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

    } catch (PDOException $e) {

        setRoomFlashMessage(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;

    } catch (Exception $e) {

        setRoomFlashMessage(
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
// FETCH ROOMS
// =====================================================

$rooms = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            room_code,
            room_name,
            building,
            floor,
            room_type,
            capacity,
            equipment,
            status,
            created_at
         FROM rooms
         ORDER BY room_name ASC"
    );

    $rooms =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load rooms from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $rooms = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalRooms = count($rooms);

$availableRooms = 0;
$unavailableRooms = 0;
$maintenanceRooms = 0;

foreach ($rooms as $room) {

    switch ($room['status']) {

        case 'AVAILABLE':
            $availableRooms++;
            break;

        case 'UNAVAILABLE':
            $unavailableRooms++;
            break;

        case 'MAINTENANCE':
            $maintenanceRooms++;
            break;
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
        Rooms / Laboratories Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Rooms and Laboratories Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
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

        .room-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .room-card .card-body {
            padding: 24px;
        }

        .room-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .room-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .room-search {
            position: relative;
            min-width: 280px;
        }

        .room-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .room-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .room-search input:focus {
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

        .btn-add-room {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-room i {
            font-size: 18px;
        }

        .room-table {
            margin-bottom: 0;
        }

        .room-table thead th {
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

        .room-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .room-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .room-table tbody tr:hover {
            background: #fafcff;
        }

        .room-code {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 11px;
            font-weight: 700;
        }

        .room-name {
            font-weight: 700;
            color: #012970;
        }

        .room-location {
            color: #6c757d;
            font-size: 11px;
            margin-top: 2px;
        }

        .room-type-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }

        .room-type-badge.classroom {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .room-type-badge.laboratory {
            background: #f3eaff;
            color: #6f42c1;
        }

        .room-type-badge.special {
            background: #fff7df;
            color: #b58100;
        }

        .capacity-text {
            font-weight: 700;
            color: #012970;
        }

        .equipment-text {
            color: #6c757d;
            font-size: 11px;
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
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

        .status-badge.available {
            background: #e9f8f0;
            color: #198754;
        }

        .status-badge.unavailable {
            background: #f1f3f5;
            color: #6c757d;
        }

        .status-badge.maintenance {
            background: #fff3cd;
            color: #b58100;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .room-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .room-action-btn {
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

        .room-action-btn:hover {
            transform: translateY(-1px);
        }

        .room-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .room-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .room-action-btn.delete:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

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
           ROOM PAGINATION
        ===================================================== */

        .room-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .room-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .room-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .room-page-btn {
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

        .room-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .room-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .room-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .room-page-ellipsis {
            min-width: 28px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        /* =====================================================
           GENERAL MODAL
        ===================================================== */

        .room-modal-overlay {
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

        .room-modal-overlay.show {
            display: flex;
        }

        .room-modal {
            width: 100%;
            max-width: 700px;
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

        .room-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .room-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .room-modal-subtitle {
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

        .room-modal-body {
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

        .room-modal-footer {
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
           VIEW ROOM MODAL
        ===================================================== */

        .view-room-modal {
            max-width: 700px;
        }

        .view-room-value {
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

        .view-room-description {
            min-height: 80px;
            padding: 12px 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #f8faff;
            color: #495057;
            font-size: 13px;
            line-height: 1.6;
            white-space: pre-wrap;
        }

        /* =====================================================
           DELETE CONFIRMATION MODAL
        ===================================================== */

        .delete-confirm-modal {
            max-width: 500px;
        }

        .delete-confirm-content {
            display: flex;
            align-items: flex-start;
            gap: 18px;
        }

        .delete-confirm-icon {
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

        .delete-confirm-text {
            flex: 1;
        }

        .delete-confirm-text h5 {
            margin: 0 0 6px;
            color: #012970;
            font-size: 16px;
            font-weight: 700;
        }

        .delete-confirm-text p {
            margin: 0 0 8px;
            color: #6c757d;
            font-size: 13px;
            line-height: 1.5;
        }

        .delete-room-name {
            display: inline-block;
            padding: 7px 10px;
            margin-bottom: 10px;
            border-radius: 7px;
            background: #eaf2ff;
            color: #012970;
            font-size: 13px;
            font-weight: 700;
        }

        .delete-warning-text {
            margin-top: 5px !important;
            font-size: 12px !important;
        }

        .delete-warning-text strong {
            color: #dc3545;
        }

        /* =====================================================
           BOTTOM-RIGHT TOAST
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

            .room-pagination-wrapper {
                justify-content: center;
            }

            .room-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .room-toolbar {
                align-items: stretch;
            }

            .room-toolbar-left {
                width: 100%;
            }

            .room-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .btn-add-room {
                width: 100%;
                justify-content: center;
            }

            .room-card .card-body {
                padding: 16px;
            }

            .room-table-wrapper {
                overflow-x: auto;
            }

            .room-table {
                min-width: 1050px;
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
            Rooms / Laboratories
        </h1>

        <nav>

            <ol class="breadcrumb">

                <li class="breadcrumb-item">

                    <a href="dashboard.php">
                        Home
                    </a>

                </li>

                <li class="breadcrumb-item">
                    Facilities
                </li>

                <li class="breadcrumb-item active">

                    <a href="rooms.php">
                        Rooms / Laboratories
                    </a>

                </li>

            </ol>

        </nav>

    </div>


    <!-- =================================================
         BOTTOM-RIGHT TOAST MESSAGE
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

            <div class="col-lg-3 col-md-6">

                <div class="card room-card">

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

                                <i class="bi bi-building"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Rooms
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalRooms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card room-card">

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

                                    <?= $availableRooms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card room-card">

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

                                <i class="bi bi-dash-circle"></i>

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

                                    <?= $unavailableRooms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card room-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#fff3cd;
                                    color:#b58100;
                                "
                            >

                                <i class="bi bi-tools"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Maintenance
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#b58100;
                                    "
                                >

                                    <?= $maintenanceRooms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ROOM TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card room-card">

                    <div class="card-body">

                        <div class="room-toolbar">

                            <div class="room-toolbar-left">

                                <div class="room-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="roomSearch"
                                        class="form-control"
                                        placeholder="Search rooms..."
                                    >

                                </div>

                                <select
                                    id="roomTypeFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Types
                                    </option>

                                    <option value="CLASSROOM">
                                        Classroom
                                    </option>

                                    <option value="LABORATORY">
                                        Laboratory
                                    </option>

                                    <option value="SPECIAL">
                                        Special
                                    </option>

                                </select>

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

                                    <option value="MAINTENANCE">
                                        Maintenance
                                    </option>

                                </select>

                            </div>

                            <button
                                type="button"
                                class="btn btn-primary btn-add-room"
                                id="addRoomBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Room

                            </button>

                            <a href="room-availability.php" class="btn btn-outline-primary">
                                <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                                Availability
                            </a>

                        </div>


                        <div class="room-table-wrapper">

                            <table
                                class="table room-table"
                                id="roomTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Room Code
                                        </th>

                                        <th>
                                            Room
                                        </th>

                                        <th>
                                            Location
                                        </th>

                                        <th>
                                            Room Type
                                        </th>

                                        <th>
                                            Capacity
                                        </th>

                                        <th>
                                            Equipment
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>

                                <tbody id="roomTableBody">

                                    <?php if (empty($rooms)): ?>

                                        <tr id="noRoomsRow">

                                            <td
                                                colspan="8"
                                                class="text-center text-muted py-4"
                                            >

                                                No rooms have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($rooms as $room): ?>

                                            <?php

                                            $searchData = strtolower(
                                                implode(
                                                    ' ',
                                                    [
                                                        $room['room_code'] ?? '',
                                                        $room['room_name'] ?? '',
                                                        $room['building'] ?? '',
                                                        $room['floor'] ?? '',
                                                        $room['room_type'] ?? '',
                                                        $room['capacity'] ?? '',
                                                        $room['equipment'] ?? '',
                                                        $room['status'] ?? ''
                                                    ]
                                                )
                                            );

                                            $roomTypeClass =
                                                strtolower(
                                                    $room['room_type'] ??
                                                    'classroom'
                                                );

                                            $roomTypeText =
                                                ucfirst(
                                                    strtolower(
                                                        $room['room_type'] ??
                                                        'CLASSROOM'
                                                    )
                                                );

                                            $statusClass =
                                                strtolower(
                                                    $room['status'] ??
                                                    'available'
                                                );

                                            $statusText =
                                                ucfirst(
                                                    strtolower(
                                                        $room['status'] ??
                                                        'AVAILABLE'
                                                    )
                                                );

                                            ?>

                                            <tr
                                                data-room-row="1"
                                                data-status="<?= htmlspecialchars($room['status']) ?>"
                                                data-room-type="<?= htmlspecialchars($room['room_type']) ?>"
                                                data-search="<?= htmlspecialchars($searchData) ?>"
                                            >

                                                <td>

                                                    <span class="room-code">

                                                        <?= htmlspecialchars(
                                                            $room['room_code']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="room-name">

                                                        <?= htmlspecialchars(
                                                            $room['room_name']
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <div class="room-location">

                                                        <?php if (!empty($room['building'])): ?>

                                                            <?= htmlspecialchars(
                                                                $room['building']
                                                            ) ?>

                                                        <?php else: ?>

                                                            —

                                                        <?php endif; ?>


                                                        <?php if (!empty($room['floor'])): ?>

                                                            <br>

                                                            Floor:
                                                            <?= htmlspecialchars(
                                                                $room['floor']
                                                            ) ?>

                                                        <?php endif; ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span
                                                        class="room-type-badge <?= htmlspecialchars($roomTypeClass) ?>"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $roomTypeText
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="capacity-text">

                                                        <?= intval(
                                                            $room['capacity'] ?? 0
                                                        ) ?>

                                                        students

                                                    </span>

                                                </td>


                                                <td>

                                                    <?php if (!empty($room['equipment'])): ?>

                                                        <div
                                                            class="equipment-text"
                                                            title="<?= htmlspecialchars($room['equipment']) ?>"
                                                        >

                                                            <?= htmlspecialchars(
                                                                $room['equipment']
                                                            ) ?>

                                                        </div>

                                                    <?php else: ?>

                                                        <span class="text-muted">
                                                            —
                                                        </span>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <span
                                                        class="status-badge <?= htmlspecialchars($statusClass) ?>"
                                                    >

                                                        <span class="status-dot"></span>

                                                        <?= htmlspecialchars(
                                                            $statusText
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="room-actions">

                                                        <!-- VIEW -->

                                                        <button
                                                            type="button"
                                                            class="room-action-btn view"
                                                            title="View"
                                                            onclick='viewRoom(<?= json_encode(
                                                                $room,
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
                                                            class="room-action-btn edit"
                                                            title="Edit"
                                                            onclick='editRoom(<?= json_encode(
                                                                $room,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-pencil"></i>

                                                        </button>


                                                        <!-- DELETE / MARK UNAVAILABLE -->

                                                        <button
                                                            type="button"
                                                            class="room-action-btn delete"
                                                            title="Mark Unavailable"
                                                            onclick='deleteRoom(<?= json_encode(
                                                                $room,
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


                        <!-- =================================================
                             PAGINATION
                        ================================================== -->

                        <div class="room-pagination-wrapper">

                            <div
                                id="roomPaginationInfo"
                                class="room-pagination-info"
                            ></div>

                            <div
                                id="roomPagination"
                                class="room-pagination"
                            ></div>

                        </div>


                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-building"></i>

                            <h5>
                                No Rooms Found
                            </h5>

                            <p>
                                No rooms match your current search or filter.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT ROOM MODAL
====================================================== -->

<div
    id="roomModalOverlay"
    class="room-modal-overlay"
>

    <div
        class="room-modal"
        id="roomModal"
    >

        <div class="room-modal-header">

            <div>

                <h5
                    class="room-modal-title"
                    id="roomModalTitle"
                >
                    Add Room
                </h5>

                <p class="room-modal-subtitle">
                    Configure a classroom, laboratory, or special room.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeRoomModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="room-modal-body">

            <form
                id="roomForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="roomId"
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

                    <div class="col-md-4">

                        <label
                            class="form-label"
                            for="roomCode"
                        >
                            Room Code
                        </label>

                        <input
                            type="text"
                            id="roomCode"
                            name="room_code"
                            class="form-control"
                            placeholder="e.g. 101, 203, LAB A"
                            maxlength="50"
                            required
                        >

                    </div>


                    <div class="col-md-8">

                        <label
                            class="form-label"
                            for="roomName"
                        >
                            Room Name
                        </label>

                        <input
                            type="text"
                            id="roomName"
                            name="room_name"
                            class="form-control"
                            placeholder="e.g. Lab A"
                            maxlength="150"
                            required
                        >

                    </div>


                    <div class="col-md-7">

                        <label
                            class="form-label"
                            for="building"
                        >
                            Building
                        </label>

                        <input
                            type="text"
                            id="building"
                            name="building"
                            class="form-control"
                            placeholder="e.g. Main Academic Building"
                            maxlength="150"
                        >

                    </div>


                    <div class="col-md-5">

                        <label
                            class="form-label"
                            for="floor"
                        >
                            Floor
                        </label>

                        <input
                            type="text"
                            id="floor"
                            name="floor"
                            class="form-control"
                            placeholder="e.g. 2nd Floor"
                            maxlength="50"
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

                            <option value="CLASSROOM">
                                Classroom
                            </option>

                            <option value="LABORATORY">
                                Laboratory
                            </option>

                            <option value="SPECIAL">
                                Special
                            </option>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="capacity"
                        >
                            Capacity
                        </label>

                        <input
                            type="number"
                            id="capacity"
                            name="capacity"
                            class="form-control"
                            min="0"
                            value="0"
                            placeholder="e.g. 40"
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="roomStatus"
                        >
                            Status
                        </label>

                        <select
                            id="roomStatus"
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

                            <option value="MAINTENANCE">
                                Maintenance
                            </option>

                        </select>

                    </div>


                    <div class="col-12">

                        <label
                            class="form-label"
                            for="equipment"
                        >
                            Equipment
                        </label>

                        <textarea
                            id="equipment"
                            name="equipment"
                            class="form-control"
                            rows="3"
                            placeholder="e.g. Projector, 40 computers, whiteboard, air conditioning..."
                        ></textarea>

                    </div>

                </div>

            </form>

        </div>


        <div class="room-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelRoomModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="roomForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Room

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW ROOM MODAL
====================================================== -->

<div
    id="viewRoomModalOverlay"
    class="room-modal-overlay"
>

    <div
        class="room-modal view-room-modal"
        id="viewRoomModal"
    >

        <div class="room-modal-header">

            <div>

                <h5 class="room-modal-title">
                    Room Information
                </h5>

                <p class="room-modal-subtitle">
                    View room and laboratory details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewRoomModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="room-modal-body">

            <div class="row g-3">

                <div class="col-md-4">

                    <label class="form-label">
                        Room Code
                    </label>

                    <div
                        class="view-room-value"
                        id="viewRoomCode"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-8">

                    <label class="form-label">
                        Room Name
                    </label>

                    <div
                        class="view-room-value"
                        id="viewRoomName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-7">

                    <label class="form-label">
                        Building
                    </label>

                    <div
                        class="view-room-value"
                        id="viewBuilding"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-5">

                    <label class="form-label">
                        Floor
                    </label>

                    <div
                        class="view-room-value"
                        id="viewFloor"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Room Type
                    </label>

                    <div
                        class="view-room-value"
                        id="viewRoomType"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Capacity
                    </label>

                    <div
                        class="view-room-value"
                        id="viewCapacity"
                    >
                        0 students
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        id="viewRoomStatus"
                        style="
                            min-height:42px;
                            display:flex;
                            align-items:center;
                        "
                    >
                        —
                    </div>

                </div>


                <div class="col-12">

                    <label class="form-label">
                        Equipment
                    </label>

                    <div
                        class="view-room-description"
                        id="viewEquipment"
                    >
                        No equipment information provided.
                    </div>

                </div>

            </div>

        </div>


        <div class="room-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewRoomModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     DEACTIVATE ROOM CONFIRMATION MODAL
====================================================== -->

<div
    id="deleteRoomModalOverlay"
    class="room-modal-overlay"
>

    <div
        class="room-modal delete-confirm-modal"
        id="deleteRoomModal"
    >

        <div class="room-modal-header">

            <div>

                <h5 class="room-modal-title">
                    Mark Room Unavailable
                </h5>

                <p class="room-modal-subtitle">
                    Confirm that you want to make this room unavailable.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeDeleteRoomModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="room-modal-body">

            <div class="delete-confirm-content">

                <div class="delete-confirm-icon">

                    <i class="bi bi-exclamation-triangle"></i>

                </div>

                <div class="delete-confirm-text">

                    <h5>
                        Mark this room unavailable?
                    </h5>

                    <p>
                        You are about to mark:
                    </p>

                    <div
                        id="deleteRoomName"
                        class="delete-room-name"
                    >
                        —
                    </div>

                    <p class="delete-warning-text">

                        The room will remain in the database,
                        but its status will be changed to
                        <strong>Unavailable</strong>.

                    </p>

                </div>

            </div>

        </div>


        <div class="room-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelDeleteRoomModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmDeleteRoomBtn"
            >

                <i class="bi bi-trash me-1"></i>

                Mark Unavailable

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

<script src="../assets/vendor/apexcharts/apexcharts.min.js"></script>

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/chart.js/chart.umd.js"></script>

<script src="../assets/vendor/echarts/echarts.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/vendor/tinymce/tinymce.min.js"></script>

<script src="../assets/vendor/php-email-form/validate.js"></script>

<script src="../js/main.min.js?v=2"></script>


<script>

// =====================================================
// ROOM TO DELETE
// =====================================================

let roomToDelete = null;


// =====================================================
// TOAST MESSAGE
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


// =====================================================
// VIEW ROOM
// =====================================================

function viewRoom(room) {

    document.getElementById(
        "viewRoomCode"
    ).textContent =
        room.room_code || "—";


    document.getElementById(
        "viewRoomName"
    ).textContent =
        room.room_name || "—";


    document.getElementById(
        "viewBuilding"
    ).textContent =
        room.building || "—";


    document.getElementById(
        "viewFloor"
    ).textContent =
        room.floor || "—";


    const roomType =
        room.room_type || "CLASSROOM";


    document.getElementById(
        "viewRoomType"
    ).textContent =
        roomType.charAt(0) +
        roomType.slice(1).toLowerCase();


    document.getElementById(
        "viewCapacity"
    ).textContent =
        (
            room.capacity ??
            0
        ) +
        " students";


    const statusElement =
        document.getElementById(
            "viewRoomStatus"
        );


    const status =
        room.status ||
        "UNAVAILABLE";


    let statusClass =
        "unavailable";


    let statusText =
        "Unavailable";


    if (status === "AVAILABLE") {

        statusClass =
            "available";

        statusText =
            "Available";

    } else if (
        status === "MAINTENANCE"
    ) {

        statusClass =
            "maintenance";

        statusText =
            "Maintenance";

    }


    statusElement.innerHTML = `
        <span class="status-badge ${statusClass}">
            <span class="status-dot"></span>
            ${statusText}
        </span>
    `;


    document.getElementById(
        "viewEquipment"
    ).textContent =
        room.equipment ||
        "No equipment information provided.";


    document.getElementById(
        "viewRoomModalOverlay"
    ).classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE VIEW ROOM MODAL
// =====================================================

function closeViewRoomModal() {

    const overlay =
        document.getElementById(
            "viewRoomModalOverlay"
        );

    overlay.classList.remove("show");

    document.body.style.overflow =
        "";
}


// =====================================================
// EDIT ROOM
// =====================================================

function editRoom(room) {

    const overlay =
        document.getElementById(
            "roomModalOverlay"
        );


    const title =
        document.getElementById(
            "roomModalTitle"
        );


    document.getElementById(
        "roomId"
    ).value =
        room.id || "";


    document.getElementById(
        "formAction"
    ).value =
        "edit";


    document.getElementById(
        "roomCode"
    ).value =
        room.room_code || "";


    document.getElementById(
        "roomName"
    ).value =
        room.room_name || "";


    document.getElementById(
        "building"
    ).value =
        room.building || "";


    document.getElementById(
        "floor"
    ).value =
        room.floor || "";


    document.getElementById(
        "roomType"
    ).value =
        room.room_type || "CLASSROOM";


    document.getElementById(
        "capacity"
    ).value =
        room.capacity ?? 0;


    document.getElementById(
        "equipment"
    ).value =
        room.equipment || "";


    document.getElementById(
        "roomStatus"
    ).value =
        room.status || "AVAILABLE";


    title.textContent =
        "Edit Room";


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// DELETE / MARK ROOM UNAVAILABLE
// =====================================================

function deleteRoom(room) {

    roomToDelete = room;


    const overlay =
        document.getElementById(
            "deleteRoomModalOverlay"
        );


    const roomName =
        document.getElementById(
            "deleteRoomName"
        );


    roomName.textContent =
        (
            room.room_code ||
            "—"
        ) +
        " - " +
        (
            room.room_name ||
            "Unnamed Room"
        );


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// CLOSE DELETE MODAL
// =====================================================

function closeDeleteRoomModal() {

    const overlay =
        document.getElementById(
            "deleteRoomModalOverlay"
        );


    overlay.classList.remove(
        "show"
    );


    document.body.style.overflow =
        "";


    roomToDelete = null;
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

        const overlay =
            document.getElementById(
                "roomModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addRoomBtn"
            );


        const closeButton =
            document.getElementById(
                "closeRoomModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelRoomModal"
            );


        const form =
            document.getElementById(
                "roomForm"
            );


        const modalTitle =
            document.getElementById(
                "roomModalTitle"
            );


        const searchInput =
            document.getElementById(
                "roomSearch"
            );


        const roomTypeFilter =
            document.getElementById(
                "roomTypeFilter"
            );


        const statusFilter =
            document.getElementById(
                "statusFilter"
            );


        const tableBody =
            document.getElementById(
                "roomTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        // =================================================
        // PAGINATION
        // =================================================

        const pagination =
            document.getElementById(
                "roomPagination"
            );


        const paginationInfo =
            document.getElementById(
                "roomPaginationInfo"
            );


        const ROWS_PER_PAGE = 10;


        let currentRoomPage = 1;


        // =================================================
        // VIEW MODAL
        // =================================================

        const viewOverlay =
            document.getElementById(
                "viewRoomModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewRoomModal"
            );


        const closeViewButtonBottom =
            document.getElementById(
                "closeViewRoomModalButton"
            );


        // =================================================
        // DELETE MODAL
        // =================================================

        const deleteOverlay =
            document.getElementById(
                "deleteRoomModalOverlay"
            );


        const closeDeleteButton =
            document.getElementById(
                "closeDeleteRoomModal"
            );


        const cancelDeleteButton =
            document.getElementById(
                "cancelDeleteRoomModal"
            );


        const confirmDeleteButton =
            document.getElementById(
                "confirmDeleteRoomBtn"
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
        // OPEN ADD ROOM MODAL
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                form.reset();


                document.getElementById(
                    "roomId"
                ).value = "";


                document.getElementById(
                    "formAction"
                ).value = "add";


                document.getElementById(
                    "roomType"
                ).value = "CLASSROOM";


                document.getElementById(
                    "roomStatus"
                ).value = "AVAILABLE";


                document.getElementById(
                    "capacity"
                ).value = "0";


                document.getElementById(
                    "equipment"
                ).value = "";


                modalTitle.textContent =
                    "Add Room";


                overlay.classList.add(
                    "show"
                );


                document.body.style.overflow =
                    "hidden";

            }
        );


        // =================================================
        // CLOSE ADD / EDIT MODAL
        // =================================================

        function closeRoomModal() {

            overlay.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            form.reset();


            document.getElementById(
                "roomId"
            ).value = "";


            document.getElementById(
                "formAction"
            ).value = "add";


            document.getElementById(
                "roomType"
            ).value = "CLASSROOM";


            document.getElementById(
                "roomStatus"
            ).value = "AVAILABLE";


            document.getElementById(
                "capacity"
            ).value = "0";


            document.getElementById(
                "equipment"
            ).value = "";


            modalTitle.textContent =
                "Add Room";
        }


        closeButton.addEventListener(
            "click",
            closeRoomModal
        );


        cancelButton.addEventListener(
            "click",
            closeRoomModal
        );


        // =================================================
        // CLICK OUTSIDE ADD / EDIT MODAL
        // =================================================

        overlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === overlay
                ) {

                    closeRoomModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(
            "click",
            closeViewRoomModal
        );


        closeViewButtonBottom.addEventListener(
            "click",
            closeViewRoomModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === viewOverlay
                ) {

                    closeViewRoomModal();

                }

            }
        );


        // =================================================
        // DELETE MODAL
        // =================================================

        closeDeleteButton.addEventListener(
            "click",
            closeDeleteRoomModal
        );


        cancelDeleteButton.addEventListener(
            "click",
            closeDeleteRoomModal
        );


        deleteOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === deleteOverlay
                ) {

                    closeDeleteRoomModal();

                }

            }
        );


        // =================================================
        // CONFIRM MARK UNAVAILABLE
        // =================================================

        confirmDeleteButton.addEventListener(
            "click",
            function () {

                if (!roomToDelete) {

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
                    roomToDelete.id;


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
                    overlay.classList.contains(
                        "show"
                    )
                ) {

                    closeRoomModal();

                    return;

                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewRoomModal();

                    return;

                }


                if (
                    deleteOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeDeleteRoomModal();

                }

            }
        );


        // =================================================
        // GET ALL ROOM ROWS
        // =================================================

        function getRoomRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-room-row="1"]'
                )
            );

        }


        // =================================================
        // GET FILTERED ROOM ROWS
        // =================================================

        function getFilteredRoomRows() {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const selectedType =
                roomTypeFilter.value;


            const selectedStatus =
                statusFilter.value;


            return getRoomRows().filter(
                function (row) {

                    const searchData =
                        (
                            row.dataset.search ||
                            ""
                        )
                        .toLowerCase()
                        .trim();


                    const rowType =
                        row.dataset.roomType ||
                        "";


                    const rowStatus =
                        row.dataset.status ||
                        "";


                    const matchesSearch =
                        searchValue === "" ||
                        searchData.includes(
                            searchValue
                        );


                    const matchesType =
                        selectedType === "ALL" ||
                        rowType === selectedType;


                    const matchesStatus =
                        selectedStatus === "ALL" ||
                        rowStatus === selectedStatus;


                    return (
                        matchesSearch &&
                        matchesType &&
                        matchesStatus
                    );

                }
            );

        }


        // =================================================
        // CREATE PAGINATION BUTTON
        // =================================================

        function createRoomPageButton(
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
                "room-page-btn";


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

                        currentRoomPage =
                            page;

                        renderRooms();

                    }
                );

            }


            return button;

        }


        // =================================================
        // ADD PAGE BUTTON
        // =================================================

        function addRoomPageButton(
            container,
            page,
            label = page,
            active = false
        ) {

            container.appendChild(
                createRoomPageButton(
                    label,
                    page,
                    false,
                    active
                )
            );

        }


        // =================================================
        // ADD ELLIPSIS
        // =================================================

        function addRoomPageEllipsis(
            container
        ) {

            const span =
                document.createElement(
                    "span"
                );


            span.className =
                "room-page-ellipsis";


            span.textContent =
                "...";


            container.appendChild(
                span
            );

        }


        // =================================================
        // RENDER PAGINATION
        // =================================================

        function renderRoomPagination(
            totalRows,
            totalPages,
            startIndex,
            endIndex
        ) {

            pagination.innerHTML =
                "";


            if (totalRows === 0) {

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
                " rooms";


            if (totalPages <= 1) {

                return;

            }


            // -----------------------------------------
            // PREVIOUS
            // -----------------------------------------

            const previousButton =
                createRoomPageButton(
                    "‹",
                    currentRoomPage - 1,
                    currentRoomPage === 1,
                    false,
                    "Previous"
                );


            pagination.appendChild(
                previousButton
            );


            // -----------------------------------------
            // PAGE NUMBERS
            // -----------------------------------------

            if (totalPages <= 7) {

                for (
                    let page = 1;
                    page <= totalPages;
                    page++
                ) {

                    addRoomPageButton(
                        pagination,
                        page,
                        page,
                        page === currentRoomPage
                    );

                }

            } else {

                addRoomPageButton(
                    pagination,
                    1,
                    1,
                    currentRoomPage === 1
                );


                if (
                    currentRoomPage > 4
                ) {

                    addRoomPageEllipsis(
                        pagination
                    );

                }


                const startPage =
                    Math.max(
                        2,
                        currentRoomPage - 1
                    );


                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentRoomPage + 1
                    );


                for (
                    let page = startPage;
                    page <= endPage;
                    page++
                ) {

                    addRoomPageButton(
                        pagination,
                        page,
                        page,
                        page === currentRoomPage
                    );

                }


                if (
                    currentRoomPage <
                    totalPages - 3
                ) {

                    addRoomPageEllipsis(
                        pagination
                    );

                }


                addRoomPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentRoomPage === totalPages
                );

            }


            // -----------------------------------------
            // NEXT
            // -----------------------------------------

            const nextButton =
                createRoomPageButton(
                    "›",
                    currentRoomPage + 1,
                    currentRoomPage === totalPages,
                    false,
                    "Next"
                );


            pagination.appendChild(
                nextButton
            );

        }


        // =================================================
        // RENDER ROOMS
        // =================================================

        function renderRooms() {

            const allRows =
                getRoomRows();


            const filteredRows =
                getFilteredRoomRows();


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


            // -----------------------------------------
            // KEEP PAGE VALID
            // -----------------------------------------

            if (
                currentRoomPage >
                totalPages
            ) {

                currentRoomPage =
                    totalPages;

            }


            // -----------------------------------------
            // RANGE
            // -----------------------------------------

            const startIndex =
                (
                    currentRoomPage - 1
                ) *
                ROWS_PER_PAGE;


            const endIndex =
                Math.min(
                    startIndex +
                    ROWS_PER_PAGE,
                    totalRows
                );


            // -----------------------------------------
            // VISIBLE ROWS
            // -----------------------------------------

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
            // HIDE DATABASE EMPTY ROW
            // -----------------------------------------

            const noRoomsRow =
                document.getElementById(
                    "noRoomsRow"
                );


            if (noRoomsRow) {

                noRoomsRow.style.display =
                    "none";

            }


            // -----------------------------------------
            // EMPTY STATE
            // -----------------------------------------

            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            } else {

                emptyState.style.display =
                    "none";

            }


            // -----------------------------------------
            // PAGINATION
            // -----------------------------------------

            renderRoomPagination(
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

                currentRoomPage =
                    1;

                renderRooms();

            }
        );


        // =================================================
        // ROOM TYPE FILTER
        // =================================================

        roomTypeFilter.addEventListener(
            "change",
            function () {

                currentRoomPage =
                    1;

                renderRooms();

            }
        );


        // =================================================
        // STATUS FILTER
        // =================================================

        statusFilter.addEventListener(
            "change",
            function () {

                currentRoomPage =
                    1;

                renderRooms();

            }
        );


        // =================================================
        // ROOM CODE UPPERCASE
        // =================================================

        document
            .getElementById(
                "roomCode"
            )
            .addEventListener(
                "input",
                function () {

                    this.value =
                        this.value.toUpperCase();

                }
            );


        // =================================================
        // INITIAL ROOM RENDER
        // =================================================

        renderRooms();

    }
);  

</script>

</body>

</html>

