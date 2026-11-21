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
$role     = $_SESSION['role'] ?? '';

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
// ACTIVITY LOG
// =====================================================

$activityLogFile = __DIR__ . '/../config/activity-log.php';

if (file_exists($activityLogFile)) {

    require_once $activityLogFile;

}

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

// =====================================================
// READ ONE-TIME FLASH MESSAGE
// =====================================================

if (isset($_SESSION['program_flash_message'])) {

    $message =
        $_SESSION['program_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['program_flash_message']['type'] ?? 'success';

    unset($_SESSION['program_flash_message']);

}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setProgramFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['program_flash_message'] = [

        'message' => $message,

        'type' => $type

    ];

}

// =====================================================
// ACTIVITY LOG HELPER
// =====================================================

function logProgramActivity(
    PDO $pdo,
    int $userId,
    string $action,
    string $description
): void {

    if (function_exists('logActivity')) {

        logActivity(

            $pdo,

            $userId,

            $action,

            'Programs',

            $description

        );

    }

}

// =====================================================
// CURRENT USER ID
// =====================================================

$currentUserId = intval(
    $_SESSION['user_id'] ?? 0
);

if (empty($_SESSION['program_purge_csrf'])) {
    $_SESSION['program_purge_csrf'] = bin2hex(random_bytes(32));
}


