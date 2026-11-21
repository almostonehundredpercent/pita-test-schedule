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

// =====================================================
// READ ONE-TIME FLASH MESSAGE
// =====================================================

if (isset($_SESSION['year_level_flash_message'])) {

    $message =
        $_SESSION['year_level_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['year_level_flash_message']['type'] ?? 'success';

    unset($_SESSION['year_level_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setYearLevelFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['year_level_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

// =====================================================
// VALIDATE PERIOD TYPE
// =====================================================

function validatePeriodType(string $periodType): string
{
    $allowedTypes = [
        'YEAR',
        'MONTH',
        'TERM'
    ];

    return in_array(
        $periodType,
        $allowedTypes,
        true
    )
        ? $periodType
        : 'YEAR';
}

// =====================================================
// GET PERIOD TYPE DISPLAY NAME
// =====================================================

function getPeriodTypeDisplay(string $periodType): string
{
    switch ($periodType) {

        case 'YEAR':
            return 'Year';

        case 'MONTH':
            return 'Month';

        case 'TERM':
            return 'Term';

        default:
            return $periodType;
    }
}

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD LEVEL / PERIOD
        // =================================================

        if ($action === 'add') {

            $yearNumber = intval(
                $_POST['year_number'] ?? 0
            );

            $yearName = trim(
                $_POST['year_name'] ?? ''
            );

            $periodType = validatePeriodType(
                strtoupper(
                    trim(
                        $_POST['period_type'] ?? 'YEAR'
                    )
                )
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($yearNumber <= 0) {

                throw new Exception(
                    'Please enter a valid level number.'
                );
            }

            if ($yearName === '') {

                throw new Exception(
                    'Please enter the level name.'
                );
            }

            if (strlen($yearName) > 100) {

                throw new Exception(
                    'Level name must not exceed 100 characters.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE LEVEL NUMBER + PERIOD TYPE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE year_number = ?
                 AND period_type = ?
                 LIMIT 1"
            );

            $check->execute([
                $yearNumber,
                $periodType
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'This level number already exists for the selected period type.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE LEVEL NAME + PERIOD TYPE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE LOWER(TRIM(year_name)) = LOWER(TRIM(?))
                 AND period_type = ?
                 LIMIT 1"
            );

            $check->execute([
                $yearName,
                $periodType
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'This level name already exists for the selected period type.'
                );
            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "INSERT INTO year_levels
                (
                    year_number,
                    year_name,
                    period_type
                )
                VALUES
                (
                    :year_number,
                    :year_name,
                    :period_type
                )"
            );

            $stmt->execute([
                ':year_number' => $yearNumber,
                ':year_name' => $yearName,
                ':period_type' => $periodType
            ]);

            setYearLevelFlashMessage(
                'Academic level successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // EDIT LEVEL / PERIOD
        // =================================================

        elseif ($action === 'edit') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $yearNumber = intval(
                $_POST['year_number'] ?? 0
            );

            $yearName = trim(
                $_POST['year_name'] ?? ''
            );

            $periodType = validatePeriodType(
                strtoupper(
                    trim(
                        $_POST['period_type'] ?? 'YEAR'
                    )
                )
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid academic level.'
                );
            }

            if ($yearNumber <= 0) {

                throw new Exception(
                    'Please enter a valid level number.'
                );
            }

            if ($yearName === '') {

                throw new Exception(
                    'Please enter the level name.'
                );
            }

            if (strlen($yearName) > 100) {

                throw new Exception(
                    'Level name must not exceed 100 characters.'
                );
            }

            // ---------------------------------------------
            // CHECK IF RECORD EXISTS
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE id = ?
                 LIMIT 1"
            );

            $check->execute([
                $id
            ]);

            if (!$check->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'Academic level not found.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE LEVEL NUMBER + PERIOD TYPE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE year_number = ?
                 AND period_type = ?
                 AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $yearNumber,
                $periodType,
                $id
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'Another level already uses this level number for the selected period type.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE LEVEL NAME + PERIOD TYPE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE LOWER(TRIM(year_name)) = LOWER(TRIM(?))
                 AND period_type = ?
                 AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $yearName,
                $periodType,
                $id
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {

                throw new Exception(
                    'Another academic level already uses this level name for the selected period type.'
                );
            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE year_levels
                 SET
                    year_number = :year_number,
                    year_name = :year_name,
                    period_type = :period_type
                 WHERE id = :id"
            );

            $stmt->execute([
                ':year_number' => $yearNumber,
                ':year_name' => $yearName,
                ':period_type' => $periodType,
                ':id' => $id
            ]);

            setYearLevelFlashMessage(
                'Academic level successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // DELETE LEVEL / PERIOD
        // =================================================

        elseif ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid academic level.'
                );
            }

            // ---------------------------------------------
            // CHECK IF EXISTS
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT
                    id,
                    year_number,
                    year_name,
                    period_type
                 FROM year_levels
                 WHERE id = ?
                 LIMIT 1"
            );

            $check->execute([
                $id
            ]);

            $existingLevel =
                $check->fetch(PDO::FETCH_ASSOC);

            if (!$existingLevel) {

                throw new Exception(
                    'Academic level not found.'
                );
            }

            // ---------------------------------------------
            // CHECK IF USED BY PROGRAM SUBJECTS
            // ---------------------------------------------

            try {

                $checkUsage = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM program_subjects
                     WHERE year_level_id = ?"
                );

                $checkUsage->execute([
                    $id
                ]);

                $usageCount =
                    (int) $checkUsage->fetchColumn();

                if ($usageCount > 0) {

                    throw new Exception(
                        'This academic level cannot be deleted because it is already assigned to one or more program subjects.'
                    );
                }

            } catch (PDOException $usageException) {

 

                $errorMessage =
                    strtolower(
                        $usageException->getMessage()
                    );

                if (
                    strpos(
                        $errorMessage,
                        'unknown column'
                    ) === false
                ) {

                    throw $usageException;
                }
            }

            // ---------------------------------------------
            // DELETE
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "DELETE FROM year_levels
                 WHERE id = ?"
            );

            $stmt->execute([
                $id
            ]);

            setYearLevelFlashMessage(
                'Academic level has been deleted.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }
    }

    // =====================================================
    // DATABASE ERROR
    // =====================================================

    catch (PDOException $e) {

        $errorMessage = $e->getMessage();

        if (
            strpos(
                $errorMessage,
                'uk_year_number_period_type'
            ) !== false
        ) {

            $errorMessage =
                'This level number already exists for the selected period type.';
        }

        setYearLevelFlashMessage(
            'Database error: ' . $errorMessage,
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;
    }

    // =====================================================
    // GENERAL ERROR
    // =====================================================

    catch (Exception $e) {

        setYearLevelFlashMessage(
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
// FETCH LEVELS
// =====================================================

$yearLevels = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            year_number,
            year_name,
            COALESCE(period_type, 'YEAR') AS period_type
         FROM year_levels
         ORDER BY
            CASE COALESCE(period_type, 'YEAR')
                WHEN 'YEAR' THEN 1
                WHEN 'MONTH' THEN 2
                WHEN 'TERM' THEN 3
                ELSE 4
            END ASC,
            year_number ASC,
            id ASC"
    );

    $yearLevels =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load academic levels from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $yearLevels = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalYearLevels = count($yearLevels);

$totalYears = count(
    array_filter(
        $yearLevels,
        function ($level) {

            return (
                ($level['period_type'] ?? 'YEAR') === 'YEAR'
            );

        }
    )
);

$totalMonths = count(
    array_filter(
        $yearLevels,
        function ($level) {

            return (
                ($level['period_type'] ?? 'YEAR') === 'MONTH'
            );

        }
    )
);

$totalTerms = count(
    array_filter(
        $yearLevels,
        function ($level) {

            return (
                ($level['period_type'] ?? 'YEAR') === 'TERM'
            );

        }
    )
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
        Academic Levels Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Academic Levels Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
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

        /* =====================================================
           YEAR LEVEL CARD
        ===================================================== */

        .year-level-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .year-level-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .year-level-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .year-level-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .year-level-search {
            position: relative;
            min-width: 280px;
        }

        .year-level-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .year-level-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .year-level-search input:focus {
            border-color: #0d6efd;
            box-shadow:
                0 0 0 0.15rem
                rgba(13, 110, 253, 0.10);
        }

        .btn-add-year-level {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-year-level i {
            font-size: 18px;
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .year-level-table {
            margin-bottom: 0;
        }

        .year-level-table thead th {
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

        .year-level-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .year-level-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .year-level-table tbody tr:hover {
            background: #fafcff;
        }

        .year-number-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 30px;
            padding: 4px 10px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 12px;
            font-weight: 700;
        }

        .year-level-name {
            font-weight: 700;
            color: #012970;
        }

        .period-type-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 70px;
            height: 28px;
            padding: 4px 10px;
            border-radius: 6px;
            background: #f4f7fb;
            color: #495057;
            font-size: 11px;
            font-weight: 700;
        }

        .period-type-badge.year {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .period-type-badge.month {
            background: #eaf8f1;
            color: #198754;
        }

        .period-type-badge.term {
            background: #fff7df;
            color: #b58100;
        }

        .year-level-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .year-level-action-btn {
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

        .year-level-action-btn:hover {
            transform: translateY(-1px);
        }

        .year-level-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .year-level-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .year-level-action-btn.delete:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .year-level-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .year-level-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .year-level-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .year-level-page-btn {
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

        .year-level-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .year-level-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .year-level-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .year-level-page-ellipsis {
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
           GENERAL MODAL
        ===================================================== */

        .year-level-modal-overlay {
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

        .year-level-modal-overlay.show {
            display: flex;
        }

        .year-level-modal {
            width: 100%;
            max-width: 600px;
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

        .year-level-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .year-level-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .year-level-modal-subtitle {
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

        .year-level-modal-body {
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

        .year-level-modal-footer {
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
           VIEW YEAR LEVEL
        ===================================================== */

        .view-year-level-value {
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
           DELETE CONFIRMATION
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

        .delete-year-level-name {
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

            .year-level-pagination-wrapper {
                justify-content: center;
            }

            .year-level-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .year-level-toolbar {
                align-items: stretch;
            }

            .year-level-toolbar-left {
                width: 100%;
            }

            .year-level-search {
                width: 100%;
                min-width: 0;
            }

            .btn-add-year-level {
                width: 100%;
                justify-content: center;
            }

            .year-level-card .card-body {
                padding: 16px;
            }

            .year-level-table-wrapper {
                overflow-x: auto;
            }

            .year-level-table {
                min-width: 750px;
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
            Year Levels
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

                    <a href="year-levels.php">
                        Year Levels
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

            <div class="col-lg-3 col-md-6">

                <div class="card year-level-card">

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

                                <i class="bi bi-layers"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Levels
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalYearLevels ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card year-level-card">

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

                                <i class="bi bi-calendar3"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Year Levels
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalYears ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card year-level-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#eaf8f1;
                                    color:#198754;
                                "
                            >

                                <i class="bi bi-calendar-month"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Month Levels
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalMonths ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card year-level-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#fff7df;
                                    color:#b58100;
                                "
                            >

                                <i class="bi bi-journal-text"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Term Levels
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalTerms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ACADEMIC LEVEL TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card year-level-card">

                    <div class="card-body">

                        <div class="year-level-toolbar">

                            <div class="year-level-toolbar-left">

                                <div class="year-level-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="yearLevelSearch"
                                        class="form-control"
                                        placeholder="Search academic levels..."
                                    >

                                </div>

                            </div>


                            <button
                                type="button"
                                class="btn btn-primary btn-add-year-level"
                                id="addYearLevelBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Academic Level

                            </button>

                        </div>


                        <div class="year-level-table-wrapper">

                            <table
                                class="table year-level-table"
                                id="yearLevelTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            #
                                        </th>

                                        <th>
                                            Level Number
                                        </th>

                                        <th>
                                            Level Name
                                        </th>

                                        <th>
                                            Period Type
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="yearLevelTableBody">

                                    <?php if (empty($yearLevels)): ?>

                                        <tr id="noYearLevelsRow">

                                            <td
                                                colspan="5"
                                                class="text-center text-muted py-4"
                                            >

                                                No academic levels have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($yearLevels as $index => $yearLevel): ?>

                                            <?php

                                            $periodType =
                                                $yearLevel['period_type'] ?? 'YEAR';

                                            $periodDisplay =
                                                getPeriodTypeDisplay(
                                                    $periodType
                                                );

                                            $searchData = strtolower(
                                                implode(
                                                    ' ',
                                                    [
                                                        $yearLevel['year_number'] ?? '',
                                                        $yearLevel['year_name'] ?? '',
                                                        $periodType,
                                                        $periodDisplay
                                                    ]
                                                )
                                            );

                                            ?>

                                            <tr
                                                data-year-level-row="1"
                                                data-search="<?= htmlspecialchars($searchData, ENT_QUOTES, 'UTF-8') ?>"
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

                                                    <span class="year-number-badge">

                                                        <?= (int) $yearLevel['year_number'] ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="year-level-name">

                                                        <?= htmlspecialchars(
                                                            $yearLevel['year_name'],
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span
                                                        class="period-type-badge <?= strtolower($periodType) ?>"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $periodDisplay,
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="year-level-actions">

                                                        <button
                                                            type="button"
                                                            class="year-level-action-btn view"
                                                            title="View"
                                                            onclick='viewYearLevel(<?= json_encode(
                                                                $yearLevel,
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
                                                            class="year-level-action-btn edit"
                                                            title="Edit"
                                                            onclick='editYearLevel(<?= json_encode(
                                                                $yearLevel,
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
                                                            class="year-level-action-btn delete"
                                                            title="Delete"
                                                            onclick='deleteYearLevel(<?= json_encode(
                                                                $yearLevel,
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

                        <div
                            class="year-level-pagination-wrapper"
                        >

                            <div
                                id="yearLevelPaginationInfo"
                                class="year-level-pagination-info"
                            ></div>

                            <div
                                id="yearLevelPagination"
                                class="year-level-pagination"
                            ></div>

                        </div>


                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-layers"></i>

                            <h5>
                                No Academic Levels Found
                            </h5>

                            <p>
                                No academic levels match your current search.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT ACADEMIC LEVEL MODAL
====================================================== -->

<div
    id="yearLevelModalOverlay"
    class="year-level-modal-overlay"
>

    <div
        class="year-level-modal"
        id="yearLevelModal"
    >

        <div class="year-level-modal-header">

            <div>

                <h5
                    class="year-level-modal-title"
                    id="yearLevelModalTitle"
                >
                    Add Academic Level
                </h5>

                <p class="year-level-modal-subtitle">
                    Configure a year, month, or term level.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeYearLevelModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="year-level-modal-body">

            <form
                id="yearLevelForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="yearLevelId"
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
                            for="periodType"
                        >
                            Period Type
                        </label>

                        <select
                            id="periodType"
                            name="period_type"
                            class="form-select"
                            required
                        >

                            <option
                                value="YEAR"
                                selected
                            >
                                Year
                            </option>

                            <option
                                value="MONTH"
                            >
                                Month
                            </option>

                            <option
                                value="TERM"
                            >
                                Term
                            </option>

                        </select>

                    </div>


                    <div class="col-md-3">

                        <label
                            class="form-label"
                            for="yearNumber"
                        >
                            Level Number
                        </label>

                        <input
                            type="number"
                            id="yearNumber"
                            name="year_number"
                            class="form-control"
                            min="1"
                            max="100"
                            placeholder="e.g. 1"
                            required
                        >

                    </div>


                    <div class="col-md-5">

                        <label
                            class="form-label"
                            for="yearName"
                        >
                            Level Name
                        </label>

                        <input
                            type="text"
                            id="yearName"
                            name="year_name"
                            class="form-control"
                            placeholder="e.g. 1st Year"
                            maxlength="100"
                            required
                        >

                    </div>

                </div>

            </form>

        </div>


        <div class="year-level-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelYearLevelModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="yearLevelForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Academic Level

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW ACADEMIC LEVEL MODAL
====================================================== -->

<div
    id="viewYearLevelModalOverlay"
    class="year-level-modal-overlay"
>

    <div
        class="year-level-modal"
        id="viewYearLevelModal"
    >

        <div class="year-level-modal-header">

            <div>

                <h5 class="year-level-modal-title">
                    Academic Level Information
                </h5>

                <p class="year-level-modal-subtitle">
                    View academic level details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewYearLevelModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="year-level-modal-body">

            <div class="row g-3">

                <div class="col-md-4">

                    <label class="form-label">
                        Period Type
                    </label>

                    <div
                        class="view-year-level-value"
                        id="viewPeriodType"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-3">

                    <label class="form-label">
                        Level Number
                    </label>

                    <div
                        class="view-year-level-value"
                        id="viewYearNumber"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-5">

                    <label class="form-label">
                        Level Name
                    </label>

                    <div
                        class="view-year-level-value"
                        id="viewYearName"
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="year-level-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewYearLevelModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     DELETE ACADEMIC LEVEL MODAL
====================================================== -->

<div
    id="deleteYearLevelModalOverlay"
    class="year-level-modal-overlay"
>

    <div
        class="year-level-modal delete-confirm-modal"
        id="deleteYearLevelModal"
    >

        <div class="year-level-modal-header">

            <div>

                <h5 class="year-level-modal-title">
                    Delete Academic Level
                </h5>

                <p class="year-level-modal-subtitle">
                    Confirm that you want to delete this academic level.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeDeleteYearLevelModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="year-level-modal-body">

            <div class="delete-confirm-content">

                <div class="delete-confirm-icon">

                    <i class="bi bi-exclamation-triangle"></i>

                </div>

                <div class="delete-confirm-text">

                    <h5>
                        Delete this academic level?
                    </h5>

                    <p>
                        You are about to delete:
                    </p>

                    <div
                        id="deleteYearLevelName"
                        class="delete-year-level-name"
                    >
                        —
                    </div>

                    <p class="delete-warning-text">

                        This action will permanently remove
                        this academic level from the database.

                        <strong>
                            This cannot be undone.
                        </strong>

                    </p>

                </div>

            </div>

        </div>


        <div class="year-level-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelDeleteYearLevelModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmDeleteYearLevelBtn"
            >

                <i class="bi bi-trash me-1"></i>

                Delete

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
<script src="../js/main.min.js"></script>


<script>

// =====================================================
// ACADEMIC LEVEL TO DELETE
// =====================================================

let yearLevelToDelete = null;


// =====================================================
// TOAST MESSAGE
// =====================================================

function closeToast() {

    const toast =
        document.getElementById("toastMessage");

    if (!toast) {
        return;
    }

    toast.classList.add("hide");

    setTimeout(function () {

        if (toast) {
            toast.remove();
        }

    }, 300);
}


// =====================================================
// PERIOD TYPE DISPLAY
// =====================================================

function getPeriodTypeDisplay(periodType) {

    switch (periodType) {

        case "YEAR":
            return "Year";

        case "MONTH":
            return "Month";

        case "TERM":
            return "Term";

        default:
            return periodType || "—";
    }
}


// =====================================================
// VIEW ACADEMIC LEVEL
// =====================================================

function viewYearLevel(yearLevel) {

    document.getElementById(
        "viewPeriodType"
    ).textContent =
        getPeriodTypeDisplay(
            yearLevel.period_type
        );


    document.getElementById(
        "viewYearNumber"
    ).textContent =
        yearLevel.year_number || "—";


    document.getElementById(
        "viewYearName"
    ).textContent =
        yearLevel.year_name || "—";


    document.getElementById(
        "viewYearLevelModalOverlay"
    ).classList.add("show");


    document.body.style.overflow = "hidden";
}


// =====================================================
// CLOSE VIEW MODAL
// =====================================================

function closeViewYearLevelModal() {

    const overlay =
        document.getElementById(
            "viewYearLevelModalOverlay"
        );

    if (!overlay) {
        return;
    }

    overlay.classList.remove("show");

    document.body.style.overflow = "";
}


// =====================================================
// EDIT ACADEMIC LEVEL
// =====================================================

function editYearLevel(yearLevel) {

    const overlay =
        document.getElementById(
            "yearLevelModalOverlay"
        );

    const title =
        document.getElementById(
            "yearLevelModalTitle"
        );

    const idField =
        document.getElementById(
            "yearLevelId"
        );

    const actionField =
        document.getElementById(
            "formAction"
        );

    const periodTypeField =
        document.getElementById(
            "periodType"
        );

    const yearNumberField =
        document.getElementById(
            "yearNumber"
        );

    const yearNameField =
        document.getElementById(
            "yearName"
        );

    idField.value = yearLevel.id || "";

    actionField.value = "edit";

    periodTypeField.value =
        yearLevel.period_type || "YEAR";

    yearNumberField.value =
        yearLevel.year_number || "";

    yearNameField.value =
        yearLevel.year_name || "";

    title.textContent =
        "Edit Academic Level";

    // updateLevelPlaceholder() is inside DOMContentLoaded,
    // so update the placeholders directly here.
    if (periodTypeField.value === "YEAR") {

        yearNumberField.placeholder = "e.g. 1";
        yearNameField.placeholder = "e.g. 1st Year";

    } else if (periodTypeField.value === "MONTH") {

        yearNumberField.placeholder = "e.g. 1";
        yearNameField.placeholder = "e.g. 1st Month";

    } else if (periodTypeField.value === "TERM") {

        yearNumberField.placeholder = "e.g. 1";
        yearNameField.placeholder = "e.g. 1st Term";

    }

    overlay.classList.add("show");

    document.body.style.overflow = "hidden";
}


// =====================================================
// DELETE ACADEMIC LEVEL
// =====================================================

function deleteYearLevel(yearLevel) {

    yearLevelToDelete = yearLevel;


    const overlay =
        document.getElementById(
            "deleteYearLevelModalOverlay"
        );


    const yearLevelName =
        document.getElementById(
            "deleteYearLevelName"
        );


    yearLevelName.textContent =
        getPeriodTypeDisplay(
            yearLevel.period_type
        ) +
        " - " +
        (
            yearLevel.year_number ||
            "—"
        ) +
        " - " +
        (
            yearLevel.year_name ||
            "Unnamed Academic Level"
        );


    overlay.classList.add("show");

    document.body.style.overflow = "hidden";
}


// =====================================================
// CLOSE DELETE MODAL
// =====================================================

function closeDeleteYearLevelModal() {

    const overlay =
        document.getElementById(
            "deleteYearLevelModalOverlay"
        );

    if (!overlay) {
        return;
    }

    overlay.classList.remove("show");

    document.body.style.overflow = "";

    yearLevelToDelete = null;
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
                "yearLevelModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addYearLevelBtn"
            );


        const closeButton =
            document.getElementById(
                "closeYearLevelModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelYearLevelModal"
            );


        const form =
            document.getElementById(
                "yearLevelForm"
            );


        const modalTitle =
            document.getElementById(
                "yearLevelModalTitle"
            );


        const searchInput =
            document.getElementById(
                "yearLevelSearch"
            );


        const tableBody =
            document.getElementById(
                "yearLevelTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        const pagination =
            document.getElementById(
                "yearLevelPagination"
            );


        const paginationInfo =
            document.getElementById(
                "yearLevelPaginationInfo"
            );


        const periodType =
            document.getElementById(
                "periodType"
            );


        const yearNumber =
            document.getElementById(
                "yearNumber"
            );


        const yearName =
            document.getElementById(
                "yearName"
            );


        // =================================================
        // PAGINATION SETTINGS
        // =================================================

        const ROWS_PER_PAGE = 10;

        let currentPage = 1;


        // =================================================
        // VIEW MODAL ELEMENTS
        // =================================================

        const viewOverlay =
            document.getElementById(
                "viewYearLevelModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewYearLevelModal"
            );


        const closeViewButtonBottom =
            document.getElementById(
                "closeViewYearLevelModalButton"
            );


        // =================================================
        // DELETE MODAL ELEMENTS
        // =================================================

        const deleteOverlay =
            document.getElementById(
                "deleteYearLevelModalOverlay"
            );


        const closeDeleteButton =
            document.getElementById(
                "closeDeleteYearLevelModal"
            );


        const cancelDeleteButton =
            document.getElementById(
                "cancelDeleteYearLevelModal"
            );


        const confirmDeleteButton =
            document.getElementById(
                "confirmDeleteYearLevelBtn"
            );


        // =================================================
        // AUTO CLOSE TOAST
        // =================================================

        const toast =
            document.getElementById(
                "toastMessage"
            );


        if (toast) {

            setTimeout(function () {

                closeToast();

            }, 4000);

        }


        // =================================================
        // UPDATE PLACEHOLDER
        // =================================================

        function updateLevelPlaceholder() {

            const selectedType =
                periodType.value;

            if (selectedType === "YEAR") {

                yearNumber.placeholder =
                    "e.g. 1";

                yearName.placeholder =
                    "e.g. 1st Year";

            }

            else if (selectedType === "MONTH") {

                yearNumber.placeholder =
                    "e.g. 1";

                yearName.placeholder =
                    "e.g. 1st Month";

            }

            else if (selectedType === "TERM") {

                yearNumber.placeholder =
                    "e.g. 1";

                yearName.placeholder =
                    "e.g. 1st Term";

            }

        }


        // =================================================
        // PERIOD TYPE CHANGE
        // =================================================

        periodType.addEventListener(
            "change",
            function () {

                updateLevelPlaceholder();

            }
        );


        // =================================================
        // OPEN ADD ACADEMIC LEVEL MODAL
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                form.reset();

                document.getElementById(
                    "yearLevelId"
                ).value = "";

                document.getElementById(
                    "formAction"
                ).value = "add";

                periodType.value = "YEAR";

                modalTitle.textContent =
                    "Add Academic Level";

                updateLevelPlaceholder();

                overlay.classList.add("show");

                document.body.style.overflow =
                    "hidden";

            }
        );


        // =================================================
        // CLOSE ADD / EDIT MODAL
        // =================================================

        function closeYearLevelModal() {

            overlay.classList.remove("show");

            document.body.style.overflow = "";

            form.reset();

            document.getElementById(
                "yearLevelId"
            ).value = "";

            document.getElementById(
                "formAction"
            ).value = "add";

            periodType.value = "YEAR";

            modalTitle.textContent =
                "Add Academic Level";

            updateLevelPlaceholder();
        }


        closeButton.addEventListener(
            "click",
            closeYearLevelModal
        );


        cancelButton.addEventListener(
            "click",
            closeYearLevelModal
        );


        // =================================================
        // CLICK OUTSIDE ADD / EDIT MODAL
        // =================================================

        overlay.addEventListener(
            "click",
            function (event) {

                if (event.target === overlay) {

                    closeYearLevelModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(
            "click",
            closeViewYearLevelModal
        );


        closeViewButtonBottom.addEventListener(
            "click",
            closeViewYearLevelModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (event.target === viewOverlay) {

                    closeViewYearLevelModal();

                }

            }
        );


        // =================================================
        // DELETE MODAL
        // =================================================

        closeDeleteButton.addEventListener(
            "click",
            closeDeleteYearLevelModal
        );


        cancelDeleteButton.addEventListener(
            "click",
            closeDeleteYearLevelModal
        );


        deleteOverlay.addEventListener(
            "click",
            function (event) {

                if (event.target === deleteOverlay) {

                    closeDeleteYearLevelModal();

                }

            }
        );


        // =================================================
        // CONFIRM DELETE
        // =================================================

        confirmDeleteButton.addEventListener(
            "click",
            function () {

                if (!yearLevelToDelete) {
                    return;
                }


                const deleteForm =
                    document.createElement("form");


                deleteForm.method = "POST";

                deleteForm.action = "";


                const actionInput =
                    document.createElement("input");

                actionInput.type = "hidden";
                actionInput.name = "action";
                actionInput.value = "delete";


                const idInput =
                    document.createElement("input");

                idInput.type = "hidden";
                idInput.name = "id";
                idInput.value =
                    yearLevelToDelete.id;


                deleteForm.appendChild(
                    actionInput
                );

                deleteForm.appendChild(
                    idInput
                );


                document.body.appendChild(
                    deleteForm
                );


                deleteForm.submit();

            }
        );


        // =================================================
        // ESC KEY
        // =================================================

        document.addEventListener(
            "keydown",
            function (event) {

                if (event.key !== "Escape") {
                    return;
                }


                if (
                    overlay.classList.contains(
                        "show"
                    )
                ) {

                    closeYearLevelModal();
                    return;

                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewYearLevelModal();
                    return;

                }


                if (
                    deleteOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeDeleteYearLevelModal();

                }

            }
        );


        // =================================================
        // GET ACADEMIC LEVEL ROWS
        // =================================================

        function getYearLevelRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-year-level-row="1"]'
                )
            );

        }


        // =================================================
        // GET FILTERED ROWS
        // =================================================

        function getFilteredYearLevels() {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            return getYearLevelRows()
                .filter(function (row) {

                    const searchData =
                        (
                            row.dataset.search ||
                            ""
                        )
                        .toLowerCase()
                        .trim();


                    return (
                        searchValue === "" ||
                        searchData.includes(
                            searchValue
                        )
                    );

                });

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
                document.createElement("button");


            button.type = "button";

            button.className =
                "year-level-page-btn";


            if (active) {

                button.classList.add(
                    "active"
                );

            }


            button.textContent = label;

            button.disabled = disabled;


            if (title) {

                button.title = title;

            }


            if (!disabled && !active) {

                button.addEventListener(
                    "click",
                    function () {

                        currentPage = page;

                        renderYearLevels();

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
        // ADD ELLIPSIS
        // =================================================

        function addEllipsis(container) {

            const span =
                document.createElement("span");


            span.className =
                "year-level-page-ellipsis";


            span.textContent = "...";


            container.appendChild(span);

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

            pagination.innerHTML = "";


            if (totalRows === 0) {

                paginationInfo.textContent = "";

                return;

            }


            paginationInfo.textContent =
                "Showing " +
                (startIndex + 1) +
                " to " +
                endIndex +
                " of " +
                totalRows +
                " academic levels";


            if (totalPages <= 1) {

                return;

            }


            // ---------------------------------------------
            // PREVIOUS
            // ---------------------------------------------

            const previousButton =
                createPageButton(
                    "‹",
                    currentPage - 1,
                    currentPage === 1,
                    false,
                    "Previous"
                );


            pagination.appendChild(
                previousButton
            );


            // ---------------------------------------------
            // PAGE NUMBERS
            // ---------------------------------------------

            if (totalPages <= 7) {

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

                // FIRST PAGE

                addPageButton(
                    pagination,
                    1,
                    1,
                    currentPage === 1
                );


                // LEFT ELLIPSIS

                if (currentPage > 4) {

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


                // RIGHT ELLIPSIS

                if (
                    currentPage <
                    totalPages - 3
                ) {

                    addEllipsis(
                        pagination
                    );

                }


                // LAST PAGE

                addPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentPage === totalPages
                );

            }


            // ---------------------------------------------
            // NEXT
            // ---------------------------------------------

            const nextButton =
                createPageButton(
                    "›",
                    currentPage + 1,
                    currentPage === totalPages,
                    false,
                    "Next"
                );


            pagination.appendChild(
                nextButton
            );

        }


        // =================================================
        // RENDER ACADEMIC LEVELS
        // =================================================

        function renderYearLevels() {

            const allRows =
                getYearLevelRows();


            const filteredRows =
                getFilteredYearLevels();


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


            // ---------------------------------------------
            // KEEP CURRENT PAGE VALID
            // ---------------------------------------------

            if (
                currentPage >
                totalPages
            ) {

                currentPage =
                    totalPages;

            }


            // ---------------------------------------------
            // CALCULATE RANGE
            // ---------------------------------------------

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


            // ---------------------------------------------
            // HIDE ALL ROWS
            // ---------------------------------------------

            allRows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );


            // ---------------------------------------------
            // SHOW CURRENT PAGE
            // ---------------------------------------------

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


            // ---------------------------------------------
            // HIDE DATABASE EMPTY ROW
            // ---------------------------------------------

            const noYearLevelsRow =
                document.getElementById(
                    "noYearLevelsRow"
                );


            if (noYearLevelsRow) {

                noYearLevelsRow.style.display =
                    "none";

            }


            // ---------------------------------------------
            // EMPTY STATE
            // ---------------------------------------------

            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            } else {

                emptyState.style.display =
                    "none";

            }


            // ---------------------------------------------
            // PAGINATION
            // ---------------------------------------------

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

                currentPage = 1;

                renderYearLevels();

            }
        );


        // =================================================
        // LEVEL NAME AUTO FORMAT
        // =================================================

        yearName.addEventListener(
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
                        );

            }
        );


        // =================================================
        // INITIAL PLACEHOLDER
        // =================================================

        updateLevelPlaceholder();


        // =================================================
        // INITIAL RENDER
        // =================================================

        renderYearLevels();

    }
);

</script>

</body>

</html>