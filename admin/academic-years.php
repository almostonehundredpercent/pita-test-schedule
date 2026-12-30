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
// FIRST NAME
// =====================================================

$nameParts = preg_split('/\s+/', trim($fullname));

$firstName =
    $nameParts[0] ??
    $fullname;

// =====================================================
// CURRENT PAGE
// =====================================================

$currentPage =
    basename($_SERVER['PHP_SELF']);

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/semester-years.php';
require_once __DIR__.'/scheduling-term.php';
require_once __DIR__.'/setup-helpers.php';

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';

$messageType = '';

// =====================================================
// READ ONE-TIME FLASH MESSAGE
// =====================================================

if (
    isset(
        $_SESSION['academic_year_flash_message']
    )
) {

    $message =
        $_SESSION[
            'academic_year_flash_message'
        ]['message'] ?? '';

    $messageType =
        $_SESSION[
            'academic_year_flash_message'
        ]['type'] ?? 'success';

    unset(
        $_SESSION[
            'academic_year_flash_message'
        ]
    );
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setAcademicYearFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION[
        'academic_year_flash_message'
    ] = [

        'message' => $message,

        'type' => $type

    ];
}

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
) {

    $action =
        $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD ACADEMIC YEAR
        // =================================================

        if (
            $action === 'add'
        ) {

            $academicYear =
                trim(
                    $_POST['academic_year'] ?? ''
                );

            $startDate =
                trim(
                    $_POST['start_date'] ?? ''
                );

            $endDate =
                trim(
                    $_POST['end_date'] ?? ''
                );

            $status =
                strtoupper(
                    trim(
                        $_POST['status'] ??
                        'UPCOMING'
                    )
                );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if (
                $academicYear === '' ||
                $startDate === '' ||
                $endDate === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            // ---------------------------------------------
            // ACADEMIC YEAR FORMAT
            // ---------------------------------------------

            if (
                !preg_match(
                    '/^\d{4}-\d{4}$/',
                    $academicYear
                )
            ) {

                throw new Exception(
                    'Academic Year must use the format YYYY-YYYY.'
                );
            }

            // ---------------------------------------------
            // VALIDATE ACADEMIC YEAR NUMBERS
            // ---------------------------------------------

            $yearParts =
                explode(
                    '-',
                    $academicYear
                );

            $startYear =
                intval(
                    $yearParts[0]
                );

            $endYear =
                intval(
                    $yearParts[1]
                );

            if (
                $endYear !==
                ($startYear + 1)
            ) {

                throw new Exception(
                    'Academic Year must contain consecutive years, such as 2026-2027.'
                );
            }

            // ---------------------------------------------
            // VALIDATE DATES
            // ---------------------------------------------

            if (!schoolYearDatesValid($academicYear,$startDate,$endDate)) {
                throw new Exception('Use valid dates starting in '.$startYear.' and ending in '.$endYear.'.');
            }
            $startDateObject =
                DateTime::createFromFormat(
                    'Y-m-d',
                    $startDate
                );

            $endDateObject =
                DateTime::createFromFormat(
                    'Y-m-d',
                    $endDate
                );

            if (
                !$startDateObject ||
                !$endDateObject
            ) {

                throw new Exception(
                    'Please provide valid start and end dates.'
                );
            }

            if (
                $endDateObject <
                $startDateObject
            ) {

                throw new Exception(
                    'End date cannot be earlier than the start date.'
                );
            }

            // ---------------------------------------------
            // VALIDATE STATUS
            // ---------------------------------------------

            if (
                !in_array(
                    $status,
                    [
                        'UPCOMING',
                        'ACTIVE',
                        'CLOSED'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid academic year status.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE ACADEMIC YEAR
            // ---------------------------------------------

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM academic_years
                     WHERE academic_year = ?
                     LIMIT 1"
                );

            $check->execute([
                $academicYear
            ]);

            if (
                $check->fetch()
            ) {

                throw new Exception(
                    'Academic Year already exists.'
                );
            }

            // ---------------------------------------------
            $previousYear = beginTermChange($pdo);
            // IF ACTIVE, CLOSE OTHER ACTIVE YEARS
            // ---------------------------------------------

            if (
                $status === 'ACTIVE'
            ) {

                $pdo->exec(
                    "UPDATE academic_years
                     SET status = 'CLOSED'
                     WHERE status = 'ACTIVE'"
                );
            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            $stmt =
                $pdo->prepare(
                    "INSERT INTO academic_years
                    (
                        academic_year,
                        start_date,
                        end_date,
                        status
                    )
                    VALUES
                    (
                        :academic_year,
                        :start_date,
                        :end_date,
                        :status
                    ) RETURNING id"
                );

            $stmt->execute([

                ':academic_year' =>
                    $academicYear,

                ':start_date' =>
                    $startDate,

                ':end_date' =>
                    $endDate,

                ':status' =>
                    $status

            ]);

            $newYear=(int)$stmt->fetchColumn();
            if (!empty($_POST['link_semesters'])) linkRegularSemesters($pdo,$newYear);
            finishYearChange($pdo,$previousYear);
            setAcademicYearFlashMessage(
                !empty($_POST['link_semesters']) ? 'Year and both semesters added. Confirm dates in Semesters.' : 'Academic Year successfully added.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // EDIT ACADEMIC YEAR
        // =================================================

        elseif (
            $action === 'edit'
        ) {

            $id =
                intval(
                    $_POST['id'] ?? 0
                );

            $academicYear =
                trim(
                    $_POST['academic_year'] ?? ''
                );

            $startDate =
                trim(
                    $_POST['start_date'] ?? ''
                );

            $endDate =
                trim(
                    $_POST['end_date'] ?? ''
                );

            $status =
                strtoupper(
                    trim(
                        $_POST['status'] ??
                        'UPCOMING'
                    )
                );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if (
                $id <= 0
            ) {

                throw new Exception(
                    'Invalid Academic Year.'
                );
            }

            if (
                $academicYear === '' ||
                $startDate === '' ||
                $endDate === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            // ---------------------------------------------
            // ACADEMIC YEAR FORMAT
            // ---------------------------------------------

            if (
                !preg_match(
                    '/^\d{4}-\d{4}$/',
                    $academicYear
                )
            ) {

                throw new Exception(
                    'Academic Year must use the format YYYY-YYYY.'
                );
            }

            // ---------------------------------------------
            // VALIDATE ACADEMIC YEAR NUMBERS
            // ---------------------------------------------

            $yearParts =
                explode(
                    '-',
                    $academicYear
                );

            $startYear =
                intval(
                    $yearParts[0]
                );

            $endYear =
                intval(
                    $yearParts[1]
                );

            if (
                $endYear !==
                ($startYear + 1)
            ) {

                throw new Exception(
                    'Academic Year must contain consecutive years, such as 2026-2027.'
                );
            }

            // ---------------------------------------------
            // VALIDATE DATES
            // ---------------------------------------------

            if (!schoolYearDatesValid($academicYear,$startDate,$endDate)) {
                throw new Exception('Use valid dates starting in '.$startYear.' and ending in '.$endYear.'.');
            }
            $startDateObject =
                DateTime::createFromFormat(
                    'Y-m-d',
                    $startDate
                );

            $endDateObject =
                DateTime::createFromFormat(
                    'Y-m-d',
                    $endDate
                );

            if (
                !$startDateObject ||
                !$endDateObject
            ) {

                throw new Exception(
                    'Please provide valid start and end dates.'
                );
            }

            if (
                $endDateObject <
                $startDateObject
            ) {

                throw new Exception(
                    'End date cannot be earlier than the start date.'
                );
            }

            // ---------------------------------------------
            // VALIDATE STATUS
            // ---------------------------------------------

            if (
                !in_array(
                    $status,
                    [
                        'UPCOMING',
                        'ACTIVE',
                        'CLOSED'
                    ],
                    true
                )
            ) {

                throw new Exception(
                    'Invalid academic year status.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE
            // ---------------------------------------------

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM academic_years
                     WHERE academic_year = ?
                     AND id != ?
                     LIMIT 1"
                );

            $check->execute([

                $academicYear,

                $id

            ]);

            if (
                $check->fetch()
            ) {

                throw new Exception(
                    'Another Academic Year already uses this value.'
                );
            }

            // ---------------------------------------------
            $previousYear = beginTermChange($pdo);
            require_once __DIR__.'/scheduling-term.php';
            foreach (schedulingCalendar($pdo) as $period) {
                if ((int)$period['year_id']===$id && ($startDate>$period['start_date'] || $endDate<$period['end_date'])) {
                    throw new RuntimeException('Keep all semester dates inside this academic year.');
                }
            }

            // IF ACTIVE, CLOSE OTHER ACTIVE YEARS
            // ---------------------------------------------

            if (
                $status === 'ACTIVE'
            ) {

                $pdo->prepare(
                    "UPDATE academic_years
                     SET status = 'CLOSED'
                     WHERE status = 'ACTIVE'
                     AND id != ?"
                )->execute([
                    $id
                ]);
            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            $stmt =
                $pdo->prepare(
                    "UPDATE academic_years
                     SET
                        academic_year = :academic_year,
                        start_date = :start_date,
                        end_date = :end_date,
                        status = :status
                     WHERE id = :id"
                );

            $stmt->execute([

                ':academic_year' =>
                    $academicYear,

                ':start_date' =>
                    $startDate,

                ':end_date' =>
                    $endDate,

                ':status' =>
                    $status,

                ':id' =>
                    $id

            ]);

            finishYearChange($pdo,$previousYear);
            setAcademicYearFlashMessage(
                'Academic Year successfully updated.',
                'success'
            );

            header(
                'Location: ' .
                $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // CLOSE ACADEMIC YEAR
        // =================================================

        elseif (
            $action === 'close'
        ) {

            $id =
                intval(
                    $_POST['id'] ?? 0
                );

            if (
                $id <= 0
            ) {

                throw new Exception(
                    'Invalid Academic Year.'
                );
            }

            $previousYear = beginTermChange($pdo);
            $stmt =
                $pdo->prepare(
                    "UPDATE academic_years
                     SET status = 'CLOSED'
                     WHERE id = ?"
                );

            $stmt->execute([
                $id
            ]);

            finishYearChange($pdo,$previousYear);
            setAcademicYearFlashMessage(
                'Academic Year has been closed.',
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
        if ($pdo->inTransaction()) $pdo->rollBack();

        setAcademicYearFlashMessage(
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
        if ($pdo->inTransaction()) $pdo->rollBack();

        setAcademicYearFlashMessage(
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
// FETCH ACADEMIC YEARS
// =====================================================

$academicYears = [];

try {

    $stmt =
        adminPreparedQuery($pdo,
            "SELECT
                id,
                academic_year,
                start_date,
                end_date,
                status,
                created_at
             FROM academic_years
             ORDER BY start_date DESC, academic_year DESC"
        );

    $academicYears =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    $message =
        'Unable to load Academic Years from the database: ' .
        $e->getMessage();

    $messageType =
        'danger';

    $academicYears = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalAcademicYears =
    count($academicYears);

$upcomingAcademicYears = 0;

$activeAcademicYears = 0;

$closedAcademicYears = 0;

foreach (
    $academicYears as $academicYear
) {

    switch (
        $academicYear['status']
    ) {

        case 'UPCOMING':

            $upcomingAcademicYears++;

            break;

        case 'ACTIVE':

            $activeAcademicYears++;

            break;

        case 'CLOSED':

            $closedAcademicYears++;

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
        Academic Years Management - PITA Smart Scheduler
    </title>

    <meta
        name="description"
        content="Academic Years Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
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
           ACADEMIC YEAR CARD
        ===================================================== */

        .academic-year-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .academic-year-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .academic-year-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .academic-year-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .academic-year-search {
            position: relative;
            min-width: 280px;
        }

        .academic-year-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .academic-year-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .academic-year-search input:focus {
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
            min-width: 160px;
        }

        .btn-add-academic-year {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-academic-year i {
            font-size: 18px;
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .academic-year-table {
            margin-bottom: 0;
        }

        .academic-year-table thead th {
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

        .academic-year-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .academic-year-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .academic-year-table tbody tr:hover {
            background: #fafcff;
        }

        .academic-year-value {
            display: inline-flex;
            align-items: center;
            padding: 6px 11px;
            border-radius: 7px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 12px;
            font-weight: 700;
        }

        .date-text {
            color: #495057;
            font-size: 12px;
            font-weight: 600;
        }

        .date-subtext {
            color: #899bbd;
            font-size: 10px;
            margin-top: 2px;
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

        .status-badge.upcoming {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .status-badge.active {
            background: #e9f8f0;
            color: #198754;
        }

        .status-badge.closed {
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

        .academic-year-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .academic-year-action-btn {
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

        .academic-year-action-btn:hover {
            transform: translateY(-1px);
        }

        .academic-year-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .academic-year-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .academic-year-action-btn.close:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .academic-year-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .academic-year-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .academic-year-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .academic-year-page-btn {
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

        .academic-year-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .academic-year-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .academic-year-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .academic-year-page-ellipsis {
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

        .academic-year-modal-overlay {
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

        .academic-year-modal-overlay.show {
            display: flex;
        }

        .academic-year-modal {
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

        .academic-year-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .academic-year-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .academic-year-modal-subtitle {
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

        .academic-year-modal-body {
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

        .academic-year-modal-footer {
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

        .view-academic-year-value {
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
           CLOSE CONFIRMATION MODAL
        ===================================================== */

        .close-confirm-modal {
            max-width: 500px;
        }

        .close-confirm-content {
            display: flex;
            align-items: flex-start;
            gap: 18px;
        }

        .close-confirm-icon {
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

        .close-confirm-text {
            flex: 1;
        }

        .close-confirm-text h5 {
            margin: 0 0 6px;
            color: #012970;
            font-size: 16px;
            font-weight: 700;
        }

        .close-confirm-text p {
            margin: 0 0 8px;
            color: #6c757d;
            font-size: 13px;
            line-height: 1.5;
        }

        .close-academic-year-name {
            display: inline-block;
            padding: 7px 10px;
            margin-bottom: 10px;
            border-radius: 7px;
            background: #eaf2ff;
            color: #012970;
            font-size: 13px;
            font-weight: 700;
        }

        .close-warning-text {
            margin-top: 5px !important;
            font-size: 12px !important;
        }

        .close-warning-text strong {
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

            .academic-year-pagination-wrapper {
                justify-content: center;
            }

            .academic-year-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .academic-year-toolbar {
                align-items: stretch;
            }

            .academic-year-toolbar-left {
                width: 100%;
            }

            .academic-year-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .btn-add-academic-year {
                width: 100%;
                justify-content: center;
            }

            .academic-year-card .card-body {
                padding: 16px;
            }

            .academic-year-table-wrapper {
                overflow-x: auto;
            }

            .academic-year-table {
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


<?php require __DIR__ . '/includes/admin-header.php'; ?>


<!-- =====================================================
     MAIN
====================================================== -->

<main
    id="main"
    class="main"
>

    <div class="pagetitle">

        <h1>
            Academic Years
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

                    <a href="academic-years.php">
                        Academic Years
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

    <?php foreach ($academicYears as $record): ?>
        <?php if (!schoolYearDatesValid($record['academic_year'],$record['start_date']??'',$record['end_date']??'')): ?>
            <div class="alert alert-warning">Check <?= htmlspecialchars($record['academic_year']) ?>. The dates do not match the academic year.
            <button class="btn btn-sm btn-outline-dark" type="button" onclick="editAcademicYear(<?= htmlspecialchars(json_encode($record),ENT_QUOTES) ?>)">Correct dates</button></div>
        <?php endif ?>
    <?php endforeach ?>
    <section class="section">

        <div class="row">

            <!-- TOTAL -->

            <div class="col-lg-3 col-md-6">

                <div class="card academic-year-card">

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
                                    Total Academic Years
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalAcademicYears ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- UPCOMING -->

            <div class="col-lg-3 col-md-6">

                <div class="card academic-year-card">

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

                                <i class="bi bi-calendar-plus"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Upcoming
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#0d6efd;
                                    "
                                >

                                    <?= $upcomingAcademicYears ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- ACTIVE -->

            <div class="col-lg-3 col-md-6">

                <div class="card academic-year-card">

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
                                    Active
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >

                                    <?= $activeAcademicYears ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- CLOSED -->

            <div class="col-lg-3 col-md-6">

                <div class="card academic-year-card">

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

                                <i class="bi bi-lock"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Closed
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6c757d;
                                    "
                                >

                                    <?= $closedAcademicYears ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ACADEMIC YEAR TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card academic-year-card">

                    <div class="card-body">

                        <div class="academic-year-toolbar">

                            <div class="academic-year-toolbar-left">

                                <div class="academic-year-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="academicYearSearch"
                                        class="form-control"
                                        placeholder="Search academic years..."
                                    >

                                </div>


                                <select
                                    id="statusFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Status
                                    </option>

                                    <option value="UPCOMING">
                                        Upcoming
                                    </option>

                                    <option value="ACTIVE">
                                        Active
                                    </option>

                                    <option value="CLOSED">
                                        Closed
                                    </option>

                                </select>

                            </div>


                            <button
                                type="button"
                                class="btn btn-primary btn-add-academic-year"
                                id="addAcademicYearBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Academic Year

                            </button>

                        </div>


                        <div class="academic-year-table-wrapper">

                            <table
                                class="table academic-year-table"
                                id="academicYearTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Academic Year
                                        </th>

                                        <th>
                                            Start Date
                                        </th>

                                        <th>
                                            End Date
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Created
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>

                                <tbody id="academicYearTableBody">

                                    <?php if (empty($academicYears)): ?>

                                        <tr
                                            id="noAcademicYearsRow"
                                        >

                                            <td
                                                colspan="6"
                                                class="text-center text-muted py-4"
                                            >

                                                No academic years have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach (
                                            $academicYears
                                            as $academicYear
                                        ): ?>

                                            <?php

                                            $searchData =
                                                strtolower(
                                                    implode(
                                                        ' ',
                                                        [
                                                            $academicYear[
                                                                'academic_year'
                                                            ] ?? '',

                                                            $academicYear[
                                                                'start_date'
                                                            ] ?? '',

                                                            $academicYear[
                                                                'end_date'
                                                            ] ?? '',

                                                            $academicYear[
                                                                'status'
                                                            ] ?? ''
                                                        ]
                                                    )
                                                );

                                            $statusClass =
                                                strtolower(
                                                    $academicYear[
                                                        'status'
                                                    ] ??
                                                    'upcoming'
                                                );

                                            $statusText =
                                                ucfirst(
                                                    strtolower(
                                                        $academicYear[
                                                            'status'
                                                        ] ??
                                                        'UPCOMING'
                                                    )
                                                );

                                            $startDateDisplay =
                                                !empty(
                                                    $academicYear[
                                                        'start_date'
                                                    ]
                                                )
                                                    ? date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $academicYear[
                                                                'start_date'
                                                            ]
                                                        )
                                                    )
                                                    : '—';

                                            $endDateDisplay =
                                                !empty(
                                                    $academicYear[
                                                        'end_date'
                                                    ]
                                                )
                                                    ? date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $academicYear[
                                                                'end_date'
                                                            ]
                                                        )
                                                    )
                                                    : '—';

                                            $createdDateDisplay =
                                                !empty(
                                                    $academicYear[
                                                        'created_at'
                                                    ]
                                                )
                                                    ? date(
                                                        'M d, Y',
                                                        strtotime(
                                                            $academicYear[
                                                                'created_at'
                                                            ]
                                                        )
                                                    )
                                                    : '—';

                                            ?>

                                            <tr
                                                data-academic-year-row="1"
                                                data-status="<?= htmlspecialchars(
                                                    $academicYear['status']
                                                ) ?>"
                                                data-search="<?= htmlspecialchars(
                                                    $searchData
                                                ) ?>"
                                            >

                                                <!-- ACADEMIC YEAR -->

                                                <td>

                                                    <span
                                                        class="academic-year-value"
                                                    >

                                                        <i
                                                            class="bi bi-calendar3 me-2"
                                                        ></i>

                                                        <?= htmlspecialchars(
                                                            $academicYear[
                                                                'academic_year'
                                                            ]
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <!-- START DATE -->

                                                <td>

                                                    <div
                                                        class="date-text"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $startDateDisplay
                                                        ) ?>

                                                    </div>

                                                    <div
                                                        class="date-subtext"
                                                    >

                                                        Academic Start

                                                    </div>

                                                </td>


                                                <!-- END DATE -->

                                                <td>

                                                    <div
                                                        class="date-text"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $endDateDisplay
                                                        ) ?>

                                                    </div>

                                                    <div
                                                        class="date-subtext"
                                                    >

                                                        Academic End

                                                    </div>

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


                                                <!-- CREATED -->

                                                <td>

                                                    <div
                                                        class="date-text"
                                                    >

                                                        <?= htmlspecialchars(
                                                            $createdDateDisplay
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <!-- ACTIONS -->

                                                <td>

                                                    <div
                                                        class="academic-year-actions"
                                                    >

                                                        <!-- VIEW -->

                                                        <button
                                                            type="button"
                                                            class="academic-year-action-btn view"
                                                            title="View"
                                                            onclick='viewAcademicYear(<?= json_encode(
                                                                $academicYear,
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
                                                            class="academic-year-action-btn edit"
                                                            title="Edit"
                                                            onclick='editAcademicYear(<?= json_encode(
                                                                $academicYear,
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
                                                            $academicYear[
                                                                'status'
                                                            ] !== 'CLOSED'
                                                        ): ?>

                                                            <!-- CLOSE -->

                                                            <button
                                                                type="button"
                                                                class="academic-year-action-btn close"
                                                                title="Close Academic Year"
                                                                onclick='closeAcademicYear(<?= json_encode(
                                                                    $academicYear,
                                                                    JSON_HEX_TAG |
                                                                    JSON_HEX_APOS |
                                                                    JSON_HEX_QUOT |
                                                                    JSON_HEX_AMP
                                                                ) ?>)'
                                                            >

                                                                <i
                                                                    class="bi bi-lock"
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
                            class="academic-year-pagination-wrapper"
                        >

                            <div
                                id="academicYearPaginationInfo"
                                class="academic-year-pagination-info"
                            ></div>

                            <div
                                id="academicYearPagination"
                                class="academic-year-pagination"
                            ></div>

                        </div>


                        <!-- =================================================
                             EMPTY STATE
                        ================================================== -->

                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-calendar-x"></i>

                            <h5>
                                No Academic Years Found
                            </h5>

                            <p>
                                No academic years match your current search or filter.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT ACADEMIC YEAR MODAL
====================================================== -->

<div
    id="academicYearModalOverlay"
    class="academic-year-modal-overlay"
>

    <div
        class="academic-year-modal"
        id="academicYearModal"
    >

        <div class="academic-year-modal-header">

            <div>

                <h5
                    class="academic-year-modal-title"
                    id="academicYearModalTitle"
                >
                    Add Academic Year
                </h5>

                <p
                    class="academic-year-modal-subtitle"
                >
                    Configure the academic year and its operating period.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeAcademicYearModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="academic-year-modal-body">

            <form
                id="academicYearForm"
                method="POST"
                action=""
            >

                <label id="link-semesters" class="mb-3 small"><input type="checkbox" name="link_semesters" value="1" checked>
                    Create links for 1st and 2nd Semester. Confirm dates in Semesters.</label>
                <input
                    type="hidden"
                    id="academicYearId"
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

                    <div class="col-12">

                        <label
                            class="form-label"
                            for="academicYear"
                        >
                            Academic Year
                        </label>

                        <input
                            type="text"
                            id="academicYear"
                            name="academic_year"
                            class="form-control"
                            placeholder="e.g. 2026-2027"
                            maxlength="20"
                            required
                        >

                        <div
                            class="form-text"
                            style="font-size:11px;"
                        >

                            Use the format YYYY-YYYY.

                        </div>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="startDate"
                        >
                            Start Date
                        </label>

                        <input
                            type="date"
                            id="startDate"
                            name="start_date"
                            class="form-control"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="endDate"
                        >
                            End Date
                        </label>

                        <input
                            type="date"
                            id="endDate"
                            name="end_date"
                            class="form-control"
                            required
                        >

                    </div>


                    <div class="col-12">

                        <label
                            class="form-label"
                            for="academicYearStatus"
                        >
                            Status
                        </label>

                        <select
                            id="academicYearStatus"
                            name="status"
                            class="form-select"
                            required
                        >

                            <option value="UPCOMING">
                                Upcoming
                            </option>

                            <option value="ACTIVE">
                                Active
                            </option>

                            <option value="CLOSED">
                                Closed
                            </option>

                        </select>

                        <div
                            class="form-text"
                            style="font-size:11px;"
                        >

                            Only one academic year can be active at a time.

                        </div>

                    </div>

                </div>

            </form>

        </div>


        <div class="academic-year-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelAcademicYearModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="academicYearForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Academic Year

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW ACADEMIC YEAR MODAL
====================================================== -->

<div
    id="viewAcademicYearModalOverlay"
    class="academic-year-modal-overlay"
>

    <div
        class="academic-year-modal"
        id="viewAcademicYearModal"
    >

        <div class="academic-year-modal-header">

            <div>

                <h5 class="academic-year-modal-title">
                    Academic Year Information
                </h5>

                <p class="academic-year-modal-subtitle">
                    View academic year details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewAcademicYearModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="academic-year-modal-body">

            <div class="row g-3">

                <div class="col-12">

                    <label class="form-label">
                        Academic Year
                    </label>

                    <div
                        class="view-academic-year-value"
                        id="viewAcademicYear"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Start Date
                    </label>

                    <div
                        class="view-academic-year-value"
                        id="viewStartDate"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        End Date
                    </label>

                    <div
                        class="view-academic-year-value"
                        id="viewEndDate"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        id="viewAcademicYearStatus"
                        style="
                            min-height:42px;
                            display:flex;
                            align-items:center;
                        "
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Created
                    </label>

                    <div
                        class="view-academic-year-value"
                        id="viewCreatedAt"
                    >
                        —
                    </div>

                </div>

            </div>

        </div>


        <div class="academic-year-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewAcademicYearModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     CLOSE ACADEMIC YEAR CONFIRMATION MODAL
====================================================== -->

<div
    id="closeAcademicYearModalOverlay"
    class="academic-year-modal-overlay"
>

    <div
        class="academic-year-modal close-confirm-modal"
        id="closeAcademicYearConfirmModal"
    >

        <div class="academic-year-modal-header">

            <div>

                <h5 class="academic-year-modal-title">
                    Close Academic Year
                </h5>

                <p class="academic-year-modal-subtitle">
                    Confirm that you want to close this academic year.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeCloseAcademicYearModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="academic-year-modal-body">

            <div class="close-confirm-content">

                <div class="close-confirm-icon">

                    <i class="bi bi-exclamation-triangle"></i>

                </div>


                <div class="close-confirm-text">

                    <h5>
                        Close this academic year?
                    </h5>

                    <p>
                        You are about to close:
                    </p>

                    <div
                        id="closeAcademicYearName"
                        class="close-academic-year-name"
                    >
                        —
                    </div>

                    <p class="close-warning-text">

                        The academic year will remain in the database,
                        but its status will be changed to
                        <strong>Closed</strong>.

                    </p>

                </div>

            </div>

        </div>


        <div class="academic-year-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelCloseAcademicYearModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmCloseAcademicYearBtn"
            >

                <i class="bi bi-lock me-1"></i>

                Close Academic Year

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     FOOTER
====================================================== -->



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
// ACADEMIC YEAR TO CLOSE
// =====================================================

let academicYearToClose = null;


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
// FORMAT DATE
// =====================================================

function formatAcademicYearDate(
    dateString
) {

    if (!dateString) {

        return "—";

    }

    const parts =
        dateString.split("-");

    if (
        parts.length !== 3
    ) {

        return dateString;

    }

    const date =
        new Date(
            parts[0],
            parts[1] - 1,
            parts[2]
        );

    return date.toLocaleDateString(
        "en-US",
        {
            month: "short",
            day: "2-digit",
            year: "numeric"
        }
    );

}


// =====================================================
// STATUS HTML
// =====================================================

function getAcademicYearStatusHtml(
    status
) {

    status =
        status ||
        "UPCOMING";

    let statusClass =
        "upcoming";

    let statusText =
        "Upcoming";

    if (
        status === "ACTIVE"
    ) {

        statusClass =
            "active";

        statusText =
            "Active";

    } else if (
        status === "CLOSED"
    ) {

        statusClass =
            "closed";

        statusText =
            "Closed";

    }

    return `
        <span class="status-badge ${statusClass}">
            <span class="status-dot"></span>
            ${statusText}
        </span>
    `;

}


// =====================================================
// VIEW ACADEMIC YEAR
// =====================================================

function viewAcademicYear(
    academicYear
) {

    document.getElementById(
        "viewAcademicYear"
    ).textContent =
        academicYear.academic_year ||
        "—";


    document.getElementById(
        "viewStartDate"
    ).textContent =
        formatAcademicYearDate(
            academicYear.start_date
        );


    document.getElementById(
        "viewEndDate"
    ).textContent =
        formatAcademicYearDate(
            academicYear.end_date
        );


    document.getElementById(
        "viewAcademicYearStatus"
    ).innerHTML =
        getAcademicYearStatusHtml(
            academicYear.status
        );


    document.getElementById(
        "viewCreatedAt"
    ).textContent =
        formatAcademicYearDate(
            academicYear.created_at
                ? academicYear.created_at.substring(
                    0,
                    10
                )
                : ""
        );


    document.getElementById(
        "viewAcademicYearModalOverlay"
    ).classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CLOSE VIEW MODAL
// =====================================================

function closeViewAcademicYearModal() {

    const overlay =
        document.getElementById(
            "viewAcademicYearModalOverlay"
        );

    overlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

}


// =====================================================
// EDIT ACADEMIC YEAR
// =====================================================

function editAcademicYear(
    academicYear
) {

    const overlay =
        document.getElementById(
            "academicYearModalOverlay"
        );


    document.getElementById(
        "academicYearId"
    ).value =
        academicYear.id || "";


    document.getElementById(
        "formAction"
    ).value =
        "edit";


    document.getElementById(
        "academicYear"
    ).value =
        academicYear.academic_year || "";
    document.getElementById("link-semesters").hidden=true;


    document.getElementById(
        "startDate"
    ).value =
        academicYear.start_date || "";


    document.getElementById(
        "endDate"
    ).value =
        academicYear.end_date || "";


    document.getElementById(
        "academicYearStatus"
    ).value =
        academicYear.status ||
        "UPCOMING";


    document.getElementById(
        "academicYearModalTitle"
    ).textContent =
        "Edit Academic Year";


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CLOSE ACADEMIC YEAR
// =====================================================

function closeAcademicYear(
    academicYear
) {

    academicYearToClose =
        academicYear;


    const overlay =
        document.getElementById(
            "closeAcademicYearModalOverlay"
        );


    document.getElementById(
        "closeAcademicYearName"
    ).textContent =
        academicYear.academic_year ||
        "—";


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CLOSE CONFIRMATION MODAL
// =====================================================

function closeCloseAcademicYearModal() {

    const overlay =
        document.getElementById(
            "closeAcademicYearModalOverlay"
        );

    overlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

    academicYearToClose =
        null;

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
                "academicYearModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addAcademicYearBtn"
            );


        const closeButton =
            document.getElementById(
                "closeAcademicYearModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelAcademicYearModal"
            );


        const form =
            document.getElementById(
                "academicYearForm"
            );


        const modalTitle =
            document.getElementById(
                "academicYearModalTitle"
            );


        const searchInput =
            document.getElementById(
                "academicYearSearch"
            );


        const statusFilter =
            document.getElementById(
                "statusFilter"
            );


        const tableBody =
            document.getElementById(
                "academicYearTableBody"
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
                "academicYearPagination"
            );


        const paginationInfo =
            document.getElementById(
                "academicYearPaginationInfo"
            );


        const ROWS_PER_PAGE =
            10;


        let currentAcademicYearPage =
            1;


        // =================================================
        // VIEW MODAL
        // =================================================

        const viewOverlay =
            document.getElementById(
                "viewAcademicYearModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewAcademicYearModal"
            );


        const closeViewButtonBottom =
            document.getElementById(
                "closeViewAcademicYearModalButton"
            );


        // =================================================
        // CLOSE MODAL
        // =================================================

        const closeOverlay =
            document.getElementById(
                "closeAcademicYearModalOverlay"
            );


        const closeCloseButton =
            document.getElementById(
                "closeCloseAcademicYearModal"
            );


        const cancelCloseButton =
            document.getElementById(
                "cancelCloseAcademicYearModal"
            );


        const confirmCloseButton =
            document.getElementById(
                "confirmCloseAcademicYearBtn"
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
        // OPEN ADD MODAL
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                form.reset();
                document.getElementById('link-semesters').hidden=false;
                const suggestion=<?= json_encode(nextAcademicYear($academicYears)) ?>;
                for (const [key,value] of Object.entries(suggestion)) document.getElementById(key).value=value;



                document.getElementById(
                    "academicYearId"
                ).value =
                    "";


                document.getElementById(
                    "formAction"
                ).value =
                    "add";


                document.getElementById(
                    "academicYearStatus"
                ).value =
                    "UPCOMING";


                modalTitle.textContent =
                    "Add Academic Year";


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

        function closeAcademicYearModal() {

            overlay.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            form.reset();


            document.getElementById(
                "academicYearId"
            ).value =
                "";


            document.getElementById(
                "formAction"
            ).value =
                "add";


            document.getElementById(
                "academicYearStatus"
            ).value =
                "UPCOMING";


            modalTitle.textContent =
                "Add Academic Year";

        }


        closeButton.addEventListener(
            "click",
            closeAcademicYearModal
        );


        cancelButton.addEventListener(
            "click",
            closeAcademicYearModal
        );


        // =================================================
        // CLICK OUTSIDE ADD / EDIT
        // =================================================

        overlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === overlay
                ) {

                    closeAcademicYearModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(
            "click",
            closeViewAcademicYearModal
        );


        closeViewButtonBottom.addEventListener(
            "click",
            closeViewAcademicYearModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === viewOverlay
                ) {

                    closeViewAcademicYearModal();

                }

            }
        );


        // =================================================
        // CLOSE ACADEMIC YEAR MODAL
        // =================================================

        closeCloseButton.addEventListener(
            "click",
            closeCloseAcademicYearModal
        );


        cancelCloseButton.addEventListener(
            "click",
            closeCloseAcademicYearModal
        );


        closeOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === closeOverlay
                ) {

                    closeCloseAcademicYearModal();

                }

            }
        );


        // =================================================
        // CONFIRM CLOSE
        // =================================================

        confirmCloseButton.addEventListener(
            "click",
            function () {

                if (
                    !academicYearToClose
                ) {

                    return;

                }


                const closeForm =
                    document.createElement(
                        "form"
                    );


                closeForm.method =
                    "POST";


                closeForm.action =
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
                    "close";


                const idInput =
                    document.createElement(
                        "input"
                    );


                idInput.type =
                    "hidden";


                idInput.name =
                    "id";


                idInput.value =
                    academicYearToClose.id;


                closeForm.appendChild(
                    actionInput
                );


                closeForm.appendChild(
                    idInput
                );


                document.body.appendChild(
                    closeForm
                );


                closeForm.submit();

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

                    closeAcademicYearModal();

                    return;

                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewAcademicYearModal();

                    return;

                }


                if (
                    closeOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeCloseAcademicYearModal();

                }

            }
        );


        // =================================================
        // ACADEMIC YEAR INPUT
        // =================================================

        document
            .getElementById(
                "academicYear"
            )
            .addEventListener(
                "input",
                function () {

                    this.value =
                        this.value.replace(
                            /[^0-9-]/g,
                            ""
                        );

                }
            );


        // =================================================
        // DATE VALIDATION
        // =================================================

        form.addEventListener(
            "submit",
            function (event) {

                const startDate =
                    document.getElementById(
                        "startDate"
                    ).value;


                const endDate =
                    document.getElementById(
                        "endDate"
                    ).value;


                if (
                    startDate &&
                    endDate &&
                    endDate < startDate
                ) {

                    event.preventDefault();

                    alert(
                        "End date cannot be earlier than the start date."
                    );

                }

            }
        );


        // =================================================
        // GET ALL ROWS
        // =================================================

        function getAcademicYearRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-academic-year-row="1"]'
                )
            );

        }


        // =================================================
        // GET FILTERED ROWS
        // =================================================

        function getFilteredAcademicYearRows() {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const selectedStatus =
                statusFilter.value;


            return getAcademicYearRows()
                .filter(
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


                        const matchesSearch =
                            searchValue === "" ||
                            searchData.includes(
                                searchValue
                            );


                        const matchesStatus =
                            selectedStatus === "ALL" ||
                            rowStatus === selectedStatus;


                        return (
                            matchesSearch &&
                            matchesStatus
                        );

                    }
                );

        }


        // =================================================
        // CREATE PAGINATION BUTTON
        // =================================================

        function createAcademicYearPageButton(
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
                "academic-year-page-btn";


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

                        currentAcademicYearPage =
                            page;

                        renderAcademicYears();

                    }
                );

            }


            return button;

        }


        // =================================================
        // ADD PAGE BUTTON
        // =================================================

        function addAcademicYearPageButton(
            container,
            page,
            label = page,
            active = false
        ) {

            container.appendChild(
                createAcademicYearPageButton(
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

        function addAcademicYearPageEllipsis(
            container
        ) {

            const span =
                document.createElement(
                    "span"
                );


            span.className =
                "academic-year-page-ellipsis";


            span.textContent =
                "...";


            container.appendChild(
                span
            );

        }


        // =================================================
        // RENDER PAGINATION
        // =================================================

        function renderAcademicYearPagination(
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
                " academic years";


            if (
                totalPages <= 1
            ) {

                return;

            }


            // -----------------------------------------
            // PREVIOUS
            // -----------------------------------------

            const previousButton =
                createAcademicYearPageButton(
                    "‹",
                    currentAcademicYearPage - 1,
                    currentAcademicYearPage === 1,
                    false,
                    "Previous"
                );


            pagination.appendChild(
                previousButton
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

                    addAcademicYearPageButton(
                        pagination,
                        page,
                        page,
                        page ===
                        currentAcademicYearPage
                    );

                }

            } else {

                addAcademicYearPageButton(
                    pagination,
                    1,
                    1,
                    currentAcademicYearPage === 1
                );


                if (
                    currentAcademicYearPage > 4
                ) {

                    addAcademicYearPageEllipsis(
                        pagination
                    );

                }


                const startPage =
                    Math.max(
                        2,
                        currentAcademicYearPage - 1
                    );


                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentAcademicYearPage + 1
                    );


                for (
                    let page = startPage;
                    page <= endPage;
                    page++
                ) {

                    addAcademicYearPageButton(
                        pagination,
                        page,
                        page,
                        page ===
                        currentAcademicYearPage
                    );

                }


                if (
                    currentAcademicYearPage <
                    totalPages - 3
                ) {

                    addAcademicYearPageEllipsis(
                        pagination
                    );

                }


                addAcademicYearPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentAcademicYearPage ===
                    totalPages
                );

            }


            // -----------------------------------------
            // NEXT
            // -----------------------------------------

            const nextButton =
                createAcademicYearPageButton(
                    "›",
                    currentAcademicYearPage + 1,
                    currentAcademicYearPage ===
                    totalPages,
                    false,
                    "Next"
                );


            pagination.appendChild(
                nextButton
            );

        }


        // =================================================
        // RENDER ACADEMIC YEARS
        // =================================================

        function renderAcademicYears() {

            const allRows =
                getAcademicYearRows();


            const filteredRows =
                getFilteredAcademicYearRows();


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
                currentAcademicYearPage >
                totalPages
            ) {

                currentAcademicYearPage =
                    totalPages;

            }

            const startIndex =
                (
                    currentAcademicYearPage - 1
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


            allRows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );


            visibleRows.forEach(
                function (row) {

                    row.style.display =
                        "";

                }
            );

            const noAcademicYearsRow =
                document.getElementById(
                    "noAcademicYearsRow"
                );


            if (
                noAcademicYearsRow
            ) {

                noAcademicYearsRow.style.display =
                    "none";

            }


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

            renderAcademicYearPagination(
                totalRows,
                totalPages,
                startIndex,
                endIndex
            );

        }

        searchInput.addEventListener(
            "input",
            function () {

                currentAcademicYearPage =
                    1;

                renderAcademicYears();

            }
        );

        statusFilter.addEventListener(
            "change",
            function () {

                currentAcademicYearPage =
                    1;

                renderAcademicYears();

            }
        );

        renderAcademicYears();

    }
);

</script>

</body>

</html>