function synchronizeProgramSectionCounts(PDO $pdo): void
{


    $stmt = $pdo->prepare(

        "UPDATE programs p

         SET section_count = (

             SELECT COUNT(*)

             FROM sections s

             WHERE s.program_id = p.id

             AND s.status = 'ACTIVE'

         )"

    );

    $stmt->execute();

}

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD PROGRAM
        // =================================================

        if ($action === 'add') {

            $programCode = strtoupper(

                trim(
                    $_POST['program_code'] ?? ''
                )

            );

            $programName = trim(

                $_POST['program_name'] ?? ''

            );

            $department = trim(

                $_POST['department'] ?? ''

            );

            $degreeType = trim(

                $_POST['degree_type'] ?? ''

            );

            $duration = trim(

                $_POST['duration'] ?? ''

            );

            /*
             * section_count is NOT taken from POST.
             *
             * It is automatically determined from
             * the sections table.
             */

            $status = strtoupper(

                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )

            );

            $descriptionText = trim(

                $_POST['description'] ?? ''

            );

            // ---------------------------------------------
            // VALIDATION
            // ---------------------------------------------

            if (

                $programCode === '' ||

                $programName === '' ||

                $department === '' ||

                $degreeType === '' ||

                $duration === ''

            ) {

                throw new Exception(

                    'Please complete all required fields.'

                );

            }

            if (

                !in_array(

                    $status,

                    ['ACTIVE', 'INACTIVE'],

                    true

                )

            ) {

                throw new Exception(

                    'Invalid program status.'

                );

            }

            // ---------------------------------------------
            // CHECK DUPLICATE PROGRAM CODE
            // ---------------------------------------------

            $check = $pdo->prepare(

                "SELECT id

                 FROM programs

                 WHERE program_code = ?

                 LIMIT 1"

            );

            $check->execute([

                $programCode

            ]);

            if ($check->fetch()) {

                throw new Exception(

                    'Program Code already exists.'

                );

            }

            // ---------------------------------------------
            // STORE EXTRA UI FIELDS IN DESCRIPTION
            // ---------------------------------------------

            /*
             * Keep compatibility with the existing
             * database structure.
             */

            $programData = [

                'degree_type' => $degreeType,

                'duration' => $duration,

                'description' => $descriptionText

            ];

            $description = json_encode(

                $programData,

                JSON_UNESCAPED_UNICODE

            );

            if ($description === false) {

                throw new Exception(

                    'Unable to save program information.'

                );

            }

            // ---------------------------------------------
            // INSERT
            // ---------------------------------------------

            /*
             * New programs initially have zero sections.
             *
             * Once sections are created, the automatic
             * synchronization will update section_count.
             */

            $stmt = $pdo->prepare(

                "INSERT INTO programs

                (

                    program_code,

                    program_name,

                    department,

                    degree_type,

                    duration,

                    section_count,

                    description,

                    status

                )

                VALUES

                (

                    :program_code,

                    :program_name,

                    :department,

                    :degree_type,

                    :duration,

                    :section_count,

                    :description,

                    :status

                )"

            );

            $stmt->execute([

                ':program_code' => $programCode,

                ':program_name' => $programName,

                ':department' => $department,

                ':degree_type' => $degreeType,

                ':duration' => $duration,

                /*
                 * Automatically calculated later.
                 */

                ':section_count' => 0,

                ':description' => $description,

                ':status' => $status

            ]);

            $newProgramId = intval(

                $pdo->lastInsertId()

            );

            // ---------------------------------------------
            // ACTIVITY LOG
            // ---------------------------------------------

            logProgramActivity(

                $pdo,

                $currentUserId,

                'ADD_PROGRAM',

                'Added program: ' .

                $programCode .

                ' - ' .

                $programName

            );

            setProgramFlashMessage(

                'Program successfully added.',

                'success'

            );

            header(

                'Location: ' . $_SERVER['PHP_SELF']

            );

            exit;

        }


        // =================================================
        // EDIT PROGRAM
        // =================================================

        elseif ($action === 'edit') {

            $id = intval(

                $_POST['id'] ?? 0

            );

            $programCode = strtoupper(

                trim(
                    $_POST['program_code'] ?? ''
                )

            );

            $programName = trim(

                $_POST['program_name'] ?? ''

            );

            $department = trim(

                $_POST['department'] ?? ''

            );

            $degreeType = trim(

                $_POST['degree_type'] ?? ''

            );

            $duration = trim(

                $_POST['duration'] ?? ''

            );

            /*
             * section_count is NOT taken from POST.
             *
             * It is automatically calculated from
             * the sections table.
             */

            $status = strtoupper(

                trim(
                    $_POST['status'] ?? 'ACTIVE'
                )

            );

            $descriptionText = trim(

                $_POST['description'] ?? ''

            );

            if ($id <= 0) {

                throw new Exception(

                    'Invalid program.'

                );

            }

            if (

                $programCode === '' ||

                $programName === '' ||

                $department === '' ||

                $degreeType === '' ||

                $duration === ''

            ) {

                throw new Exception(

                    'Please complete all required fields.'

                );

            }

            if (

                !in_array(

                    $status,

                    ['ACTIVE', 'INACTIVE'],

                    true

                )

            ) {

                throw new Exception(

                    'Invalid program status.'

                );

            }

            // ---------------------------------------------
            // CHECK PROGRAM EXISTS
            // ---------------------------------------------

            $programCheck = $pdo->prepare(

                "SELECT

                    id,

                    program_code,

                    program_name

                 FROM programs

                 WHERE id = ?

                 LIMIT 1"

            );

            $programCheck->execute([

                $id

            ]);

            $existingProgram =

                $programCheck->fetch(

                    PDO::FETCH_ASSOC

                );

            if (!$existingProgram) {

                throw new Exception(

                    'Program not found.'

                );

            }

            // ---------------------------------------------
            // CHECK DUPLICATE PROGRAM CODE
            // ---------------------------------------------

            $check = $pdo->prepare(

                "SELECT id

                 FROM programs

                 WHERE program_code = ?

                 AND id != ?

                 LIMIT 1"

            );

            $check->execute([

                $programCode,

                $id

            ]);

            if ($check->fetch()) {

                throw new Exception(

                    'Another program already uses this Program Code.'

                );

            }

            // ---------------------------------------------
            // STORE EXTRA UI FIELDS
            // ---------------------------------------------

            $programData = [

                'degree_type' => $degreeType,

                'duration' => $duration,

                'description' => $descriptionText

            ];

            $description = json_encode(

                $programData,

                JSON_UNESCAPED_UNICODE

            );

            if ($description === false) {

                throw new Exception(

                    'Unable to save program information.'

                );

            }

            // ---------------------------------------------
            // UPDATE
            // ---------------------------------------------

            /*
             * IMPORTANT:
             *
             * section_count is deliberately NOT updated
             * from POST.
             *
             * It is controlled by the sections table.
             */

            $stmt = $pdo->prepare(

                "UPDATE programs

                 SET

                    program_code = :program_code,

                    program_name = :program_name,

                    department = :department,

                    degree_type = :degree_type,

                    duration = :duration,

                    description = :description,

                    status = :status

                 WHERE id = :id"

            );

            $stmt->execute([

                ':program_code' => $programCode,

                ':program_name' => $programName,

                ':department' => $department,

                ':degree_type' => $degreeType,

                ':duration' => $duration,

                ':description' => $description,

                ':status' => $status,

                ':id' => $id

            ]);

            // ---------------------------------------------
            // ACTIVITY LOG
            // ---------------------------------------------

            logProgramActivity(

                $pdo,

                $currentUserId,

                'UPDATE_PROGRAM',

                'Updated program: ' .

                $programCode .

                ' - ' .

                $programName

            );

            setProgramFlashMessage(

                'Program successfully updated.',

                'success'

            );

            header(

                'Location: ' . $_SERVER['PHP_SELF']

            );

            exit;

        }


        // =================================================
        // DELETE / DEACTIVATE PROGRAM
        // =================================================

        elseif ($action === 'delete') {

            $id = intval(

                $_POST['id'] ?? 0

            );

            if ($id <= 0) {

                throw new Exception(

                    'Invalid program.'

                );

            }

            // ---------------------------------------------
            // GET PROGRAM INFORMATION
            // ---------------------------------------------

            $programCheck = $pdo->prepare(

                "SELECT

                    program_code,

                    program_name

                 FROM programs

                 WHERE id = ?

                 LIMIT 1"

            );

            $programCheck->execute([

                $id

            ]);

            $program =

                $programCheck->fetch(

                    PDO::FETCH_ASSOC

                );

            if (!$program) {

                throw new Exception(

                    'Program not found.'

                );

            }

            // ---------------------------------------------
            // SOFT DELETE
            // ---------------------------------------------

            $stmt = $pdo->prepare(

                "UPDATE programs

                 SET status = 'INACTIVE'

                 WHERE id = ?"

            );

            $stmt->execute([

                $id

            ]);

            // ---------------------------------------------
            // ACTIVITY LOG
            // ---------------------------------------------

            logProgramActivity(

                $pdo,

                $currentUserId,

                'DEACTIVATE_PROGRAM',

                'Deactivated program: ' .

                ($program['program_code'] ?? '') .

                ' - ' .

                ($program['program_name'] ?? '')

            );

            setProgramFlashMessage(

                'Program has been deactivated.',

                'success'

            );

            header(

                'Location: ' . $_SERVER['PHP_SELF']

            );

            exit;

        }

        elseif ($action === 'purge') {

            $id = intval($_POST['id'] ?? 0);
            $purgeTargets = [
                3 => ['code' => 'BSHM', 'name' => 'Bachelor of Science in Hospitality Management'],
                5 => ['code' => 'BSCOE', 'name' => 'Bachelor of Science in Computer Engineering'],
                6 => ['code' => 'BSED', 'name' => 'Bachelor of Science in Secondary Education']
            ];

            if (!isset($purgeTargets[$id])) {
                throw new Exception('This permanent delete action is limited to the three approved programs.');
            }

            $submittedToken = (string) ($_POST['csrf_token'] ?? '');
            $sessionToken = (string) ($_SESSION['program_purge_csrf'] ?? '');

            if ($sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
                throw new Exception('The delete request expired. Refresh the page and try again.');
            }

            $pdo->beginTransaction();

            $programCheck = $pdo->prepare(
                "SELECT program_code, program_name, status
                 FROM programs
                 WHERE id = ?
                 FOR UPDATE"
            );
            $programCheck->execute([$id]);
            $program = $programCheck->fetch(PDO::FETCH_ASSOC);

            if (!$program) {
                $pdo->rollBack();
                throw new Exception('Program not found.');
            }

            $target = $purgeTargets[$id];
            if (
                strtoupper((string) ($program['status'] ?? '')) !== 'INACTIVE' ||
                strtoupper((string) ($program['program_code'] ?? '')) !== $target['code'] ||
                (string) ($program['program_name'] ?? '') !== $target['name']
            ) {
                $pdo->rollBack();
                throw new Exception('This record does not match an approved inactive program.');
            }

            $referenceChecks = [
                ['program_subjects', 'curriculum link(s)'],
                ['students', 'student record(s)'],
                ['student_registrations', 'registration record(s)']
            ];

            $references = [];

            foreach ($referenceChecks as [$table, $label]) {
                $referenceCheck = $pdo->prepare(
                    "SELECT COUNT(*) FROM {$table} WHERE program_id = ?"
                );
                $referenceCheck->execute([$id]);
                $referenceCount = intval($referenceCheck->fetchColumn());

                if ($referenceCount > 0) {
                    $references[] = $referenceCount . ' ' . $label;
                }
            }

            if ($references) {
                $pdo->rollBack();
                throw new Exception(
                    'This program still has linked records (' .
                    implode(', ', $references) .
                    '). They were left untouched, so the program was not deleted.'
                );
            }

            $sectionCountCheck = $pdo->prepare(
                "SELECT COUNT(*) FROM sections WHERE program_id = ?"
            );
            $sectionCountCheck->execute([$id]);
            $sectionCount = intval($sectionCountCheck->fetchColumn());

            if ($sectionCount !== 16) {
                $pdo->rollBack();
                throw new Exception(
                    'Expected 16 linked sections, found ' . $sectionCount .
                    '. No sections or program records were deleted.'
                );
            }

            $sectionReferenceChecks = [
                ['schedules', 'section_id', 'schedule(s)'],
                ['students', 'section_id', 'student section assignment(s)'],
                ['student_registrations', 'section_id', 'student registration(s)']
            ];

            foreach ($sectionReferenceChecks as [$table, $column, $label]) {
                $referenceCheck = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM {$table}
                     WHERE {$column} IN (
                         SELECT id FROM sections WHERE program_id = ?
                     )"
                );
                $referenceCheck->execute([$id]);
                $referenceCount = intval($referenceCheck->fetchColumn());

                if ($referenceCount > 0) {
                    $pdo->rollBack();
                    throw new Exception(
                        'This program has linked section records (' .
                        $referenceCount . ' ' . $label .
                        '). They were left untouched, so nothing was deleted.'
                    );
                }
            }

            $historyCheck = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM schedule_history sh
                 JOIN schedules sc ON sc.id = sh.schedule_id
                 WHERE sc.section_id IN (
                     SELECT id FROM sections WHERE program_id = ?
                 )"
            );
            $historyCheck->execute([$id]);
            if (intval($historyCheck->fetchColumn()) > 0) {
                $pdo->rollBack();
                throw new Exception(
                    'This program has linked schedule history. It was left untouched, so nothing was deleted.'
                );
            }

            $deleteSections = $pdo->prepare(
                "DELETE FROM sections
                 WHERE program_id = ?"
            );
            $deleteSections->execute([$id]);

            if ($deleteSections->rowCount() !== 16) {
                $pdo->rollBack();
                throw new Exception(
                    'The 16 linked sections were not deleted as expected. The program was not deleted.'
                );
            }

            $deleteProgram = $pdo->prepare(
                "DELETE FROM programs
                 WHERE id = ?
                   AND status = 'INACTIVE'"
            );
            $deleteProgram->execute([$id]);

            if ($deleteProgram->rowCount() !== 1) {
                $pdo->rollBack();
                throw new Exception('The program was not deleted. Refresh and try again.');
            }

            logProgramActivity(
                $pdo,
                $currentUserId,
                'DELETE_PROGRAM',
                'Permanently deleted program and 16 linked sections: ' .
                ($program['program_code'] ?? '') .
                ' - ' .
                ($program['program_name'] ?? '')
            );

            $pdo->commit();

            setProgramFlashMessage(
                'Program and its 16 linked sections were permanently deleted.',
                'success'
            );

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;

        }

    }

    catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setProgramFlashMessage(

            'Database error: ' . $e->getMessage(),

            'danger'

        );

        header(

            'Location: ' . $_SERVER['PHP_SELF']

        );

        exit;

    }

    catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        setProgramFlashMessage(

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
// SYNCHRONIZE STORED SECTION COUNTS
// =====================================================
//
// This is the important part.
//
// It calculates:
//
// COUNT(ACTIVE sections)
//
// and stores the result in:
//
// programs.section_count
//
// =====================================================

try {

    synchronizeProgramSectionCounts($pdo);

}
catch (PDOException $e) {

    if ($message === '') {

        $message =
            'Unable to synchronize section counts: ' .
            $e->getMessage();

        $messageType = 'danger';

    }

}


// =====================================================
// FETCH PROGRAMS
// =====================================================

$programs = [];

try {

    /*
     * section_count is now read directly from
     * programs.section_count.
     *
     * It has already been synchronized above.
     */

    $stmt = adminPreparedQuery($pdo,

        "SELECT

            p.id,

            p.program_code,

            p.program_name,

            p.department,

            p.degree_type,

            p.duration,

            p.section_count,

            p.description,

            p.status,

            p.created_at

         FROM programs p

         ORDER BY

            p.program_name ASC"

    );

    $programs =

        $stmt->fetchAll(

            PDO::FETCH_ASSOC

        );

}

catch (PDOException $e) {

    $message =

        'Unable to load programs from the database: ' .

        $e->getMessage();

    $messageType = 'danger';

    $programs = [];

}


// =====================================================
// DECODE PROGRAM INFORMATION
// =====================================================

foreach ($programs as &$program) {

    /*
     * section_count is now the synchronized value
     * stored in programs.section_count.
     */

    $databaseSectionCount =

        intval(

            $program['section_count'] ?? 0

        );

    $program['degree_type'] =

        $program['degree_type'] ?? '';

    $program['duration'] =

        $program['duration'] ?? '';

    $program['description_text'] =

        '';

    // ---------------------------------------------
    // DECODE LEGACY JSON DESCRIPTION
    // ---------------------------------------------

    if (!empty($program['description'])) {

        $decoded = json_decode(

            $program['description'],

            true

        );

        if (is_array($decoded)) {

            /*
             * Keep database columns as the primary
             * source when available.
             */

            if (

                empty($program['degree_type']) &&

                isset($decoded['degree_type'])

            ) {

                $program['degree_type'] =

                    $decoded['degree_type'];

            }

            if (

                empty($program['duration']) &&

                isset($decoded['duration'])

            ) {

                $program['duration'] =

                    $decoded['duration'];

            }

            $program['description_text'] =

                $decoded['description'] ?? '';

        }

        else {

            /*
             * Support old plain-text descriptions.
             */

            $program['description_text'] =

                $program['description'];

        }

    }

    /*
     * IMPORTANT:
     *
     * Always restore the synchronized database value.
     *
     * This prevents old JSON data from affecting
     * section_count.
     */

    $program['section_count'] =

        $databaseSectionCount;

}

unset($program);


// =====================================================
// STATISTICS
// =====================================================

$totalPrograms = count(

    $programs

);

$activePrograms = 0;

$inactivePrograms = 0;

foreach ($programs as $program) {

    if (

        $program['status'] === 'ACTIVE'

    ) {

        $activePrograms++;

    }

    else {

        $inactivePrograms++;

    }

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>
        Programs Management - Smart Class Scheduling
    </title>

    <meta
        name="description"
        content="Programs Management"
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

        .program-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px
                rgba(1, 41, 112, 0.06);
        }

        .program-card .card-body {
            padding: 24px;
        }

        .program-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .program-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .program-search {
            position: relative;
            min-width: 280px;
        }

        .program-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .program-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .program-search input:focus {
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

        .btn-add-program {
            height: 42px;
            border-radius: 8px;
            padding: 0 17px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-add-program i {
            font-size: 18px;
        }

        .program-table {
            margin-bottom: 0;
        }

        .program-table thead th {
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

        .program-table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
        }

        .program-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .program-table tbody tr:hover {
            background: #fafcff;
        }

        .program-code {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 11px;
            font-weight: 700;
        }

        .program-name {
            font-weight: 700;
            color: #012970;
        }

        .program-description {
            color: #899bbd;
            font-size: 11px;
            margin-top: 2px;
        }

        .department-name {
            color: #495057;
            font-weight: 600;
        }

        .degree-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #f3eaff;
            color: #6f42c1;
            font-size: 11px;
            font-weight: 700;
        }

        .duration-text {
            color: #6c757d;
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

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .section-count {
            font-weight: 700;
            color: #012970;
        }

        .program-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .program-action-btn {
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
            text-decoration: none;
        }

        .program-action-btn:hover {
            transform: translateY(-1px);
        }

        .program-action-btn.view:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .program-action-btn.edit:hover {
            background: #fff7df;
            color: #f6b900;
        }

        .program-action-btn.subjects:hover {
            background: #e8f7f5;
            color: #198754;
        }

        .program-action-btn.delete:hover {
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

        .program-pagination-wrapper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f6;
        }

        .program-pagination-info {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .program-pagination {
            display: flex;
            align-items: center;
            gap: 5px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .program-page-btn {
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

        .program-page-btn:hover:not(:disabled) {
            background: #eaf2ff;
            border-color: #0d6efd;
            color: #0d6efd;
        }

        .program-page-btn.active {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        .program-page-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .program-page-ellipsis {
            min-width: 28px;
            text-align: center;
            color: #899bbd;
            font-size: 12px;
        }

        .program-modal-overlay {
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

        .program-modal-overlay.show {
            display: flex;
        }

        .program-modal {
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

        .program-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .program-modal-title {
            margin: 0;
            color: #012970;
            font-size: 18px;
            font-weight: 700;
        }

        .program-modal-subtitle {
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

        .program-modal-body {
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

        .program-modal-footer {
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

        .view-program-modal {
            max-width: 650px;
        }

        .view-program-value {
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

        .view-program-description {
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

        .delete-program-name {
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

        .footer {
            margin-top: 30px;
        }

        @media (max-width: 576px) {

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
                max-width: none;
            }

            .program-pagination-wrapper {
                justify-content: center;
            }

            .program-pagination-info {
                width: 100%;
                text-align: center;
            }

        }

        @media (max-width: 767px) {

            .main {
                padding-top: 80px;
            }

            .program-toolbar {
                align-items: stretch;
            }

            .program-toolbar-left {
                width: 100%;
            }

            .program-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
            }

            .btn-add-program {
                width: 100%;
                justify-content: center;
            }

            .program-card .card-body {
                padding: 16px;
            }

            .program-table-wrapper {
                overflow-x: auto;
            }

            .program-table {
                min-width: 900px;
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
                alt="PITA Logo"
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
            Programs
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
                     <a href="programs.php">
                        Programs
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

            <div class="col-lg-4 col-md-6">

                <div class="card program-card">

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

                                <i class="bi bi-mortarboard"></i>

                            </div>

                            <div class="ms-3">

                                <div
                                    class="text-muted"
                                    style="font-size:12px;"
                                >
                                    Total Programs
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#012970;
                                    "
                                >

                                    <?= $totalPrograms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card program-card">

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
                                    Active Programs
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#198754;
                                    "
                                >

                                    <?= $activePrograms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-4 col-md-6">

                <div class="card program-card">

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
                                    Inactive Programs
                                </div>

                                <div
                                    class="fw-bold"
                                    style="
                                        font-size:22px;
                                        color:#6c757d;
                                    "
                                >

                                    <?= $inactivePrograms ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         PROGRAM TABLE
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card program-card">

                    <div class="card-body">

                        <div class="program-toolbar">

                            <div class="program-toolbar-left">

                                <div class="program-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="programSearch"
                                        class="form-control"
                                        placeholder="Search programs..."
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

                            </div>

                            <button
                                type="button"
                                class="btn btn-primary btn-add-program"
                                id="addProgramBtn"
                            >

                                <i class="bi bi-plus-lg"></i>

                                Add Program

                            </button>

                        </div>


                        <div class="program-table-wrapper">

                            <table
                                class="table program-table"
                                id="programTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Program Code
                                        </th>

                                        <th>
                                            Program
                                        </th>

                                        <th>
                                            Department
                                        </th>

                                        <th>
                                            Degree Type
                                        </th>

                                        <th>
                                            Duration
                                        </th>

                                        <th>
                                            Sections
                                        </th>

                                        <th>
                                            Status
                                        </th>

                                        <th>
                                            Actions
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="programTableBody">

                                    <?php if (empty($programs)): ?>

                                        <tr id="noProgramsRow">

                                            <td
                                                colspan="8"
                                                class="text-center text-muted py-4"
                                            >

                                                No programs have been added yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($programs as $program): ?>

                                            <?php

                                            $searchData = strtolower(

                                                implode(

                                                    ' ',

                                                    [

                                                        $program['program_code'] ?? '',

                                                        $program['program_name'] ?? '',

                                                        $program['department'] ?? '',

                                                        $program['degree_type'] ?? '',

                                                        $program['duration'] ?? '',

                                                        $program['section_count'] ?? ''

                                                    ]

                                                )

                                            );

                                            $statusClass =

                                                $program['status'] === 'ACTIVE'

                                                    ? 'active'

                                                    : 'inactive';

                                            $statusText =

                                                $program['status'] === 'ACTIVE'

                                                    ? 'Active'

                                                    : 'Inactive';

                                            ?>

                                            <tr
                                                data-program-row="1"
                                                data-status="<?= htmlspecialchars($program['status']) ?>"
                                                data-search="<?= htmlspecialchars($searchData) ?>"
                                            >

                                                <td>

                                                    <span class="program-code">

                                                        <?= htmlspecialchars(
                                                            $program['program_code']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="program-name">

                                                        <?= htmlspecialchars(
                                                            $program['program_name']
                                                        ) ?>

                                                    </div>


                                                    <?php if (!empty($program['description_text'])): ?>

                                                        <div class="program-description">

                                                            <?= htmlspecialchars(
                                                                $program['description_text']
                                                            ) ?>

                                                        </div>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <span class="department-name">

                                                        <?= htmlspecialchars(
                                                            $program['department'] ?? ''
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="degree-badge">

                                                        <?= htmlspecialchars(
                                                            $program['degree_type'] ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="duration-text">

                                                        <?= htmlspecialchars(
                                                            $program['duration'] ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="section-count">

                                                        <?= intval(
                                                            $program['section_count'] ?? 0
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

                                                    <div class="program-actions">

                                                        <button
                                                            type="button"
                                                            class="program-action-btn view"
                                                            title="View"
                                                            onclick='viewProgram(<?= json_encode(
                                                                $program,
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
                                                            class="program-action-btn edit"
                                                            title="Edit"
                                                            onclick='editProgram(<?= json_encode(
                                                                $program,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-pencil"></i>

                                                        </button>


                                                        <a
                                                            href="program-subjects.php?program_id=<?= intval($program['id']) ?>"
                                                            class="program-action-btn subjects"
                                                            title="Manage Subjects"
                                                        >

                                                            <i class="bi bi-journal-bookmark"></i>

                                                        </a>


                                                        <?php if (
                                                        strtoupper((string) ($program['status'] ?? '')) === 'INACTIVE' &&
                                                        in_array((int) $program['id'], [3, 5, 6], true) &&
                                                        in_array((string) ($program['program_code'] ?? ''), ['BSCOE', 'BSHM', 'BSED'], true)
                                                    ): ?>

                                                        <button
                                                            type="button"
                                                            class="program-action-btn delete"
                                                            title="Permanently delete"
                                                            onclick='permanentlyDeleteProgram(<?= json_encode(
                                                                $program,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-trash"></i>

                                                        </button>

                                                    <?php else: ?>

<button
                                                            type="button"
                                                            class="program-action-btn delete"
                                                            title="Deactivate"
                                                            onclick='deleteProgram(<?= json_encode(
                                                                $program,
                                                                JSON_HEX_TAG |
                                                                JSON_HEX_APOS |
                                                                JSON_HEX_QUOT |
                                                                JSON_HEX_AMP
                                                            ) ?>)'
                                                        >

                                                            <i class="bi bi-trash"></i>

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


                        <div class="program-pagination-wrapper">

                            <div
                                id="programPaginationInfo"
                                class="program-pagination-info"
                            ></div>

                            <div
                                id="programPagination"
                                class="program-pagination"
                            ></div>

                        </div>


                        <div
                            id="emptyState"
                            class="empty-state"
                        >

                            <i class="bi bi-mortarboard"></i>

                            <h5>
                                No Programs Found
                            </h5>

                            <p>
                                No programs match your current search or filter.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     ADD / EDIT PROGRAM MODAL
====================================================== -->

<div
    id="programModalOverlay"
    class="program-modal-overlay"
>

    <div
        class="program-modal"
        id="programModal"
    >

        <div class="program-modal-header">

            <div>

                <h5
                    class="program-modal-title"
                    id="programModalTitle"
                >
                    Add Program
                </h5>

                <p class="program-modal-subtitle">

                    Configure an academic program for scheduling.

                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeProgramModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="program-modal-body">

            <form
                id="programForm"
                method="POST"
                action=""
            >

                <input
                    type="hidden"
                    id="programId"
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
                            for="programCode"
                        >
                            Program Code
                        </label>

                        <input
                            type="text"
                            id="programCode"
                            name="program_code"
                            class="form-control"
                            placeholder="e.g. BSIT"
                            maxlength="30"
                            required
                        >

                    </div>


                    <div class="col-md-8">

                        <label
                            class="form-label"
                            for="degreeType"
                        >
                            Degree Type
                        </label>

                        <select
                            id="degreeType"
                            name="degree_type"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select degree type
                            </option>

                            <option value="Associate">
                                Associate
                            </option>

                            <option value="Bachelor's">
                                Bachelor's
                            </option>

                            <option value="Master's">
                                Master's
                            </option>

                            <option value="Doctorate">
                                Doctorate
                            </option>

                            <option value="Certificate">
                                Certificate
                            </option>

                        </select>

                    </div>


                    <div class="col-12">

                        <label
                            class="form-label"
                            for="programName"
                        >
                            Program Name
                        </label>

                        <input
                            type="text"
                            id="programName"
                            name="program_name"
                            class="form-control"
                            placeholder="e.g. Bachelor of Science in Information Technology"
                            required
                        >

                    </div>


                    <div class="col-md-7">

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
                            required
                        >

                    </div>


                    <div class="col-md-5">

                        <label
                            class="form-label"
                            for="duration"
                        >
                            Duration
                        </label>

                        <select
                            id="duration"
                            name="duration"
                            class="form-select"
                            required
                        >

                            <option value="">
                                Select duration
                            </option>

                            <option value="1 Year">
                                1 Year
                            </option>

                            <option value="2 Years">
                                2 Years
                            </option>

                            <option value="3 Years">
                                3 Years
                            </option>

                            <option value="4 Years">
                                4 Years
                            </option>

                            <option value="5 Years">
                                5 Years
                            </option>

                            <option value="6 Years">
                                6 Years
                            </option>

                        </select>

                    </div>


                    <!-- =================================================
                         AUTOMATIC SECTION COUNT
                    ================================================== -->

                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="sectionCount"
                        >
                            Number of Sections
                        </label>

                        <input
                            type="number"
                            id="sectionCount"
                            name="section_count"
                            class="form-control"
                            min="0"
                            value="0"
                            readonly
                        >

                        <div
                            class="form-text"
                            style="
                                font-size:11px;
                                color:#899bbd;
                            "
                        >

                            Automatically calculated from active sections.

                        </div>

                    </div>


                    <div class="col-md-6">

                        <label
                            class="form-label"
                            for="programStatus"
                        >
                            Status
                        </label>

                        <select
                            id="programStatus"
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


                    <div class="col-12">

                        <label
                            class="form-label"
                            for="programDescription"
                        >
                            Description
                        </label>

                        <textarea
                            id="programDescription"
                            name="description"
                            class="form-control"
                            rows="3"
                            placeholder="Optional program description..."
                        ></textarea>

                    </div>

                </div>

            </form>

        </div>


        <div class="program-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelProgramModal"
            >

                Cancel

            </button>

            <button
                type="submit"
                form="programForm"
                class="btn btn-primary btn-modal"
            >

                <i class="bi bi-check-lg me-1"></i>

                Save Program

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     VIEW PROGRAM MODAL
====================================================== -->

<div
    id="viewProgramModalOverlay"
    class="program-modal-overlay"
>

    <div
        class="program-modal view-program-modal"
        id="viewProgramModal"
    >

        <div class="program-modal-header">

            <div>

                <h5 class="program-modal-title">
                    Program Information
                </h5>

                <p class="program-modal-subtitle">
                    View academic program details.
                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeViewProgramModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="program-modal-body">

            <div class="row g-3">

                <div class="col-md-4">

                    <label class="form-label">
                        Program Code
                    </label>

                    <div
                        class="view-program-value"
                        id="viewProgramCode"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-8">

                    <label class="form-label">
                        Degree Type
                    </label>

                    <div
                        class="view-program-value"
                        id="viewDegreeType"
                    >
                        —
                    </div>

                </div>


                <div class="col-12">

                    <label class="form-label">
                        Program Name
                    </label>

                    <div
                        class="view-program-value"
                        id="viewProgramName"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-7">

                    <label class="form-label">
                        Department
                    </label>

                    <div
                        class="view-program-value"
                        id="viewDepartment"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-5">

                    <label class="form-label">
                        Duration
                    </label>

                    <div
                        class="view-program-value"
                        id="viewDuration"
                    >
                        —
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Number of Sections
                    </label>

                    <div
                        class="view-program-value"
                        id="viewSectionCount"
                    >
                        0
                    </div>

                </div>


                <div class="col-md-6">

                    <label class="form-label">
                        Status
                    </label>

                    <div
                        id="viewProgramStatus"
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
                        Description
                    </label>

                    <div
                        class="view-program-description"
                        id="viewProgramDescription"
                    >
                        No description provided.
                    </div>

                </div>

            </div>

        </div>


        <div class="program-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="closeViewProgramModalButton"
            >

                Close

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     DEACTIVATE PROGRAM MODAL
====================================================== -->

<div
    id="deleteProgramModalOverlay"
    class="program-modal-overlay"
>

    <div
        class="program-modal delete-confirm-modal"
        id="deleteProgramModal"
    >

        <div class="program-modal-header">

            <div>

                <h5 class="program-modal-title">
                    Deactivate Program
                </h5>

                <p class="program-modal-subtitle">

                    Confirm that you want to deactivate this academic program.

                </p>

            </div>

            <button
                type="button"
                class="modal-close-btn"
                id="closeDeleteProgramModal"
            >

                <i class="bi bi-x-lg"></i>

            </button>

        </div>


        <div class="program-modal-body">

            <div class="delete-confirm-content">

                <div class="delete-confirm-icon">

                    <i class="bi bi-exclamation-triangle"></i>

                </div>

                <div class="delete-confirm-text">

                    <h5>
                        Deactivate this program?
                    </h5>

                    <p>
                        You are about to deactivate:
                    </p>

                    <div
                        id="deleteProgramName"
                        class="delete-program-name"
                    >
                        —
                    </div>

                    <p class="delete-warning-text">

                        This program will remain in the database
                        but its status will be changed to
                        <strong>Inactive</strong>.

                    </p>

                </div>

            </div>

        </div>


        <div class="program-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelDeleteProgramModal"
            >

                Cancel

            </button>

            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmDeleteProgramBtn"
            >

                <i class="bi bi-trash me-1"></i>

                Deactivate

            </button>

        </div>

    </div>

</div>


<!-- =====================================================
     PERMANENTLY DELETE APPROVED INACTIVE PROGRAM MODAL
====================================================== -->

<div
    id="purgeProgramModalOverlay"
    class="program-modal-overlay"
>
    <div class="program-modal delete-confirm-modal" id="purgeProgramModal">
        <div class="program-modal-header">
            <div>
                <h5 class="program-modal-title">Permanently Delete Program</h5>
                <p class="program-modal-subtitle">Review the program before permanently deleting it.</p>
            </div>
            <button type="button" class="modal-close-btn" id="closePurgeProgramModal">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="program-modal-body">
            <div class="delete-confirm-content">
                <div class="delete-confirm-icon">
                    <i class="bi bi-exclamation-triangle"></i>
                </div>
                <div class="delete-confirm-text">
                    <h5>Permanently delete this program?</h5>
                    <p>You are about to permanently delete:</p>
                    <div id="purgeProgramName" class="delete-program-name">—</div>
                    <p class="delete-warning-text">
                        This cannot be undone in the app. This permanently deletes the inactive program and its 16 sections. It stops if curriculum,
                        student, registration, schedule or schedule-history records are linked.
                    </p>
                    <input type="hidden" id="programPurgeCsrfToken"
                        value="<?= htmlspecialchars($_SESSION['program_purge_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                </div>
            </div>
        </div>
        <div class="program-modal-footer">
            <button type="button" class="btn btn-light btn-modal" id="cancelPurgeProgramModal">
                Cancel
            </button>
            <button type="button" class="btn btn-danger btn-modal" id="confirmPurgeProgramBtn">
                <i class="bi bi-trash me-1"></i>
                Delete permanently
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
                Smart Class Scheduling and Conflict Detection System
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
// PROGRAM TO DELETE
// =====================================================

let programToDelete = null;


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

            toast.remove();

        },

        300

    );

}


// =====================================================
// VIEW PROGRAM
// =====================================================

function viewProgram(program) {

    document.getElementById(
        "viewProgramCode"
    ).textContent =
        program.program_code || "—";


    document.getElementById(
        "viewProgramName"
    ).textContent =
        program.program_name || "—";


    document.getElementById(
        "viewDepartment"
    ).textContent =
        program.department || "—";


    document.getElementById(
        "viewDegreeType"
    ).textContent =
        program.degree_type || "—";


    document.getElementById(
        "viewDuration"
    ).textContent =
        program.duration || "—";


    /*
     * IMPORTANT:
     *
     * This is the synchronized section count
     * stored in programs.section_count.
     */

    document.getElementById(
        "viewSectionCount"
    ).textContent =
        program.section_count ?? "0";


    const statusElement =
        document.getElementById(
            "viewProgramStatus"
        );


    const status =
        program.status || "INACTIVE";


    if (status === "ACTIVE") {

        statusElement.innerHTML = `

            <span class="status-badge active">

                <span class="status-dot"></span>

                Active

            </span>

        `;

    }

    else {

        statusElement.innerHTML = `

            <span class="status-badge inactive">

                <span class="status-dot"></span>

                Inactive

            </span>

        `;

    }


    document.getElementById(
        "viewProgramDescription"
    ).textContent =
        program.description_text ||
        "No description provided.";


    document.getElementById(
        "viewProgramModalOverlay"
    ).classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// CLOSE VIEW MODAL
// =====================================================

function closeViewProgramModal() {

    const overlay =
        document.getElementById(
            "viewProgramModalOverlay"
        );

    overlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

}


// =====================================================
// EDIT PROGRAM
// =====================================================

function editProgram(program) {

    const overlay =
        document.getElementById(
            "programModalOverlay"
        );


    const title =
        document.getElementById(
            "programModalTitle"
        );


    document.getElementById(
        "programId"
    ).value =
        program.id || "";


    document.getElementById(
        "formAction"
    ).value =
        "edit";


    document.getElementById(
        "programCode"
    ).value =
        program.program_code || "";


    document.getElementById(
        "programName"
    ).value =
        program.program_name || "";


    document.getElementById(
        "department"
    ).value =
        program.department || "";


    document.getElementById(
        "degreeType"
    ).value =
        program.degree_type || "";


    document.getElementById(
        "duration"
    ).value =
        program.duration || "";


    document.getElementById(
        "programStatus"
    ).value =
        program.status || "ACTIVE";


    /*
     * Automatically calculated section count.
     *
     * This field is readonly because the number is
     * controlled by the sections table.
     */

    document.getElementById(
        "sectionCount"
    ).value =
        program.section_count ?? 0;


    document.getElementById(
        "programDescription"
    ).value =
        program.description_text || "";


    title.textContent =
        "Edit Program";


    overlay.classList.add(
        "show"
    );


    document.body.style.overflow =
        "hidden";

}


// =====================================================
// DELETE PROGRAM
// =====================================================

function deleteProgram(program) {

    programToDelete =
        program;


    const overlay =
        document.getElementById(
            "deleteProgramModalOverlay"
        );


    const programName =
        document.getElementById(
            "deleteProgramName"
        );


    programName.textContent =

        (
            program.program_code ||
            "—"
        )

        +

        " - "

        +

        (
            program.program_name ||
            "Unnamed Program"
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

function closeDeleteProgramModal() {

    const overlay =
        document.getElementById(
            "deleteProgramModalOverlay"
        );


    overlay.classList.remove(
        "show"
    );


    document.body.style.overflow =
        "";


    programToDelete =
        null;

}


// =====================================================
function permanentlyDeleteProgram(program) {

    const allowedTargets = {
        3: { code: "BSHM", name: "Bachelor of Science in Hospitality Management" },
        5: { code: "BSCOE", name: "Bachelor of Science in Computer Engineering" },
        6: { code: "BSED", name: "Bachelor of Science in Secondary Education" }
    };

    const target = allowedTargets[Number(program.id)];
    if (
        !target ||
        String(program.program_code || "").toUpperCase() !== target.code ||
        String(program.status || "").toUpperCase() !== "INACTIVE"
    ) {
        return;
    }

    programToDelete = program;

    const overlay = document.getElementById("purgeProgramModalOverlay");
    document.getElementById("purgeProgramName").textContent =
        target.code + " - " + target.name;

    overlay.classList.add("show");
    document.body.style.overflow = "hidden";

}

function closePurgeProgramModal() {

    const overlay = document.getElementById("purgeProgramModalOverlay");

    if (overlay) {
        overlay.classList.remove("show");
    }

    document.body.style.overflow = "";
    programToDelete = null;

}


// DOM READY
// =====================================================

document.addEventListener(

    "DOMContentLoaded",

    function () {

        const overlay =
            document.getElementById(
                "programModalOverlay"
            );


        const addButton =
            document.getElementById(
                "addProgramBtn"
            );


        const closeButton =
            document.getElementById(
                "closeProgramModal"
            );


        const cancelButton =
            document.getElementById(
                "cancelProgramModal"
            );


        const form =
            document.getElementById(
                "programForm"
            );


        const modalTitle =
            document.getElementById(
                "programModalTitle"
            );


        const searchInput =
            document.getElementById(
                "programSearch"
            );


        const statusFilter =
            document.getElementById(
                "statusFilter"
            );


        const tableBody =
            document.getElementById(
                "programTableBody"
            );


        const emptyState =
            document.getElementById(
                "emptyState"
            );


        const pagination =
            document.getElementById(
                "programPagination"
            );


        const paginationInfo =
            document.getElementById(
                "programPaginationInfo"
            );


        const ROWS_PER_PAGE = 10;


        let currentProgramPage = 1;


        const viewOverlay =
            document.getElementById(
                "viewProgramModalOverlay"
            );


        const closeViewButton =
            document.getElementById(
                "closeViewProgramModal"
            );


        const closeViewButtonBottom =
            document.getElementById(
                "closeViewProgramModalButton"
            );


        const deleteOverlay =
            document.getElementById(
                "deleteProgramModalOverlay"
            );


        const closeDeleteButton =
            document.getElementById(
                "closeDeleteProgramModal"
            );


        const cancelDeleteButton =
            document.getElementById(
                "cancelDeleteProgramModal"
            );


        const confirmDeleteButton =
            document.getElementById(
                "confirmDeleteProgramBtn"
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


                document.getElementById(
                    "programId"
                ).value = "";


                document.getElementById(
                    "formAction"
                ).value = "add";


                document.getElementById(
                    "programStatus"
                ).value = "ACTIVE";


                /*
                 * New program starts with zero sections.
                 *
                 * Once sections are created, the
                 * synchronization updates the count.
                 */

                document.getElementById(
                    "sectionCount"
                ).value = "0";


                document.getElementById(
                    "programDescription"
                ).value = "";


                modalTitle.textContent =
                    "Add Program";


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

        function closeProgramModal() {

            overlay.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            form.reset();


            document.getElementById(
                "programId"
            ).value = "";


            document.getElementById(
                "formAction"
            ).value = "add";


            document.getElementById(
                "programStatus"
            ).value = "ACTIVE";


            document.getElementById(
                "sectionCount"
            ).value = "0";


            document.getElementById(
                "programDescription"
            ).value = "";


            modalTitle.textContent =
                "Add Program";

        }


        closeButton.addEventListener(

            "click",

            closeProgramModal

        );


        cancelButton.addEventListener(

            "click",

            closeProgramModal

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

                    closeProgramModal();

                }

            }

        );


        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(

            "click",

            closeViewProgramModal

        );


        closeViewButtonBottom.addEventListener(

            "click",

            closeViewProgramModal

        );


        viewOverlay.addEventListener(

            "click",

            function (event) {

                if (
                    event.target === viewOverlay
                ) {

                    closeViewProgramModal();

                }

            }

        );


        // =================================================
        // DELETE MODAL
        // =================================================

        closeDeleteButton.addEventListener(

            "click",

            closeDeleteProgramModal

        );


        cancelDeleteButton.addEventListener(

            "click",

            closeDeleteProgramModal

        );


        deleteOverlay.addEventListener(

            "click",

            function (event) {

                if (
                    event.target === deleteOverlay
                ) {

                    closeDeleteProgramModal();

                }

            }

        );


        // =================================================
        // CONFIRM DEACTIVATION
        // =================================================

        confirmDeleteButton.addEventListener(

            "click",

            function () {

                if (!programToDelete) {

                    return;

                }


                const deleteForm =
                    document.createElement(
                        "form"
                    );


                deleteForm.method =
                    "POST";


                deleteForm.action =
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
                    programToDelete.id;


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

                    closeProgramModal();

                    return;

                }


                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewProgramModal();

                    return;

                }


                if (
                    deleteOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeDeleteProgramModal();

                }

            }

        );


        // =================================================
        // GET PROGRAM ROWS
        // =================================================

        function getProgramRows() {

            return Array.from(

                tableBody.querySelectorAll(

                    'tr[data-program-row="1"]'

                )

            );

        }


        // =================================================
        // FILTER PROGRAMS
        // =================================================

        function getFilteredProgramRows() {

            const searchValue =

                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const selectedStatus =
                statusFilter.value;


            return getProgramRows().filter(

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

        function createProgramPageButton(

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
                "program-page-btn";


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

                        currentProgramPage =
                            page;

                        renderPrograms();

                    }

                );

            }


            return button;

        }


        // =================================================
        // ADD PAGE BUTTON
        // =================================================

        function addProgramPageButton(

            container,

            page,

            label = page,

            active = false

        ) {

            container.appendChild(

                createProgramPageButton(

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

        function addProgramPageEllipsis(

            container

        ) {

            const span =
                document.createElement(
                    "span"
                );


            span.className =
                "program-page-ellipsis";


            span.textContent =
                "...";


            container.appendChild(
                span
            );

        }


        // =================================================
        // RENDER PAGINATION
        // =================================================

        function renderProgramPagination(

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

                " programs";


            if (totalPages <= 1) {

                return;

            }


            const previousButton =

                createProgramPageButton(

                    "‹",

                    currentProgramPage - 1,

                    currentProgramPage === 1,

                    false,

                    "Previous"

                );


            pagination.appendChild(
                previousButton
            );


            if (totalPages <= 7) {

                for (

                    let page = 1;

                    page <= totalPages;

                    page++

                ) {

                    addProgramPageButton(

                        pagination,

                        page,

                        page,

                        page === currentProgramPage

                    );

                }

            }

            else {

                addProgramPageButton(

                    pagination,

                    1,

                    1,

                    currentProgramPage === 1

                );


                if (
                    currentProgramPage > 4
                ) {

                    addProgramPageEllipsis(
                        pagination
                    );

                }


                const startPage =

                    Math.max(

                        2,

                        currentProgramPage - 1

                    );


                const endPage =

                    Math.min(

                        totalPages - 1,

                        currentProgramPage + 1

                    );


                for (

                    let page = startPage;

                    page <= endPage;

                    page++

                ) {

                    addProgramPageButton(

                        pagination,

                        page,

                        page,

                        page === currentProgramPage

                    );

                }


                if (

                    currentProgramPage <
                    totalPages - 3

                ) {

                    addProgramPageEllipsis(
                        pagination
                    );

                }


                addProgramPageButton(

                    pagination,

                    totalPages,

                    totalPages,

                    currentProgramPage === totalPages

                );

            }


            const nextButton =

                createProgramPageButton(

                    "›",

                    currentProgramPage + 1,

                    currentProgramPage === totalPages,

                    false,

                    "Next"

                );


            pagination.appendChild(
                nextButton
            );

        }


        // =================================================
        // RENDER PROGRAMS
        // =================================================

        function renderPrograms() {

            const allRows =
                getProgramRows();


            const filteredRows =
                getFilteredProgramRows();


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

                currentProgramPage >
                totalPages

            ) {

                currentProgramPage =
                    totalPages;

            }


            const startIndex =

                (
                    currentProgramPage - 1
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


            const noProgramsRow =
                document.getElementById(
                    "noProgramsRow"
                );


            if (noProgramsRow) {

                noProgramsRow.style.display =
                    "none";

            }


            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            }

            else {

                emptyState.style.display =
                    "none";

            }


            renderProgramPagination(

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

                currentProgramPage =
                    1;

                renderPrograms();

            }

        );


        // =================================================
        // STATUS FILTER
        // =================================================

        statusFilter.addEventListener(

            "change",

            function () {

                currentProgramPage =
                    1;

                renderPrograms();

            }

        );


        // =================================================
        // PROGRAM CODE UPPERCASE
        // =================================================

        document
            .getElementById(
                "programCode"
            )
            .addEventListener(

                "input",

                function () {

                    this.value =
                        this.value.toUpperCase();

                }

            );


        // =================================================
        // INITIAL RENDER
        // =================================================

        renderPrograms();

    }

);


document.addEventListener("DOMContentLoaded", function () {

    const overlay = document.getElementById("purgeProgramModalOverlay");
    const closeButton = document.getElementById("closePurgeProgramModal");
    const cancelButton = document.getElementById("cancelPurgeProgramModal");
    const confirmButton = document.getElementById("confirmPurgeProgramBtn");

    const closeModal = function () {
        closePurgeProgramModal();
    };

    closeButton.addEventListener("click", closeModal);
    cancelButton.addEventListener("click", closeModal);

    overlay.addEventListener("click", function (event) {
        if (event.target === overlay) {
            closeModal();
        }
    });

    confirmButton.addEventListener("click", function () {

        if (!programToDelete) {
            return;
        }

        const form = document.createElement("form");
        form.method = "POST";
        form.action = "";

        const fields = {
            action: "purge",
            id: programToDelete.id,
            csrf_token: document.getElementById("programPurgeCsrfToken").value
        };

        Object.entries(fields).forEach(function ([name, value]) {
            const input = document.createElement("input");
            input.type = "hidden";
            input.name = name;
            input.value = String(value);
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();

    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && overlay.classList.contains("show")) {
            closeModal();
        }
    });

});


</script>

</body>

</html>