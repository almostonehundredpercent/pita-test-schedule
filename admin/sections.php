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
$firstName = $nameParts[0] ?? $fullname;

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__.'/scheduling-term.php';
require_once __DIR__.'/setup-helpers.php';
$blockTerm=workingSchedulingTerm($pdo);
function blockEnrollment(PDO $db,array $term): array {
    if (!$term) return [];
    $q=$db->prepare("SELECT program_id,year_level_id,COUNT(DISTINCT student_id) AS total
        FROM student_registrations WHERE academic_year_id=? AND semester_id=?
        AND status IN ('ACTIVE','APPROVED','ENROLLED') GROUP BY program_id,year_level_id");
    $q->execute([$term['year_id'],$term['semester_id']]);
    $counts=[];
    foreach ($q as $row) $counts[$row['program_id'].'-'.$row['year_level_id']]=(int)$row['total'];
    return $counts;
}
$blockCounts=blockEnrollment($pdo,$blockTerm);


// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

if (isset($_SESSION['section_flash_message'])) {

    $message =
        $_SESSION['section_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['section_flash_message']['type'] ?? 'success';

    unset($_SESSION['section_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setSectionFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['section_flash_message'] = [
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
        // ADD SECTION
        // =================================================

        if ($action==='generate_blocks') {
            $program=(int)($_POST['program_id'] ?? 0);
            $level=(int)($_POST['year_level_id'] ?? 0);
            $total=filter_var($_POST['total'] ?? '',FILTER_VALIDATE_INT);
            $limit=filter_var($_POST['limit'] ?? '',FILTER_VALIDATE_INT);
            if (!$blockTerm || calendarKey($blockTerm)!==($_POST['period'] ?? '')) throw new DomainException('Reload the current semester.');
            if (!$limit || !$total || $limit>999 || $total>25974) throw new DomainException('Check class size and enrollment.');
            $pdo->beginTransaction();
            $pdo->exec('LOCK TABLE sections IN SHARE ROW EXCLUSIVE MODE');
            $q=$pdo->prepare("SELECT p.program_code,y.year_number FROM programs p CROSS JOIN year_levels y
                WHERE p.id=? AND p.status='ACTIVE' AND y.id=? AND y.period_type='YEAR'");
            $q->execute([$program,$level]);
            $pair=$q->fetch(PDO::FETCH_ASSOC);
            if (!$pair) throw new DomainException('Choose an active program and year level.');
            $q=$pdo->prepare('SELECT section_name,status,capacity FROM sections WHERE program_id=? AND year_level_id=?');
            $q->execute([$program,$level]);
            $plan=planBlocks($total,$limit,$q->fetchAll(PDO::FETCH_ASSOC),$pair['program_code'].'-'.$pair['year_number']);
            $insert=$pdo->prepare("INSERT INTO sections(program_id,year_level_id,section_name,section_code,capacity,meeting_pattern,status)
                VALUES (?,?,?,?,?,'FLEX','ACTIVE')");
            foreach ($plan as [$letter,$code,$size]) $insert->execute([$program,$level,$letter,$code,$size]);
            $pdo->commit();
            setSectionFlashMessage($plan ? 'Added '.implode(', ',array_column($plan,1)).'.' : 'Existing blocks already cover this enrollment.','success');
            header('Location: sections.php',true,303);
            exit;
        }
        if ($action === 'add') {

            $programId = (int) ($_POST['program_id'] ?? 0);

            $yearLevelId = (int) ($_POST['year_level_id'] ?? 0);

            $sectionName = trim(
                $_POST['section_name'] ?? ''
            );

            $sectionCode = trim(
                $_POST['section_code'] ?? ''
            );

            $capacity = (int) (
                $_POST['capacity'] ?? 0
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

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

            if ($sectionName === '') {

                throw new Exception(
                    'Please enter a section name.'
                );
            }

            if ($sectionCode === '') {

                throw new Exception(
                    'Please enter a section code.'
                );
            }

            $pattern = $_POST['meeting_pattern'] ?? 'FLEX';
            if (!in_array($pattern,['FLEX','MWF','TTH'],true)) throw new Exception('Invalid meeting pattern.');
            if ($capacity < 1) {

                throw new Exception(
                    'Enter the number of enrolled students in this block.'
                );
            }

            // ---------------------------------------------
            // CHECK PROGRAM
            // ---------------------------------------------

            $checkProgram = $pdo->prepare(
                "SELECT id
                 FROM programs
                 WHERE id = ?
                 LIMIT 1"
            );

            $checkProgram->execute([
                $programId
            ]);

            if (!$checkProgram->fetch()) {

                throw new Exception(
                    'Selected program does not exist.'
                );
            }

            // ---------------------------------------------
            // CHECK YEAR LEVEL
            // ---------------------------------------------

            $checkYearLevel = $pdo->prepare(
                "SELECT id
                 FROM year_levels
                 WHERE id = ?
                 LIMIT 1"
            );

            $checkYearLevel->execute([
                $yearLevelId
            ]);

            if (!$checkYearLevel->fetch()) {

                throw new Exception(
                    'Selected year level does not exist.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE SECTION CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM sections
                 WHERE LOWER(section_code) = LOWER(?)
                 LIMIT 1"
            );

            $check->execute([
                $sectionCode
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Section code already exists.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE SECTION
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM sections
                 WHERE program_id = ?
                   AND year_level_id = ?
                   AND LOWER(section_name) = LOWER(?)
                 LIMIT 1"
            );

            $check->execute([
                $programId,
                $yearLevelId,
                $sectionName
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'This section already exists for the selected program and year level.'
                );
            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "INSERT INTO sections
                (
                    program_id,
                    year_level_id,
                    section_name,
                    section_code,
                    capacity, meeting_pattern,
                    status
                )
                VALUES
                (
                    :program_id,
                    :year_level_id,
                    :section_name,
                    :section_code,
                    :capacity, :meeting_pattern,
                    'ACTIVE'
                )"
            );

            $stmt->execute([
                ':program_id' => $programId,
                ':year_level_id' => $yearLevelId,
                ':section_name' => $sectionName,
                ':section_code' => $sectionCode,
                ':meeting_pattern' => $pattern, ':capacity' => $capacity
            ]);

            setSectionFlashMessage(
                'Section successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // EDIT SECTION
        // =================================================

        elseif ($action === 'edit') {

            $id = (int) ($_POST['id'] ?? 0);

            $programId = (int) ($_POST['program_id'] ?? 0);

            $yearLevelId = (int) ($_POST['year_level_id'] ?? 0);

            $sectionName = trim(
                $_POST['section_name'] ?? ''
            );

            $sectionCode = trim(
                $_POST['section_code'] ?? ''
            );

            $capacity = (int) (
                $_POST['capacity'] ?? 0
            );

            $status = strtoupper(
                trim($_POST['status'] ?? 'ACTIVE')
            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if ($id <= 0) {

                throw new Exception(
                    'Invalid section.'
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

            if ($sectionName === '') {

                throw new Exception(
                    'Please enter a section name.'
                );
            }

            if ($sectionCode === '') {

                throw new Exception(
                    'Please enter a section code.'
                );
            }

            $pattern = $_POST['meeting_pattern'] ?? 'FLEX';
            if (!in_array($pattern,['FLEX','MWF','TTH'],true)) throw new Exception('Invalid meeting pattern.');
            if ($capacity < 1) {

                throw new Exception(
                    'Enter the number of enrolled students in this block.'
                );
            }

            if (
                !in_array(
                    $status,
                    ['ACTIVE', 'INACTIVE'],
                    true
                )
            ) {

                $status = 'ACTIVE';
            }

            // ---------------------------------------------
            // CHECK DUPLICATE SECTION CODE
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM sections
                 WHERE LOWER(section_code) = LOWER(?)
                   AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $sectionCode,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another section already uses this section code.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE SECTION
            // ---------------------------------------------

            $check = $pdo->prepare(
                "SELECT id
                 FROM sections
                 WHERE program_id = ?
                   AND year_level_id = ?
                   AND LOWER(section_name) = LOWER(?)
                   AND id != ?
                 LIMIT 1"
            );

            $check->execute([
                $programId,
                $yearLevelId,
                $sectionName,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'This section already exists for the selected program and year level.'
                );
            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE sections
                 SET
                    program_id = :program_id,
                    year_level_id = :year_level_id,
                    section_name = :section_name,
                    section_code = :section_code,
                    capacity = :capacity, meeting_pattern = :meeting_pattern,
                    status = :status
                 WHERE id = :id"
            );

            $stmt->execute([
                ':program_id' => $programId,
                ':year_level_id' => $yearLevelId,
                ':section_name' => $sectionName,
                ':section_code' => $sectionCode,
                ':meeting_pattern' => $pattern, ':capacity' => $capacity,
                ':status' => $status,
                ':id' => $id
            ]);

            setSectionFlashMessage(
                'Section successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }


        // =================================================
        // TOGGLE SECTION STATUS
        // =================================================

        elseif ($action === 'toggle_status') {

            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {

                throw new Exception(
                    'Invalid section.'
                );
            }

            // ---------------------------------------------
            // GET CURRENT STATUS
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "SELECT
                    section_name,
                    status
                 FROM sections
                 WHERE id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $id
            ]);

            $section = $stmt->fetch();

            if (!$section) {

                throw new Exception(
                    'Section not found.'
                );
            }

            $currentStatus = strtoupper(
                trim($section['status'] ?? '')
            );

            $newStatus =
                $currentStatus === 'ACTIVE'
                    ? 'INACTIVE'
                    : 'ACTIVE';

            // ---------------------------------------------
            // UPDATE STATUS
            // ---------------------------------------------

            $stmt = $pdo->prepare(
                "UPDATE sections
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

            setSectionFlashMessage(
                'Section "' .
                $section['section_name'] .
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
        if ($pdo->inTransaction()) $pdo->rollBack();

        setSectionFlashMessage(
            'Unable to save blocks. Check for a duplicate block code and try again.',
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();

        setSectionFlashMessage(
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
// FETCH PROGRAMS
// =====================================================

$programs = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            program_name,
            program_code
         FROM programs
         ORDER BY program_name ASC"
    );

    $programs =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $programs = [];
}

// =====================================================
// FETCH YEAR LEVELS
// =====================================================

$yearLevels = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            id,
            year_number,
            year_name,period_type
         FROM year_levels
         ORDER BY year_number ASC"
    );

    $yearLevels =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $yearLevels = [];
}

// =====================================================
// FETCH SECTIONS
// =====================================================

$sections = [];

try {

    $stmt = adminPreparedQuery($pdo,
        "SELECT
            s.id,
            s.program_id,
            s.year_level_id,
            s.section_name,
            s.section_code,
            s.capacity, s.meeting_pattern,
            s.status,
            s.created_at,

            p.program_name,
            p.program_code,

            yl.year_number,
            yl.year_name

         FROM sections s

         INNER JOIN programs p
             ON p.id = s.program_id

         INNER JOIN year_levels yl
             ON yl.id = s.year_level_id

         ORDER BY
             p.program_name ASC,
             yl.year_number ASC,
             s.section_name ASC"
    );

    $sections =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load sections from the database: ' .
        $e->getMessage();

    $messageType = 'danger';

    $sections = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalSections = count($sections);

$activeSections = 0;
$inactiveSections = 0;

foreach ($sections as $section) {

    $sectionStatus = strtoupper(
        trim($section['status'] ?? '')
    );

    if ($sectionStatus === 'ACTIVE') {

        $activeSections++;

    } else {

        $inactiveSections++;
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
        Sections Management - PITA Smart Scheduler
    </title>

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

        .sections-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .sections-card .card-body {
            padding: 24px;
        }

        /* =====================================================
           TOOLBAR
        ===================================================== */

        .section-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .section-toolbar-left {
            display: grid;
            grid-template-columns: minmax(220px, 1.5fr) repeat(3, minmax(135px, 1fr));
            align-items: center;
            gap: 10px;
            flex: 1 1 720px;
            max-width: 1000px;
        }

        .section-search {
            position: relative;
            min-width: 0;
        }

        .section-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .section-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .section-status-filter,
        .section-filter {
            width: 100%;
            min-width: 0;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .btn-add-section {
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

        .section-table-wrapper {
            overflow-x: auto;
        }

        .section-table {
            margin-bottom: 0;
            width: 100%;
        }

        .section-table thead th {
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

        .section-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .section-table tbody tr:hover {
            background: #fafcff;
        }

        .section-name {
            font-weight: 700;
            color: #012970;
        }

        .section-code {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 11px;
            font-weight: 700;
        }

        .program-name {
            color: #012970;
            font-weight: 600;
        }

        .program-code {
            color: #899bbd;
            font-size: 11px;
        }

        html[data-theme="dark"] body #sidebar ~ #main .section-table .program-code {
            display: inline-block !important;
            width: max-content !important;
            max-width: 100% !important;
            box-sizing: border-box;
            margin-top: 4px;
            padding: 2px 6px;
            border-radius: 4px;
        }

        .year-level {
            color: #495057;
            font-weight: 600;
        }

        .capacity {
            color: #495057;
            font-weight: 600;
        }

        /* =====================================================
           STATUS BADGES
        ===================================================== */

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .status-active {
            background: #e8f7ee;
            color: #198754;
        }

        .status-inactive {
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
           ACTION BUTTONS
        ===================================================== */

        .section-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .section-action-btn {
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

        .section-action-btn:hover {
            transform: translateY(-1px);
        }

        .section-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .section-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .section-action-btn.status:hover {
            background: #e8f7ee;
            color: #198754;
        }

        /* =====================================================
           PAGINATION
        ===================================================== */

        .section-pagination-wrapper {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
            align-items: center;
            gap: 15px;
            margin-top: 20px;
        }

        .section-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 500;
        }

        .section-pagination {
            display: flex;
            grid-column: 2;
            justify-self: center;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .section-page-btn {
            min-width: 34px;
            height: 34px;
            padding: 0 9px;
            border: 1px solid #dce4ef;
            border-radius: 7px;
            background: #fff;
            color: #6c757d;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .section-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #bcd2f5;
            color: #0d6efd;
        }

        .section-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .section-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .section-page-ellipsis {
            min-width: 25px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        /* =====================================================
           MODAL
        ===================================================== */

        .section-modal-overlay {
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

        .section-modal-overlay.show {
            display: flex;
        }

        .section-modal {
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

        .section-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .section-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .section-modal-subtitle {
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

        .section-modal-body {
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

        .section-modal-footer {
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

        .view-info-row {
            margin-bottom: 15px;
        }

        .view-info-label {
            color: #899bbd;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 5px;
        }

        .view-info-value {
            padding: 11px 13px;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            background: #f8faff;
            color: #012970;
            font-size: 13px;
            font-weight: 600;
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
           RESPONSIVE
        ===================================================== */

        @media (max-width: 1199px) {
            .section-toolbar-left {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                flex-basis: 100%;
                max-width: none;
            }

            .btn-add-section {
                margin-left: auto;
            }
        }

        @media (max-width: 767px) {

            .section-search {
                min-width: 0;
                width: 100%;
            }

            .section-toolbar-left {
                grid-template-columns: minmax(0, 1fr);
                width: 100%;
            }

            .section-status-filter,
            .section-filter {
                width: 100%;
                max-width: none;
            }

            .btn-add-section {
                width: 100%;
                justify-content: center;
            }

            .section-table-wrapper {
                overflow-x: auto;
            }

            .section-table {
                min-width: 950px;
            }

            .section-pagination-wrapper {
                grid-template-columns: minmax(0, 1fr);
                justify-items: center;
                gap: 10px;
            }

            .section-pagination-info,
            .section-pagination { grid-column: 1; }

        }

        @media (max-width: 576px) {

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
                max-width: none;
            }

            .section-pagination {
                width: 100%;
                justify-content: center;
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
            Sections / Blocks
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

                    <a href="sections.php">
                        Sections 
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

    <?php if ($blockTerm): ?>
    <details class="card p-3 mb-3">
        <summary class="fw-semibold text-primary">Generate blocks from enrollment</summary>
        <p class="small my-2">Enrollment comes from <?= htmlspecialchars($blockTerm['academic_year'].' · '.$blockTerm['semester_name']) ?>.
        Existing active headcounts count toward the total. New blocks are shared across terms. Students stay in their current blocks.</p>
        <form id="block-batch" method="post" class="row g-2 align-items-end">
            <input type="hidden" name="action" value="generate_blocks">
            <input type="hidden" name="period" value="<?= calendarKey($blockTerm) ?>">
            <label class="col-md-3">Program<select class="form-select" name="program_id" required>
                <option value="">Select program</option>
                <?php foreach ($programs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['program_code']) ?></option><?php endforeach ?>
            </select></label>
            <label class="col-md-2">Year<select class="form-select" name="year_level_id" required>
                <option value="">Select year</option>
                <?php foreach ($yearLevels as $y): if ($y['period_type']!=='YEAR') continue; ?><option value="<?= (int)$y['id'] ?>"><?= htmlspecialchars($y['year_name']) ?></option><?php endforeach ?>
            </select></label>
            <label class="col-md-2">Enrollment<input type="number" min="1" max="25974" name="total" required class="form-control"></label>
            <label class="col-md-2">Max per block<input type="number" min="1" max="999" name="limit" required class="form-control"></label>
            <div class="col-md-3"><button class="btn btn-primary">Generate blocks</button></div>
        </form>
        <script>
        (() => {
            const fields=document.getElementById('block-batch').elements,counts=<?= json_encode($blockCounts) ?>;
            for(const el of [fields.program_id,fields.year_level_id]) el.addEventListener('change',()=>{
                fields.total.value=counts[fields.program_id.value+'-'+fields.year_level_id.value] ?? '';
            });
        })();
        </script>
    </details>
    <?php endif ?>
    <section class="section">

        <div class="row">

            <div class="col-lg-4 col-md-6">

                <div class="card sections-card">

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

                                <i class="bi bi-diagram-3"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Sections
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalSections ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card sections-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="
                                    width:45px;
                                    height:45px;
                                    background:#e8f7ee;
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
                                    Active Sections
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >

                                    <?= $activeSections ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card sections-card">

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
                                    Inactive Sections
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6c757d;
                                    "
                                >

                                    <?= $inactiveSections ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         SECTIONS TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card sections-card">

                    <div class="card-body">

                        <div class="section-toolbar">

                            <div class="section-toolbar-left">

                                <div class="section-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="sectionSearch"
                                        class="form-control"
                                        placeholder="Search sections..."
                                        autocomplete="off"
                                    >

                                </div>


                                <select
                                    id="sectionProgramFilter"
                                    class="form-select section-filter"
                                    aria-label="Filter by program"
                                >
                                    <option value="">All Programs</option>
                                    <?php foreach ($programs as $program): ?>
                                        <option value="<?= (int) $program['id'] ?>">
                                            <?= htmlspecialchars(
                                                $program['program_code'] . ' — ' . $program['program_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select
                                    id="sectionYearFilter"
                                    class="form-select section-filter"
                                    aria-label="Filter by year level"
                                >
                                    <option value="">All Year Levels</option>
                                    <?php foreach ($yearLevels as $yearLevel): ?>
                                        <option value="<?= (int) $yearLevel['id'] ?>">
                                            <?= htmlspecialchars($yearLevel['year_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select
                                    id="sectionStatusFilter"
                                    class="form-select section-status-filter"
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
                                class="btn btn-primary btn-add-section"
                                id="addSectionBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Section

                            </button>

                        </div>


                        <div class="section-table-wrapper">

                            <table
                                class="table section-table"
                                id="sectionTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            #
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
                                            Code
                                        </th>

                                        <th>
                                            Headcount
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="sectionTableBody">

                                    <?php if (empty($sections)): ?>

                                        <tr
                                            id="noSectionsDatabaseRow"
                                            class="database-empty-row"
                                        >

                                            <td
                                                colspan="8"
                                                class="text-center text-muted py-4"
                                            >

                                                No sections have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($sections as $index => $section): ?>

                                            <?php

                                            $sectionStatus = strtoupper(
                                                trim(
                                                    $section['status'] ?? ''
                                                )
                                            );

                                            $searchData = strtolower(
                                                implode(
                                                    ' ',
                                                    [
                                                        $section['program_name'] ?? '',
                                                        $section['program_code'] ?? '',
                                                        $section['year_name'] ?? '',
                                                        $section['section_name'] ?? '',
                                                        $section['section_code'] ?? '',
                                                        $sectionStatus
                                                    ]
                                                )
                                            );

                                            ?>

                                            <tr
                                                class="section-data-row"
                                                data-search="<?= htmlspecialchars($searchData, ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= htmlspecialchars(strtolower($sectionStatus), ENT_QUOTES, 'UTF-8') ?>"
                                                data-program-id="<?= (int) $section['program_id'] ?>"
                                                data-year-level-id="<?= (int) $section['year_level_id'] ?>"
                                            >

                                                <td>

                                                    <span
                                                        class="row-number"
                                                        style="
                                                            font-weight:600;
                                                            color:#899bbd;
                                                        "
                                                    >

                                                        <?= $index + 1 ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="program-name">

                                                        <?= htmlspecialchars(
                                                            $section['program_name']
                                                        ) ?>

                                                    </div>

                                                    <?php if (!empty($section['program_code'])): ?>

                                                        <div class="program-code">

                                                            <?= htmlspecialchars(
                                                                $section['program_code']
                                                            ) ?>

                                                        </div>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <span class="year-level">

                                                        <?= htmlspecialchars(
                                                            $section['year_name']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="section-name">

                                                        <?= htmlspecialchars(
                                                            $section['section_name']
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span class="section-code">

                                                        <?= htmlspecialchars(
                                                            $section['section_code']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="capacity">

                                                        <?= (int) $section['capacity'] ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <?php if ($sectionStatus === 'ACTIVE'): ?>

                                                        <span class="status-badge status-active">

                                                            <span class="status-dot"></span>

                                                            Active

                                                        </span>

                                                    <?php else: ?>

                                                        <span class="status-badge status-inactive">

                                                            <span class="status-dot"></span>

                                                            Inactive

                                                        </span>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <div class="section-actions">

                                                        <!-- VIEW -->

                                                        <button
                                                            type="button"
                                                            class="section-action-btn view"
                                                            title="View"
                                                            onclick='viewSection(<?= json_encode(
                                                                $section,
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
                                                            class="section-action-btn edit"
                                                            title="Edit"
                                                            onclick='editSection(<?= json_encode(
                                                                $section,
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
                                                            class="section-action-btn status"
                                                            title="<?= $sectionStatus === 'ACTIVE' ? 'Deactivate' : 'Activate' ?>"
                                                            onclick='toggleSectionStatus(<?= json_encode(
                                                                $section,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i
                                                                class="bi <?= $sectionStatus === 'ACTIVE'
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
                             EMPTY SEARCH/FILTER STATE
                        ================================================== -->

                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-diagram-3"></i>

                            <h5>
                                No Sections Found
                            </h5>

                            <p>
                                No sections match your current search or filter.
                            </p>

                        </div>


                        <!-- =================================================
                             PAGINATION
                        ================================================== -->

                        <div
                            id="sectionPaginationWrapper"
                            class="section-pagination-wrapper"
                        >

                            <div
                                id="sectionPaginationInfo"
                                class="section-pagination-info"
                            >
                                Showing 0 to 0 of 0 sections
                            </div>

                            <ul
                                id="sectionPagination"
                                class="section-pagination"
                            ></ul>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT SECTION MODAL
====================================================== -->

<div
    id="sectionModalOverlay"
    class="section-modal-overlay"
>

    <div class="section-modal">

        <div class="section-modal-header">

            <div>

                <h5
                    class="section-modal-title"
                    id="sectionModalTitle"
                >
                    Add Section
                </h5>

                <p class="section-modal-subtitle">
                    Configure a class section.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeSectionModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="section-modal-body">

            <form
                id="sectionForm"
                method="POST"
            >

                <input
                    type="hidden"
                    id="sectionId"
                    name="id"
                >

                <input
                    type="hidden"
                    id="sectionFormAction"
                    name="action"
                    value="add"
                >


                <div class="row g-3">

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
                                    value="<?= (int) $program['id'] ?>"
                                    data-code="<?= htmlspecialchars($program['program_code'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                    <?= htmlspecialchars(
                                        $program['program_name']
                                    ) ?>

                                    <?php if (!empty($program['program_code'])): ?>

                                        -
                                        <?= htmlspecialchars(
                                            $program['program_code']
                                        ) ?>

                                    <?php endif; ?>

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
                                    value="<?= (int) $yearLevel['id'] ?>"
                                    data-level="<?= (int)$yearLevel['year_number'] ?>"
                                >

                                    <?= htmlspecialchars(
                                        $yearLevel['year_name']
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="sectionName"
                        >
                            Section Name
                        </label>

                        <input
                            type="text"
                            id="sectionName"
                            name="section_name"
                            class="form-control"
                            placeholder="e.g. Section A"
                            maxlength="50"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="sectionCode"
                        >
                            Section Code
                        </label>

                        <input
                            type="text"
                            id="sectionCode"
                            name="section_code"
                            class="form-control"
                            placeholder="e.g. BSIT-1A"
                            maxlength="50"
                            required
                        >

                    </div>


                    <div class="col-md-6">

                        <label class="form-label" for="meetingPattern">Meeting days</label>
                        <select id="meetingPattern" name="meeting_pattern" class="form-select mb-3">
                            <option value="FLEX">Flexible (Monday to Saturday)</option>
                            <option value="MWF">Monday, Wednesday, Friday</option>
                            <option value="TTH">Tuesday, Thursday</option>
                        </select>
                        <label
                            class="form-label"
                            for="capacity"
                        >
                            Enrolled students
                        </label>

                        <input
                            type="number"
                            id="capacity"
                            name="capacity"
                            class="form-control"
                            min="1"
                            placeholder="e.g. 40"
                            required
                        >

                    </div>


                    <div
                        class="col-md-6"
                        id="statusFieldContainer"
                        style="display:none;"
                    >

                        <label
                            class="form-label"
                            for="sectionStatus"
                        >
                            Status
                        </label>

                        <select
                            id="sectionStatus"
                            name="status"
                            class="form-select"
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

            </form>

        </div>


        <div class="section-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelSectionModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="sectionForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Section

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW SECTION MODAL
====================================================== -->

<div
    id="viewSectionModalOverlay"
    class="section-modal-overlay"
>

    <div class="section-modal">

        <div class="section-modal-header">

            <div>

                <h5 class="section-modal-title">
                    Section Information
                </h5>

                <p class="section-modal-subtitle">
                    View section details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewSectionModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="section-modal-body">

            <div class="row">

                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Program
                        </div>

                        <div
                            class="view-info-value"
                            id="viewProgram"
                        >
                            —
                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Year Level
                        </div>

                        <div
                            class="view-info-value"
                            id="viewYearLevel"
                        >
                            —
                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Section Name
                        </div>

                        <div
                            class="view-info-value"
                            id="viewSectionName"
                        >
                            —
                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Section Code
                        </div>

                        <div
                            class="view-info-value"
                            id="viewSectionCode"
                        >
                            —
                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Headcount
                        </div>

                        <div
                            class="view-info-value"
                            id="viewCapacity"
                        >
                            —
                        </div>

                    </div>

                </div>


                <div class="col-md-6">

                    <div class="view-info-row">

                        <div class="view-info-label">
                            Status
                        </div>

                        <div
                            class="view-info-value"
                            id="viewStatus"
                        >
                            —
                        </div>

                    </div>

                </div>

            </div>

        </div>


        <div class="section-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewSectionModalButton"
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
    id="statusSectionModalOverlay"
    class="section-modal-overlay"
>

    <div
        class="section-modal"
        style="max-width:500px;"
    >

        <div class="section-modal-header">

            <div>

                <h5
                    class="section-modal-title"
                    id="statusModalTitle"
                >
                    Change Section Status
                </h5>

                <p class="section-modal-subtitle">
                    Confirm this status change.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeStatusSectionModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="section-modal-body">

            <div
                class="d-flex align-items-start gap-3"
            >

                <div
                    class="rounded-circle d-flex align-items-center justify-content-center"
                    style="
                        width:50px;
                        height:50px;
                        min-width:50px;
                        background:#eaf2ff;
                        color:#0d6efd;
                    "
                >

                    <i class="bi bi-toggle-on fs-4"></i>

                </div>


                <div style="width:100%;">

                    <h5
                        style="
                            color:#012970;
                            font-size:16px;
                            font-weight:700;
                        "
                    >

                        <span id="statusModalQuestion">
                            Change this section's status?
                        </span>

                    </h5>


                    <p
                        style="
                            color:#6c757d;
                            font-size:12px;
                            margin-bottom:6px;
                        "
                    >

                        Program:

                        <strong
                            id="statusProgramName"
                            style="color:#012970;"
                        >
                            —
                        </strong>

                    </p>


                    <p
                        style="
                            color:#6c757d;
                            font-size:12px;
                            margin-bottom:6px;
                        "
                    >

                        Year Level:

                        <strong
                            id="statusYearLevelName"
                            style="color:#012970;"
                        >
                            —
                        </strong>

                    </p>


                    <p
                        style="
                            color:#6c757d;
                            font-size:12px;
                            margin-bottom:10px;
                        "
                    >

                        Section:

                        <strong
                            id="statusSectionName"
                            style="color:#012970;"
                        >
                            —
                        </strong>

                    </p>


                    <p
                        id="statusModalDescription"
                        style="
                            color:#6c757d;
                            font-size:12px;
                            margin-bottom:0;
                        "
                    >
                        —
                    </p>

                </div>

            </div>

        </div>


        <div class="section-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelStatusSectionModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-primary btn-modal"
                id="confirmStatusSectionBtn"
            >

                Confirm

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
// GLOBAL STATUS TARGET
// =====================================================

let sectionToToggle = null;


// =====================================================
// PAGINATION SETTINGS
// =====================================================

const SECTION_ROWS_PER_PAGE = 10;

let currentSectionPage = 1;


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


// =====================================================
// VIEW SECTION
// =====================================================

function viewSection(section) {

    document.getElementById(
        "viewProgram"
    ).textContent =
        section.program_name || "—";


    document.getElementById(
        "viewYearLevel"
    ).textContent =
        section.year_name || "—";


    document.getElementById(
        "viewSectionName"
    ).textContent =
        section.section_name || "—";


    document.getElementById(
        "viewSectionCode"
    ).textContent =
        section.section_code || "—";


    document.getElementById(
        "viewCapacity"
    ).textContent =
        (section.capacity ?? 0) +
        " students";


    document.getElementById(
        "viewStatus"
    ).textContent =
        section.status || "—";


    document
        .getElementById(
            "viewSectionModalOverlay"
        )
        .classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// EDIT SECTION
// =====================================================

function editSection(section) {

    document.getElementById(
        "sectionModalTitle"
    ).textContent =
        "Edit Section";


    document.getElementById(
        "sectionId"
    ).value =
        section.id || "";


    document.getElementById(
        "sectionFormAction"
    ).value =
        "edit";


    document.getElementById(
        "programId"
    ).value =
        section.program_id || "";


    document.getElementById(
        "yearLevelId"
    ).value =
        section.year_level_id || "";


    document.getElementById(
        "sectionName"
    ).value =
        section.section_name || "";


    document.getElementById(
        "sectionCode"
    ).value =
        section.section_code || "";


    document.getElementById(
        "capacity"
    ).value =
        section.capacity || 0;
    document.getElementById('meetingPattern').value = section.meeting_pattern || 'FLEX';


    document.getElementById(
        "sectionStatus"
    ).value =
        (
            section.status || "ACTIVE"
        ).toUpperCase();


    document.getElementById(
        "statusFieldContainer"
    ).style.display =
        "block";


    document
        .getElementById(
            "sectionModalOverlay"
        )
        .classList.add("show");


    document.body.style.overflow =
        "hidden";
}


// =====================================================
// TOGGLE SECTION STATUS
// =====================================================

function toggleSectionStatus(section) {

    sectionToToggle = section;


    const currentStatus =
        (
            section.status || ""
        )
        .toString()
        .toUpperCase()
        .trim();


    const newStatus =
        currentStatus === "ACTIVE"
            ? "INACTIVE"
            : "ACTIVE";


    document.getElementById(
        "statusProgramName"
    ).textContent =
        section.program_name ||
        "Unnamed Program";


    document.getElementById(
        "statusYearLevelName"
    ).textContent =
        section.year_name ||
        "Unnamed Year Level";


    document.getElementById(
        "statusSectionName"
    ).textContent =
        section.section_name ||
        "Unnamed Section";


    document.getElementById(
        "statusModalQuestion"
    ).textContent =
        newStatus === "ACTIVE"
            ? "Activate this section?"
            : "Deactivate this section?";


    document.getElementById(
        "statusModalDescription"
    ).textContent =
        newStatus === "ACTIVE"
            ? "This section will become available for scheduling."
            : "This section will no longer be available for new scheduling assignments.";


    document.getElementById(
        "statusModalTitle"
    ).textContent =
        newStatus === "ACTIVE"
            ? "Activate Section"
            : "Deactivate Section";


    document
        .getElementById(
            "statusSectionModalOverlay"
        )
        .classList.add("show");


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
        // ADD / EDIT MODAL
        // =================================================

        const sectionOverlay =
            document.getElementById(
                "sectionModalOverlay"
            );

        const addButton =
            document.getElementById(
                "addSectionBtn"
            );

        const closeSectionButton =
            document.getElementById(
                "closeSectionModal"
            );

        const cancelSectionButton =
            document.getElementById(
                "cancelSectionModal"
            );

        const sectionForm =
            document.getElementById(
                "sectionForm"
            );

        const sectionModalTitle =
            document.getElementById(
                "sectionModalTitle"
            );

        const statusFieldContainer =
            document.getElementById(
                "statusFieldContainer"
            );


        // =================================================
        // VIEW MODAL
        // =================================================

        const viewOverlay =
            document.getElementById(
                "viewSectionModalOverlay"
            );

        const closeViewButton =
            document.getElementById(
                "closeViewSectionModal"
            );

        const closeViewBottom =
            document.getElementById(
                "closeViewSectionModalButton"
            );


        // =================================================
        // STATUS MODAL
        // =================================================

        const statusOverlay =
            document.getElementById(
                "statusSectionModalOverlay"
            );

        const closeStatusButton =
            document.getElementById(
                "closeStatusSectionModal"
            );

        const cancelStatusButton =
            document.getElementById(
                "cancelStatusSectionModal"
            );

        const confirmStatusButton =
            document.getElementById(
                "confirmStatusSectionBtn"
            );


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
        // ADD SECTION
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                sectionForm.reset();

                document.getElementById(
                    "sectionId"
                ).value = "";

                document.getElementById(
                    "sectionFormAction"
                ).value = "add";

                document.getElementById(
                    "sectionStatus"
                ).value = "ACTIVE";

                statusFieldContainer.style.display =
                    "none";

                sectionModalTitle.textContent =
                    "Add Section";

                sectionOverlay.classList.add(
                    "show"
                );

                document.body.style.overflow =
                    "hidden";

            }
        );


        // =================================================
        // CLOSE SECTION MODAL
        // =================================================

        function closeSectionModal() {

            sectionOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

            sectionForm.reset();

            document.getElementById(
                "sectionId"
            ).value = "";

            document.getElementById(
                "sectionFormAction"
            ).value = "add";

            statusFieldContainer.style.display =
                "none";

            sectionModalTitle.textContent =
                "Add Section";
        }


        closeSectionButton.addEventListener(
            "click",
            closeSectionModal
        );


        cancelSectionButton.addEventListener(
            "click",
            closeSectionModal
        );


        // =================================================
        // CLICK OUTSIDE SECTION MODAL
        // =================================================

        sectionOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    sectionOverlay
                ) {

                    closeSectionModal();

                }

            }
        );


        // =================================================
        // VIEW MODAL CLOSE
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


        closeViewBottom.addEventListener(
            "click",
            closeViewModal
        );


        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target === viewOverlay
                ) {

                    closeViewModal();

                }

            }
        );


        // =================================================
        // STATUS MODAL CLOSE
        // =================================================

        function closeStatusModal() {

            statusOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

            sectionToToggle = null;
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
                    event.target === statusOverlay
                ) {

                    closeStatusModal();

                }

            }
        );


        // =================================================
        // CONFIRM STATUS
        // =================================================

        confirmStatusButton.addEventListener(
            "click",
            function () {

                if (!sectionToToggle) {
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
                    sectionToToggle.id;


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
        // SEARCH + PROGRAM + YEAR + STATUS + PAGINATION
        // =================================================

        const searchInput =
            document.getElementById(
                "sectionSearch"
            );

        const statusFilter =
            document.getElementById(
                "sectionStatusFilter"
            );

        const programFilter =
            document.getElementById(
                "sectionProgramFilter"
            );

        const yearFilter =
            document.getElementById(
                "sectionYearFilter"
            );

        const tableBody =
            document.getElementById(
                "sectionTableBody"
            );

        const emptyState =
            document.getElementById(
                "emptyState"
            );

        const paginationWrapper =
            document.getElementById(
                "sectionPaginationWrapper"
            );

        const pagination =
            document.getElementById(
                "sectionPagination"
            );

        const paginationInfo =
            document.getElementById(
                "sectionPaginationInfo"
            );


        // =================================================
        // GET DATA ROWS
        // =================================================

        function getSectionRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    "tr.section-data-row"
                )
            );

        }


        // =================================================
        // GET FILTERED ROWS
        // =================================================

        function getFilteredSectionRows() {

            const searchValue =
                (
                    searchInput.value || ""
                )
                .toLowerCase()
                .trim();


            const selectedStatus =
                (
                    statusFilter.value || ""
                )
                .toLowerCase()
                .trim();


            const selectedProgram =
                programFilter.value || "";

            const selectedYear =
                yearFilter.value || "";

            const rows =
                getSectionRows();


            return rows.filter(
                function (row) {

                    const searchData =
                        (
                            row.dataset.search || ""
                        )
                        .toLowerCase()
                        .trim();


                    const rowStatus =
                        (
                            row.dataset.status || ""
                        )
                        .toLowerCase()
                        .trim();


                    const matchesSearch =
                        searchValue === "" ||
                        searchData.includes(
                            searchValue
                        );


                    const matchesStatus =
                        selectedStatus === "" ||
                        rowStatus === selectedStatus;

                    const matchesProgram =
                        selectedProgram === "" ||
                        row.dataset.programId === selectedProgram;

                    const matchesYear =
                        selectedYear === "" ||
                        row.dataset.yearLevelId === selectedYear;


                    return (
                        matchesSearch &&
                        matchesStatus &&
                        matchesProgram &&
                        matchesYear
                    );

                }
            );

        }


        // =================================================
        // CREATE PAGINATION BUTTON
        // =================================================

        function createPageButton(
            label,
            page,
            options = {}
        ) {

            const li =
                document.createElement(
                    "li"
                );

            const button =
                document.createElement(
                    "button"
                );


            button.type =
                "button";

            button.className =
                "section-page-btn";


            button.textContent =
                label;


            if (options.active) {

                button.classList.add(
                    "active"
                );

            }


            if (options.disabled) {

                button.disabled =
                    true;

            }


            if (!options.disabled) {

                button.addEventListener(
                    "click",
                    function () {

                        currentSectionPage =
                            page;

                        renderSections();

                        window.scrollTo({
                            top:
                                document.getElementById(
                                    "sectionTable"
                                ).getBoundingClientRect()
                                    .top +
                                window.pageYOffset -
                                120,
                            behavior:
                                "smooth"
                        });

                    }
                );

            }


            li.appendChild(
                button
            );

            return li;

        }


        // =================================================
        // CREATE ELLIPSIS
        // =================================================

        function createEllipsis() {

            const li =
                document.createElement(
                    "li"
                );

            const span =
                document.createElement(
                    "span"
                );

            span.className =
                "section-page-ellipsis";

            span.textContent =
                "…";

            li.appendChild(
                span
            );

            return li;

        }


        // =================================================
        // BUILD PAGE NUMBERS
        // =================================================

        function renderPagination(
            totalItems,
            totalPages
        ) {

            pagination.innerHTML =
                "";


            if (
                totalItems === 0 ||
                totalPages <= 1
            ) {

                paginationWrapper.style.display =
                    totalItems === 0
                        ? "none"
                        : "";

                return;

            }


            paginationWrapper.style.display =
                "";


            // ---------------------------------------------
            // PREVIOUS
            // ---------------------------------------------

            pagination.appendChild(
                createPageButton(
                    "‹",
                    Math.max(
                        1,
                        currentSectionPage - 1
                    ),
                    {
                        disabled:
                            currentSectionPage === 1
                    }
                )
            );


            // ---------------------------------------------
            // PAGE NUMBERS
            // ---------------------------------------------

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


                if (currentSectionPage > 4) {

                    pages.push("ellipsis");

                }


                const start =
                    Math.max(
                        2,
                        currentSectionPage - 1
                    );

                const end =
                    Math.min(
                        totalPages - 1,
                        currentSectionPage + 1
                    );


                for (
                    let i = start;
                    i <= end;
                    i++
                ) {

                    pages.push(i);

                }


                if (
                    currentSectionPage <
                    totalPages - 3
                ) {

                    pages.push("ellipsis");

                }


                pages.push(totalPages);

            }


            pages.forEach(
                function (page) {

                    if (
                        page === "ellipsis"
                    ) {

                        pagination.appendChild(
                            createEllipsis()
                        );

                        return;

                    }


                    pagination.appendChild(
                        createPageButton(
                            page,
                            page,
                            {
                                active:
                                    page ===
                                    currentSectionPage
                            }
                        )
                    );

                }
            );


            // ---------------------------------------------
            // NEXT
            // ---------------------------------------------

            pagination.appendChild(
                createPageButton(
                    "›",
                    Math.min(
                        totalPages,
                        currentSectionPage + 1
                    ),
                    {
                        disabled:
                            currentSectionPage ===
                            totalPages
                    }
                )
            );

        }


        // =================================================
        // RENDER SECTIONS
        // =================================================

        function renderSections() {

            const rows =
                getSectionRows();


            const filteredRows =
                getFilteredSectionRows();


            const totalItems =
                filteredRows.length;


            const totalPages =
                Math.max(
                    1,
                    Math.ceil(
                        totalItems /
                        SECTION_ROWS_PER_PAGE
                    )
                );


            // ---------------------------------------------
            // KEEP PAGE VALID
            // ---------------------------------------------

            if (
                currentSectionPage >
                totalPages
            ) {

                currentSectionPage =
                    totalPages;

            }


            if (
                currentSectionPage < 1
            ) {

                currentSectionPage =
                    1;

            }


            // ---------------------------------------------
            // HIDE ALL DATA ROWS FIRST
            // ---------------------------------------------

            rows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );


            // ---------------------------------------------
            // SHOW CURRENT PAGE
            // ---------------------------------------------

            const startIndex =
                (
                    currentSectionPage - 1
                ) *
                SECTION_ROWS_PER_PAGE;


            const endIndex =
                startIndex +
                SECTION_ROWS_PER_PAGE;


            const pageRows =
                filteredRows.slice(
                    startIndex,
                    endIndex
                );


            pageRows.forEach(
                function (row) {

                    row.style.display =
                        "";

                }
            );


            // ---------------------------------------------
            // EMPTY STATE
            // ---------------------------------------------

            if (totalItems === 0) {

                if (rows.length > 0) {

                    emptyState.style.display =
                        "block";

                } else {

                    emptyState.style.display =
                        "none";

                }

            } else {

                emptyState.style.display =
                    "none";

            }


            // ---------------------------------------------
            // PAGINATION INFO
            // ---------------------------------------------

            if (totalItems === 0) {

                paginationInfo.textContent =
                    "Showing 0 to 0 of 0 sections";

            } else {

                const start =
                    startIndex + 1;

                const end =
                    Math.min(
                        endIndex,
                        totalItems
                    );


                paginationInfo.textContent =
                    "Showing " +
                    start +
                    " to " +
                    end +
                    " of " +
                    totalItems +
                    " sections";

            }


            // ---------------------------------------------
            // PAGINATION
            // ---------------------------------------------

            renderPagination(
                totalItems,
                totalPages
            );

        }


        // =================================================
        // SEARCH EVENT
        // =================================================

        searchInput.addEventListener(
            "input",
            function () {

                currentSectionPage =
                    1;

                renderSections();

            }
        );


        // =================================================
        // STATUS FILTER EVENT
        // =================================================

        statusFilter.addEventListener(
            "change",
            function () {

                currentSectionPage =
                    1;

                renderSections();

            }
        );


        programFilter.addEventListener(
            "change",
            function () {
                currentSectionPage = 1;
                renderSections();
            }
        );

        yearFilter.addEventListener(
            "change",
            function () {
                currentSectionPage = 1;
                renderSections();
            }
        );


        // =================================================
        // AUTO CAPITALIZE SECTION NAME
        // =================================================

        document
            .getElementById(
                "sectionName"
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
                            );

                }
            );


        // =================================================
        // AUTO UPPERCASE SECTION CODE
        // =================================================

        document
            .getElementById(
                "sectionCode"
            )
            .addEventListener(
                "input",
                function () {

                    this.value =
                        this.value
                            .toUpperCase()
                            .replace(
                                /\s+/g,
                                ""
                            );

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
                    sectionOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeSectionModal();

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

        renderSections();

    }
);

</script>

</body>

</html>
