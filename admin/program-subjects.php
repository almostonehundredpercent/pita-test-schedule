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
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__.'/scheduling-term.php';

function curriculumVersion(array $row): string
{
    return hash('sha256', implode('|', [$row['id'], $row['year_level_id'], $row['semester_number']]));
}

// =====================================================
// ACTIVITY LOG
// =====================================================

$activityLogFile = __DIR__ . '/../config/activity-log.php';

if (file_exists($activityLogFile)) {
    require_once $activityLogFile;
}

// =====================================================
// LOGGED-IN USER INFORMATION
// =====================================================

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role     = $_SESSION['role'] ?? 'STAFF';

// =====================================================
// CURRENT PAGE
// =====================================================

$currentPage = basename($_SERVER['PHP_SELF']);

// =====================================================
// HELPER FUNCTIONS
// =====================================================

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function semesterLabel($semester)
{
    if ($semester === null || trim((string)$semester) === '') {
        return 'Needs semester';
    }

    switch ($semester) {

        case '1ST':
            return '1st Semester';

        case '2ND':
            return '2nd Semester';

        case 'SUMMER':
            return 'Summer';

        default:
            return $semester;
    }
}


function periodTypeLabel($periodType)
{
    switch (strtoupper((string)$periodType)) {

        case 'YEAR':
            return 'Year';

        case 'MONTH':
            return 'Month';

        case 'TERM':
            return 'Term';

        default:
            return 'Academic Level';
    }
}


function academicLevelLabel($yearNumber, $yearName, $periodType)
{
    $typeLabel = periodTypeLabel($periodType);

    $number = trim((string)$yearNumber);
    $name   = trim((string)$yearName);

    if ($name !== '') {
        return $name;
    }

    if ($number !== '') {
        return $typeLabel . ' ' . $number;
    }

    return $typeLabel;
}

/**
 * Return a display prefix for an academic level.
 */
function academicLevelPrefix($periodType)
{
    switch (strtoupper((string)$periodType)) {

        case 'YEAR':
            return 'Year';

        case 'MONTH':
            return 'Month';

        case 'TERM':
            return 'Term';

        default:
            return 'Level';
    }
}

// =====================================================
// PROGRAM ID
// =====================================================

$programId = filter_var($_GET['program_id'] ?? null,FILTER_VALIDATE_INT);
if (!$programId || $programId <= 0) {
    $programs = $pdo->query("SELECT id,program_code,program_name FROM programs WHERE status='ACTIVE' ORDER BY program_code")->fetchAll(PDO::FETCH_ASSOC);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Curriculum | PITA Smart Scheduler</title>
    <link rel="icon" href="/img/pita.ico">
    <link rel="stylesheet" href="/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="/bootstrap-icons/portal-icons.css?v=1">
    <link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">
    <link rel="stylesheet" href="/css/admin-theme.min.css?v=3">
    <style><?php readfile(__DIR__ . '/../css/curriculum-picker.css'); ?></style>
</head>
<body>
<?php $adminBreadcrumbPage = 'Curriculum'; require __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main curriculum-picker">
    <div class="curriculum-heading">
        <div>
            <h1>Curriculum</h1>
            <p>Select a program to assign subjects by year level and semester.</p>
        </div>
        <div class="curriculum-actions">
            <a href="/admin/schedule-workflow" class="curriculum-back"><span aria-hidden="true">&larr;</span> Back to timetable</a>
            <a class="btn btn-outline-primary" href="/admin/programs">Manage programs</a>
        </div>
    </div>
    <?php if ($programs): ?>
        <ul class="curriculum-programs" aria-label="Active programs">
            <?php foreach ($programs as $program): ?>
                <li>
                    <a class="curriculum-program" href="?program_id=<?= (int)$program['id'] ?>">
                        <span class="curriculum-program-code"><?= e($program['program_code']) ?></span>
                        <span class="curriculum-program-name"><?= e($program['program_name']) ?></span>
                        <span class="curriculum-open" aria-hidden="true">&rarr;</span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="curriculum-empty">No active programs. Open Manage programs to add or activate one.</p>
    <?php endif; ?>
</main>
</body>
</html>
    <?php exit;
}

// =====================================================
// MESSAGE
// =====================================================

$message = $_SESSION['curriculum_saved'][$programId] ?? '';
unset($_SESSION['curriculum_saved'][$programId]);
$messageType = 'success';

// =====================================================
// LOAD PROGRAM
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        id,
        program_code,
        program_name,
        department,
        degree_type,
        duration,
        status
    FROM programs
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    $programId
]);

$program = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$program) {
    header('Location: programs.php');
    exit;
}

// =====================================================
// POST ACTIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare("SELECT id FROM programs WHERE id=? AND status='ACTIVE' FOR UPDATE");
    $lock->execute([$programId]);
    if (!$lock->fetchColumn()) throw new DomainException('Activate this program before editing its curriculum.');

    $action = $_POST['action'] ?? '';

    // =================================================
    // ASSIGN SUBJECT
    // =================================================

    if ($action==='complete_semesters') {
        $selected=$_POST['rows'] ?? [];
        $target=$_POST['target'] ?? '';
        if (!is_array($selected) || !$selected || !in_array($target,['1ST','2ND','SUMMER'],true)) {
            throw new DomainException('Select subjects and a semester.');
        }
        $read=$pdo->prepare('SELECT id,subject_id,year_level_id,semester_number FROM program_subjects WHERE program_id=? FOR UPDATE');
        $read->execute([$programId]);
        $rows=array_column($read->fetchAll(PDO::FETCH_ASSOC),null,'id');
        $occupied=[];
        foreach ($rows as $row) {
            if (in_array(strtoupper(trim((string)$row['semester_number'])),semesterCodes($target),true)) {
                $occupied[$row['subject_id'].':'.$row['year_level_id']]=true;
            }
        }
        $write=$pdo->prepare('UPDATE program_subjects SET semester_number=? WHERE id=? AND program_id=?');
        foreach ($selected as $rowId=>$version) {
            $row=$rows[$rowId] ?? null;
            if (!$row || $version!==curriculumVersion($row)) throw new DomainException('Curriculum changed. Reload and review the selected subjects.');
            $code=strtoupper(trim((string)$row['semester_number']));
            foreach (['1ST','2ND','SUMMER'] as $known) {
                if (in_array($code,semesterCodes($known),true)) throw new DomainException('Only subjects missing a semester can be selected.');
            }
            $key=$row['subject_id'].':'.$row['year_level_id'];
            if (isset($occupied[$key])) throw new DomainException('Duplicate subject for that year and semester. Review the selection.');
            $occupied[$key]=true;
            $write->execute([$target,$rowId,$programId]);
        }
        $message=count($selected).' curriculum entries updated.';
        $messageType='success';
    } elseif ($action === 'assign') {

        $extra = $_POST['extra_subjects'] ?? [];
        if (!is_array($extra) || ($extra && !empty($_POST['edit_id']))) {
            throw new DomainException('Edit one existing assignment at a time.');
        }
        $batch = [$_POST['subject_id'] ?? '', ...array_values($extra)];
        $seen = [];
        foreach ($batch as $rawId) {
        $subjectId = filter_var($rawId, FILTER_VALIDATE_INT);
        if (isset($seen[$subjectId])) throw new DomainException('A subject was selected twice. Nothing was saved.');
        $seen[$subjectId] = true;

        $yearLevelId = filter_var(
            $_POST['year_level_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $semesterNumber = strtoupper(
            trim(
                $_POST['semester_number'] ?? ''
            )
        );

        // ---------------------------------------------
        // VALIDATION
        // ---------------------------------------------

        if (
            !$subjectId ||
            !$yearLevelId ||
            !in_array(
                $semesterNumber,
                ['1ST', '2ND', 'SUMMER'],
                true
            )
        ) {

            $message =
                'Please complete all required fields.';

            $messageType = 'error';

        } else {

            // -----------------------------------------
            // VERIFY ACTIVE SUBJECT
            // -----------------------------------------

            $subjectStmt = $pdo->prepare("
                SELECT
                    id,
                    subject_code,
                    subject_name
                FROM subjects
                WHERE id = ?
                  AND status = 'ACTIVE'
                LIMIT 1
            ");

            $subjectStmt->execute([
                $subjectId
            ]);

            $subject = $subjectStmt->fetch(
                PDO::FETCH_ASSOC
            );

            // -----------------------------------------
            // VERIFY ACADEMIC LEVEL
            // -----------------------------------------

            $yearStmt = $pdo->prepare("
                SELECT
                    id,
                    year_number,
                    year_name,
                    period_type
                FROM year_levels
                WHERE id = ?
                LIMIT 1
            ");

            $yearStmt->execute([
                $yearLevelId
            ]);

            $yearLevel = $yearStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$subject) {

                $message =
                    'The selected subject is not available.';

                $messageType = 'error';

            } elseif (!$yearLevel) {

                $message =
                    'The selected academic level does not exist.';

                $messageType = 'error';

            } else {

                $editId = (int)($_POST['edit_id'] ?? 0);
                $aliases = semesterCodes($semesterNumber);
                $lookup = $pdo->prepare("SELECT id,year_level_id,semester_number FROM program_subjects
                    WHERE program_id=? AND subject_id=? ORDER BY id FOR UPDATE");
                $lookup->execute([$programId,$subjectId]);
                $editing = null;
                $blank = [];
                $duplicate = false;
                foreach ($lookup as $row) {
                    if ((int)$row['id'] === $editId) {
                        $editing = $row;
                        continue;
                    }
                    if ((int)$row['year_level_id'] !== $yearLevelId) continue;
                    $code = strtoupper(trim((string)$row['semester_number']));
                    if ($code === '') $blank[] = $row;
                    if (in_array($code,$aliases,true)) $duplicate = true;
                }
                if ($editId && (!$editing || curriculumVersion($editing) !== ($_POST['edit_version'] ?? ''))) {
                    $message = 'This assignment changed. Open it again to edit the latest version.';
                    $messageType = 'error';
                } elseif ($duplicate) {
                    $message = $subject['subject_code'].' is already assigned to that year and semester.';
                    $messageType = 'error';
                } elseif (!$editId && count($blank) > 1) {
                    $message = 'Multiple rows need a semester. Use Edit on the row you want to complete.';
                    $messageType = 'error';
                } else {
                    $updateId = $editId ?: (int)($blank[0]['id'] ?? 0);
                    if ($updateId) {
                        $write = $pdo->prepare('UPDATE program_subjects SET year_level_id=?, semester_number=? WHERE id=? AND program_id=?');
                        $write->execute([$yearLevelId,$semesterNumber,$updateId,$programId]);
                    } else {
                        $write = $pdo->prepare('INSERT INTO program_subjects (program_id,subject_id,year_level_id,semester_number) VALUES (?,?,?,?)');
                        $write->execute([$programId,$subjectId,$yearLevelId,$semesterNumber]);
                    }

                    // ---------------------------------
                    // ACTIVITY LOG
                    // ---------------------------------

                    if (function_exists('logActivity')) {

                        logActivity(
                            $pdo,
                            isset($_SESSION['user_id'])
                                ? (int)$_SESSION['user_id']
                                : null,
                            $updateId ? 'UPDATE' : 'ASSIGN',
                            'PROGRAM_SUBJECTS',
                            sprintf(
                                'Assigned subject %s - %s to program %s (%s), %s %s, %s.',
                                $subject['subject_code'],
                                $subject['subject_name'],
                                $program['program_code'],
                                $program['program_name'],
                                academicLevelPrefix(
                                    $yearLevel['period_type']
                                ),
                                $yearLevel['year_number'],
                                semesterLabel($semesterNumber)
                            )
                        );
                    }

                    $message =
                        $updateId ? 'Curriculum assignment updated.' : 'Subject assigned to the program.';

                    $messageType = 'success';
                }
            }
        }
        if ($messageType === 'error') throw new DomainException($message.' Nothing was saved.');
        }
        if (count($batch)>1) $message = count($batch).' subjects saved for '.semesterLabel($semesterNumber).'.';
    }

    // =================================================
    // REMOVE SUBJECT
    // =================================================

    elseif ($action === 'remove') {

        $assignmentId = filter_var(
            $_POST['assignment_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$assignmentId) {

            $message =
                'Invalid subject assignment.';

            $messageType = 'error';

        } else {

            // -----------------------------------------
            // GET ASSIGNMENT
            // -----------------------------------------

            $assignmentStmt = $pdo->prepare("
                SELECT
                    ps.id,
                    ps.program_id,
                    ps.subject_id,
                    ps.year_level_id,
                    ps.semester_number,

                    s.subject_code,
                    s.subject_name,

                    yl.year_number,
                    yl.year_name,
                    yl.period_type

                FROM program_subjects ps

                INNER JOIN subjects s
                    ON s.id = ps.subject_id

                LEFT JOIN year_levels yl
                    ON yl.id = ps.year_level_id

                WHERE ps.id = ?
                  AND ps.program_id = ?

                LIMIT 1
            ");

            $assignmentStmt->execute([
                $assignmentId,
                $programId
            ]);

            $assignment = $assignmentStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$assignment) {

                $message =
                    'The selected subject assignment could not be found.';

                $messageType = 'error';

            } else {

                // -------------------------------------
                // DELETE ASSIGNMENT
                // -------------------------------------

                if (curriculumVersion($assignment) !== ($_POST['edit_version'] ?? '')) {
                    throw new DomainException('This assignment changed. Review it before removing it.');
                }
                $deleteStmt = $pdo->prepare("
                    DELETE FROM program_subjects
                    WHERE id = ?
                      AND program_id = ?
                ");

                $deleteStmt->execute([
                    $assignmentId,
                    $programId
                ]);

                // -------------------------------------
                // ACTIVITY LOG
                // -------------------------------------

                if (function_exists('logActivity')) {

                    logActivity(
                        $pdo,
                        isset($_SESSION['user_id'])
                            ? (int)$_SESSION['user_id']
                            : null,
                        'REMOVE',
                        'PROGRAM_SUBJECTS',
                        sprintf(
                            'Removed subject %s - %s from program %s (%s), %s %s, %s.',
                            $assignment['subject_code'],
                            $assignment['subject_name'],
                            $program['program_code'],
                            $program['program_name'],
                            academicLevelPrefix(
                                $assignment['period_type'] ?? ''
                            ),
                            $assignment['year_number'] ?? '',
                            semesterLabel(
                                $assignment['semester_number']
                            )
                        )
                    );
                }

                $message =
                    'Subject assignment removed successfully.';

                $messageType = 'success';
            }
        }
    }
    if ($messageType === 'success' && $message !== '') {
        $pdo->commit();
        $_SESSION['curriculum_saved'][$programId] = $message;
        header('Location: /admin/program-subjects?program_id='.$programId, true, 303);
        exit;
    }
    $pdo->rollBack();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $messageType = 'error';
        $message = $ex instanceof DomainException ? $ex->getMessage() : 'Could not save the curriculum. Please retry.';
        if (!($ex instanceof DomainException)) error_log($ex->getMessage());
    }
}

// =====================================================
// LOAD ACADEMIC LEVELS
// =====================================================

$yearLevelStmt = adminPreparedQuery($pdo, "
    SELECT
        id,
        year_number,
        year_name,
        period_type
    FROM year_levels

    ORDER BY
        CASE period_type
            WHEN 'YEAR' THEN 1
            WHEN 'MONTH' THEN 2
            WHEN 'TERM' THEN 3
            ELSE 4
        END ASC,

        year_number ASC,
        year_name ASC
");

$yearLevels = $yearLevelStmt->fetchAll(
    PDO::FETCH_ASSOC
);

// =====================================================
// LOAD ACTIVE SUBJECTS
// =====================================================

$fullCatalog = ($_GET['catalog'] ?? '')==='all';
$catalogScope = $fullCatalog ? '' : ' AND EXISTS (SELECT 1 FROM program_subjects link WHERE link.subject_id=subjects.id AND link.program_id=?)';
$subjectStmt = $pdo->prepare("
    SELECT
        id,
        subject_code,
        subject_name,
        units,
        lecture_hours,
        laboratory_hours,
        room_type
    FROM subjects
    WHERE status = 'ACTIVE'
    $catalogScope
    ORDER BY subject_code ASC
");
$subjectStmt->execute($fullCatalog ? [] : [$programId]);

$subjects = $subjectStmt->fetchAll(
    PDO::FETCH_ASSOC
);

// =====================================================
// LOAD ASSIGNED SUBJECTS
// =====================================================

$assignedStmt = $pdo->prepare("
    SELECT
        ps.id,
        ps.program_id,
        ps.subject_id,
        ps.year_level_id,
        ps.semester_number,

        s.subject_code,
        s.subject_name,
        s.units,
        s.lecture_hours,
        s.laboratory_hours,
        s.room_type,

        yl.year_number,
        yl.year_name,
        yl.period_type

    FROM program_subjects ps

    INNER JOIN subjects s
        ON s.id = ps.subject_id

    LEFT JOIN year_levels yl
        ON yl.id = ps.year_level_id

    WHERE ps.program_id = ?

    ORDER BY

        CASE yl.period_type
            WHEN 'YEAR' THEN 1
            WHEN 'MONTH' THEN 2
            WHEN 'TERM' THEN 3
            ELSE 4
        END ASC,

        yl.year_number ASC,

        CASE ps.semester_number
            WHEN '1ST' THEN 1
            WHEN '2ND' THEN 2
            WHEN 'SUMMER' THEN 3
            ELSE 4
        END ASC,

        s.subject_code ASC
");

$assignedStmt->execute([
    $programId
]);

$assignedSubjects = $assignedStmt->fetchAll(
    PDO::FETCH_ASSOC
);
$missingSemester = 0;
foreach ($assignedSubjects as &$entry) {
    $entry['version'] = curriculumVersion($entry);
    $raw = strtoupper(trim((string)$entry['semester_number']));
    $entry['semester_number'] = '';
    foreach (['1ST','2ND','SUMMER'] as $termCode) {
        if (in_array($raw,semesterCodes($termCode),true)) {
            $entry['semester_number'] = $termCode;
            break;
        }
    }
    if (!$entry['semester_number']) $missingSemester++;
}
unset($entry);

// =====================================================
// STATISTICS
// =====================================================

$assignedSubjectCount = count(
    $assignedSubjects
);

$totalUnits = 0;
$firstSemesterCount = 0;
$secondSemesterCount = 0;
$summerCount = 0;

foreach ($assignedSubjects as $assignedSubject) {

    $totalUnits += (float)(
        $assignedSubject['units'] ?? 0
    );

    if (
        $assignedSubject['semester_number'] === '1ST'
    ) {

        $firstSemesterCount++;

    } elseif (
        $assignedSubject['semester_number'] === '2ND'
    ) {

        $secondSemesterCount++;

    } elseif (
        $assignedSubject['semester_number'] === 'SUMMER'
    ) {

        $summerCount++;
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
        Program Subjects -
        <?= e($program['program_code']) ?>
        - PITA Smart Scheduler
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

        /* =====================================================
           GLOBAL
        ===================================================== */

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


        /* =====================================================
           HEADER
        ===================================================== */

        .header {
            box-shadow:
                0 2px 12px rgba(1, 41, 112, 0.08);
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


        /* =====================================================
           SIDEBAR
        ===================================================== */

        .sidebar {
            box-shadow:
                0 0 20px rgba(1, 41, 112, 0.05);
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
           PROGRAM CARD
        ===================================================== */

        .program-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px rgba(1, 41, 112, 0.06);
        }

        .program-card .card-body {
            padding: 24px;
        }


        /* =====================================================
           PROGRAM INFORMATION
        ===================================================== */

        .program-info-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px rgba(1, 41, 112, 0.06);
            overflow: hidden;
        }

        .program-info-header {
            padding: 20px 24px;
            border-bottom: 1px solid #edf1f6;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .program-info-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .program-icon {
            width: 52px;
            height: 52px;
            min-width: 52px;
            border-radius: 12px;
            background: #eaf2ff;
            color: #0d6efd;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .program-info-title {
            margin: 0;
            color: #012970;
            font-size: 20px;
            font-weight: 700;
        }

        .program-info-subtitle {
            margin: 3px 0 0;
            color: #899bbd;
            font-size: 11px;
        }

        .program-info-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            padding: 17px 24px;
            background: #fafcff;
        }

        .program-meta-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 10px;
            border-radius: 7px;
            background: #fff;
            border: 1px solid #edf1f6;
            color: #6c757d;
            font-size: 11px;
            font-weight: 600;
        }

        .program-meta-item i {
            color: #0d6efd;
            font-size: 14px;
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


        /* =====================================================
           STATUS
        ===================================================== */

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


        /* =====================================================
           TOOLBAR
        ===================================================== */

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


        /* =====================================================
           BUTTONS
        ===================================================== */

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


        /* =====================================================
           ASSIGN CARD
        ===================================================== */

        .assign-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px rgba(1, 41, 112, 0.06);
        }

        .assign-card .card-header {
            background: #fff;
            border-bottom: 1px solid #edf1f6;
            padding: 18px 24px;
        }

        .assign-card-title {
            margin: 0;
            color: #012970;
            font-size: 16px;
            font-weight: 700;
        }

        .assign-card-subtitle {
            margin: 3px 0 0;
            color: #899bbd;
            font-size: 11px;
        }

        .assign-card .card-body {
            padding: 24px;
        }

        .btn-assign {
            min-height: 42px;
            border-radius: 8px;
            padding: 0 18px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }


        /* =====================================================
           FORM
        ===================================================== */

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


        /* =====================================================
           STATISTICS
        ===================================================== */

        .subject-stat-card {
            border: 0;
            border-radius: 14px;
            box-shadow:
                0 4px 18px rgba(1, 41, 112, 0.06);
        }

        .subject-stat-card .card-body {
            padding: 20px;
        }

        .subject-stat-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .subject-stat-label {
            font-size: 12px;
            color: #6c757d;
        }

        .subject-stat-value {
            font-size: 22px;
            font-weight: 700;
            color: #012970;
        }


        /* =====================================================
           TABLE
        ===================================================== */

        .program-table-wrapper {
            overflow-x: auto;
        }

        .program-table {
            margin-bottom: 0;
            min-width: 1000px;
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


        /* =====================================================
           SUBJECT
        ===================================================== */

        .subject-code {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #eaf2ff;
            color: #0d6efd;
            font-size: 11px;
            font-weight: 700;
        }

        .subject-name {
            font-weight: 700;
            color: #012970;
        }

        .subject-hours {
            color: #6c757d;
            font-weight: 600;
        }

        .subject-units {
            font-weight: 700;
            color: #012970;
        }

        .year-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #f3eaff;
            color: #6f42c1;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .semester-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #e9f8f0;
            color: #198754;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .room-type-badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 6px;
            background: #fff7df;
            color: #b58100;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }


        /* =====================================================
           ACADEMIC LEVEL TYPE
        ===================================================== */

        .period-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .period-type-badge.year {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .period-type-badge.month {
            background: #e9f8f0;
            color: #198754;
        }

        .period-type-badge.term {
            background: #fff7df;
            color: #b58100;
        }


        /* =====================================================
           ACTION BUTTON
        ===================================================== */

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

        .program-action-btn.delete:hover {
            background: #ffe9e9;
            color: #dc3545;
        }


        /* =====================================================
           PAGINATION
        ===================================================== */

        .program-pagination-wrapper {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
            align-items: center;
            gap: 15px;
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
            justify-content: center;
            flex-wrap: wrap;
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


        /* =====================================================
           EMPTY STATE
        ===================================================== */

        .empty-state {
            text-align: center;
            padding: 55px 20px;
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
            cursor: pointer;
        }

        .modal-close-btn:hover {
            background: #ffe9e9;
            color: #dc3545;
        }

        .program-modal-body {
            padding: 24px;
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


        /* =====================================================
           DELETE MODAL CONTENT
        ===================================================== */

        .delete-confirm-content {
            display: flex;
            align-items: flex-start;
            gap: 16px;
        }

        .delete-confirm-icon {
            width: 48px;
            height: 48px;
            min-width: 48px;
            border-radius: 10px;
            background: #ffe9e9;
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
            margin: 0 0 5px;
            color: #012970;
            font-size: 15px;
            font-weight: 700;
        }

        .delete-confirm-text p {
            margin: 0;
            color: #899bbd;
            font-size: 12px;
            line-height: 1.6;
        }

        .delete-program-name {
            margin: 8px 0;
            padding: 10px 12px;
            border-radius: 8px;
            background: #f8faff;
            border: 1px solid #edf1f6;
            color: #012970;
            font-size: 13px;
            font-weight: 700;
        }

        .delete-warning-text {
            margin-top: 8px !important;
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
                0 8px 25px rgba(0, 0, 0, 0.18);
            animation:
                toastSlideIn 0.35s ease forwards;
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
            font-weight: 700;
            font-size: 15px;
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
           MOBILE
        ===================================================== */

        @media (max-width: 576px) {

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: auto;
                max-width: none;
            }

            .program-pagination-wrapper {
                grid-template-columns: minmax(0, 1fr);
            }

            .program-pagination-info {
                width: 100%;
                text-align: center;
            }

            .delete-confirm-content {
                gap: 12px;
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

            .program-card .card-body {
                padding: 16px;
            }

            .assign-card .card-body {
                padding: 16px;
            }

            .program-info-header {
                padding: 18px;
            }

            .program-info-meta {
                padding: 15px 18px;
            }

            .program-table-wrapper {
                overflow-x: auto;
            }

            .program-table {
                min-width: 1000px;
            }

            .btn-assign {
                width: 100%;
            }

            .program-modal {
                max-width: 100%;
            }

            .program-modal-header {
                padding: 18px;
            }

            .program-modal-body {
                padding: 18px;
            }

            .program-modal-footer {
                padding: 14px 18px;
            }

        }

    </style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>


<body>


<?php $adminBreadcrumbPage = 'Curriculum'; require __DIR__ . '/includes/admin-header.php'; ?>

<!-- =====================================================
     MAIN
====================================================== -->

<main
    id="main"
    class="main"
>


    <!-- =================================================
         PAGE TITLE
    ================================================== -->

    <div class="pagetitle">

        <h1>
                Curriculum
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

                <li class="breadcrumb-item">
                    <a href="programs.php">
                        Programs
                    </a>

                </li>

                <li class="breadcrumb-item">     
                        Program Subjects       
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
            role="alert"
        >

            <div class="toast-icon">

                <?= $messageType === 'success'
                    ? '✓'
                    : '!' ?>

            </div>

            <div class="toast-text">

                <?= e($message) ?>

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
         PROGRAM INFORMATION
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card program-info-card">

                    <div class="program-info-header">

                        <div class="program-info-left">

                            <div class="program-icon">

                                <i class="bi bi-mortarboard"></i>

                            </div>

                            <div>

                                <h4 class="program-info-title">

                                    <?= e(
                                        $program['program_name']
                                    ) ?>

                                </h4>

                                <p class="program-info-subtitle">

                                    Manage the subjects assigned
                                    to this academic program.

                                </p>

                            </div>

                        </div>


                        <a
                            href="/admin/program-subjects"
                            class="btn btn-light btn-sm"
                            style="
                                border-radius:8px;
                                font-size:13px;
                                font-weight:600;
                                padding:9px 14px;
                            "
                        >

                            <i class="bi bi-arrow-left me-1"></i>

                            Change program

                        </a>

                    </div>


                    <div class="program-info-meta">

                        <span class="program-meta-item">

                            <i class="bi bi-code-square"></i>

                            <span class="program-code">

                                <?= e(
                                    $program['program_code']
                                ) ?>

                            </span>

                        </span>


                        <span class="program-meta-item">

                            <i class="bi bi-building"></i>

                            <?= e(
                                $program['department'] ?: '—'
                            ) ?>

                        </span>


                        <span class="program-meta-item">

                            <i class="bi bi-mortarboard"></i>

                            <?= e(
                                $program['degree_type'] ?: '—'
                            ) ?>

                        </span>


                        <span class="program-meta-item">

                            <i class="bi bi-calendar3"></i>

                            <?= e(
                                $program['duration'] ?: '—'
                            ) ?>

                        </span>


                        <span class="program-meta-item">

                            <i class="bi bi-circle-fill"></i>

                            <?php if (
                                $program['status'] === 'ACTIVE'
                            ): ?>

                                <span class="status-badge active">

                                    <span class="status-dot"></span>

                                    Active

                                </span>

                            <?php else: ?>

                                <span class="status-badge inactive">

                                    <span class="status-dot"></span>

                                    Inactive

                                </span>

                            <?php endif; ?>

                        </span>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         STATISTICS
    ================================================== -->

    <section class="section">

        <div class="row">


            <div class="col-lg-3 col-md-6">

                <div class="card subject-stat-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="subject-stat-icon"
                                style="
                                    background:#eaf2ff;
                                    color:#0d6efd;
                                "
                            >

                                <i class="bi bi-journal-bookmark"></i>

                            </div>

                            <div class="ms-3">

                                <div class="subject-stat-label">
                                    Assigned Subjects
                                </div>

                                <div class="subject-stat-value">

                                    <?= $assignedSubjectCount ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card subject-stat-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="subject-stat-icon"
                                style="
                                    background:#e9f8f0;
                                    color:#198754;
                                "
                            >

                                <i class="bi bi-calculator"></i>

                            </div>

                            <div class="ms-3">

                                <div class="subject-stat-label">
                                    Total Units
                                </div>

                                <div
                                    class="subject-stat-value"
                                    style="color:#198754;"
                                >

                                    <?= e(
                                        rtrim(
                                            rtrim(
                                                number_format(
                                                    $totalUnits,
                                                    2
                                                ),
                                                '0'
                                            ),
                                            '.'
                                        )
                                    ) ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card subject-stat-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="subject-stat-icon"
                                style="
                                    background:#f3eaff;
                                    color:#6f42c1;
                                "
                            >

                                <i class="bi bi-1-circle"></i>

                            </div>

                            <div class="ms-3">

                                <div class="subject-stat-label">
                                    1st Semester
                                </div>

                                <div
                                    class="subject-stat-value"
                                    style="color:#6f42c1;"
                                >

                                    <?= $firstSemesterCount ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <div class="col-lg-3 col-md-6">

                <div class="card subject-stat-card">

                    <div class="card-body">

                        <div class="d-flex align-items-center">

                            <div
                                class="subject-stat-icon"
                                style="
                                    background:#fff7df;
                                    color:#b58100;
                                "
                            >

                                <i class="bi bi-2-circle"></i>

                            </div>

                            <div class="ms-3">

                                <div class="subject-stat-label">
                                    2nd Semester
                                </div>

                                <div
                                    class="subject-stat-value"
                                    style="color:#b58100;"
                                >

                                    <?= $secondSemesterCount ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ASSIGN SUBJECT
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card assign-card">

                    <div class="card-header">

                        <h5 class="assign-card-title" id="assignment-title">

                            <i class="bi bi-plus-circle me-1"></i>

                            Assign Subject

                        </h5>

                        <p class="assign-card-subtitle">

                            Choose the year and semester when the subject is taught.

                        </p>

                    </div>


                    <div class="card-body">

                        <?php if ($missingSemester): ?>
                        <details id="semester-batch" class="border rounded p-3 mb-2" <?= isset($_GET['review'])?'open':'' ?>>
                            <summary class="fw-semibold text-primary">Set a semester for several subjects</summary>
                            <form method="post" class="mt-2">
                                <input type="hidden" name="action" value="complete_semesters">
                                <label><input type="checkbox" onchange="this.form.querySelectorAll('[data-missing]').forEach(box=>box.checked=this.checked)"> Select all missing</label>
                                <div class="my-2" style="max-height:15rem;overflow:auto">
                                <?php foreach ($assignedSubjects as $entry): if ($entry['semester_number']) continue; ?>
                                    <label class="d-block py-1"><input type="checkbox" data-missing name="rows[<?= (int)$entry['id'] ?>]" value="<?= e($entry['version']) ?>">
                                    <?= e(($entry['year_name'] ?? 'All years').' · '.$entry['subject_code'].' · '.$entry['subject_name']) ?></label>
                                <?php endforeach ?>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                <select class="form-select w-auto" name="target" aria-label="Assign semester" required>
                                <option value="">Choose semester</option><option value="1ST">1st Semester</option><option value="2ND">2nd Semester</option><option value="SUMMER">Summer</option>
                                </select><button class="btn btn-primary">Update selected subjects</button></div>
                            </form>
                        </details>
                        <div class="alert alert-warning d-flex flex-wrap gap-2 align-items-center justify-content-between">
                            <span><?= $missingSemester ?> <?= $missingSemester === 1 ? 'subject needs' : 'subjects need' ?> a semester before scheduling.</span>
                            <button type="button" class="btn btn-sm btn-outline-dark" id="show-missing">Review missing semesters</button>
                        </div>
                        <?php endif; ?>
                        <div class="mb-3 small">
                        <?php if ($fullCatalog): ?>
                        Showing all active subjects. <a href="?program_id=<?= $programId ?>#curriculum-form">Show only <?= e($program['program_code']) ?></a>
                        <?php else: ?>
                        <?= $subjects ? 'Showing only '.e($program['program_code']).' subjects.' : 'No active subjects linked yet.' ?>
                        <a href="?program_id=<?= $programId ?>&amp;catalog=all#curriculum-form">Add from full subject list</a>
                        <?php endif; ?>
                        </div>
                        <?php if (!$missingSemester): ?><span id="semester-batch"></span><?php endif ?>
                        <form id="curriculum-form"  method="POST" action="">
                            <input type="hidden" name="edit_id" value="">
                            <input type="hidden" name="edit_version" value="">
                            <input type="hidden" id="locked-subject" name="subject_id" disabled>

                            <input
                                type="hidden"
                                name="action"
                                value="assign"
                            >


                            <div class="row g-3 align-items-end">


                                <div class="col-lg-5 col-md-6">

                                    <label
                                        class="form-label"
                                        for="subject_id"
                                    >
                                        Subject
                                    </label>

                                    <select
                                        name="subject_id"
                                        id="subject_id"
                                        class="form-select"
                                        required
                                    >

                                        <option value="">
                                            Select subject
                                        </option>

                                        <?php foreach (
                                            $subjects
                                            as $subject
                                        ): ?>

                                            <option
                                                value="<?= (int)$subject['id'] ?>"
                                            >

                                                <?= e(
                                                    $subject['subject_code']
                                                ) ?>

                                                -
                                                <?= e(
                                                    $subject['subject_name']
                                                ) ?>

                                                <?php if (
                                                    $subject['units'] !== null
                                                ): ?>

                                                    (
                                                    <?= e(
                                                        $subject['units']
                                                    ) ?>
                                                    units)

                                                <?php endif; ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>


                                <div class="col-lg-2 col-md-3">

                                    <label
                                        class="form-label"
                                        for="year_level_id"
                                    >
                                        Academic Level
                                    </label>

                                    <select
                                        name="year_level_id"
                                        id="year_level_id"
                                        class="form-select"
                                        required
                                    >

                                        <option value="">
                                            Select level
                                        </option>

                                        <?php foreach (
                                            $yearLevels
                                            as $yearLevel
                                        ): ?>

                                            <option
                                                value="<?= (int)$yearLevel['id'] ?>"
                                            >

                                                <?= e(
                                                    academicLevelLabel(
                                                        $yearLevel['year_number'],
                                                        $yearLevel['year_name'],
                                                        $yearLevel['period_type']
                                                    )
                                                ) ?>

                                                -
                                                <?= e(
                                                    periodTypeLabel(
                                                        $yearLevel['period_type']
                                                    )
                                                ) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>


                                <div class="col-lg-2 col-md-3">

                                    <label
                                        class="form-label"
                                        for="semester_number"
                                    >
                                        Semester
                                    </label>

                                    <select
                                        name="semester_number"
                                        id="semester_number"
                                        class="form-select"
                                        required
                                    >

                                        <option value="">
                                            Select semester
                                        </option>

                                        <option value="1ST">
                                            1st Semester
                                        </option>

                                        <option value="2ND">
                                            2nd Semester
                                        </option>

                                        <option value="SUMMER">
                                            Summer
                                        </option>

                                    </select>

                                </div>


                                <div class="col-lg-3">

                                    <button id="save-assignment" type="submit" class="btn btn-primary btn-assign w-100">

                                        <i class="bi bi-plus-lg"></i>

                                        Assign Subject

                                    </button>

                                    <button id="cancel-assignment" type="button" class="btn btn-link w-100" hidden>Cancel edit</button>
                                </div>

                            </div>

                            <div id="extra-subjects"></div>
                            <button type="button" class="btn btn-outline-primary mt-3" id="add-another">+ Another subject for this year and semester</button>
                        </form>

                    </div>

                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         ASSIGNED SUBJECTS
    ================================================== -->

    <section class="section">

        <div class="row">

            <div class="col-12">

                <div class="card program-card">

                    <div class="card-body">


                        <div class="program-toolbar">

                            <div class="program-toolbar-left">

                                <div>

                                    <h5
                                        style="
                                            margin:0;
                                            color:#012970;
                                            font-size:17px;
                                            font-weight:700;
                                        "
                                    >

                                        Assigned Subjects

                                    </h5>

                                    <div
                                        style="
                                            color:#899bbd;
                                            font-size:11px;
                                            margin-top:3px;
                                        "
                                    >

                                        Subjects currently assigned
                                        to this program.

                                    </div>

                                </div>

                            </div>


                            <div>

                                <span
                                    class="program-meta-item"
                                >

                                    <i class="bi bi-journal-bookmark"></i>

                                    <?= $assignedSubjectCount ?>

                                    subject<?= $assignedSubjectCount == 1 ? '' : 's' ?>

                                </span>

                            </div>

                        </div>


                        <!-- SEARCH / FILTER -->

                        <div
                            class="program-toolbar"
                            style="margin-bottom:18px;"
                        >

                            <div
                                class="program-toolbar-left"
                                style="width:100%;"
                            >

                                <div class="program-search">

                                    <i class="bi bi-search"></i>

                                    <input
                                        type="text"
                                        id="subjectSearch"
                                        class="form-control"
                                        placeholder="Search subjects..."
                                    >

                                </div>


                                <select
                                    id="semesterFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Semesters
                                    </option>
                                    <option value="MISSING">Needs semester (<?= $missingSemester ?>)</option>

                                    <option value="1ST">
                                        1st Semester
                                    </option>

                                    <option value="2ND">
                                        2nd Semester
                                    </option>

                                    <option value="SUMMER">
                                        Summer
                                    </option>

                                </select>


                                <select
                                    id="yearFilter"
                                    class="form-select filter-select"
                                >

                                    <option value="ALL">
                                        All Academic Levels
                                    </option>

                                    <?php foreach (
                                        $yearLevels
                                        as $yearLevel
                                    ): ?>

                                        <option
                                            value="<?= (int)$yearLevel['id'] ?>"
                                        >

                                            <?= e(
                                                academicLevelLabel(
                                                    $yearLevel['year_number'],
                                                    $yearLevel['year_name'],
                                                    $yearLevel['period_type']
                                                )
                                            ) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        </div>


                        <!-- TABLE -->

                        <div class="program-table-wrapper">

                            <table
                                class="table program-table"
                                id="subjectTable"
                            >

                                <thead>

                                    <tr>

                                        <th>
                                            Academic Level
                                        </th>

                                        <th>
                                            Type
                                        </th>

                                        <th>
                                            Semester
                                        </th>

                                        <th>
                                            Subject Code
                                        </th>

                                        <th>
                                            Subject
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
                                            Action
                                        </th>

                                    </tr>

                                </thead>


                                <tbody id="subjectTableBody">

                                    <?php if (
                                        empty($assignedSubjects)
                                    ): ?>

                                        <tr id="noSubjectsRow">

                                            <td
                                                colspan="10"
                                                class="text-center text-muted py-4"
                                            >

                                                No subjects have been
                                                assigned to this program yet.

                                            </td>

                                        </tr>

                                    <?php else: ?>

                                        <?php foreach (
                                            $assignedSubjects
                                            as $assigned
                                        ): ?>

                                            <?php

                                            $periodType =
                                                strtoupper(
                                                    $assigned['period_type']
                                                    ?? 'YEAR'
                                                );

                                            $periodLabel =
                                                periodTypeLabel(
                                                    $periodType
                                                );

                                            $academicLabel =
                                                academicLevelLabel(
                                                    $assigned['year_number'] ?? '',
                                                    $assigned['year_name'] ?? '',
                                                    $periodType
                                                );

                                            $searchData = strtolower(
                                                implode(
                                                    ' ',
                                                    [
                                                        $assigned['subject_code'] ?? '',
                                                        $assigned['subject_name'] ?? '',
                                                        $assigned['year_number'] ?? '',
                                                        $assigned['year_name'] ?? '',
                                                        $periodLabel,
                                                        $academicLabel,
                                                        semesterLabel(
                                                            $assigned['semester_number']
                                                        ),
                                                        $assigned['room_type'] ?? '',
                                                        $assigned['units'] ?? '',
                                                        $assigned['lecture_hours'] ?? '',
                                                        $assigned['laboratory_hours'] ?? ''
                                                    ]
                                                )
                                            );

                                            $periodClass =
                                                strtolower(
                                                    $periodType
                                                );

                                            ?>

                                            <tr
                                                data-subject-row="1"
                                                data-search="<?= e(
                                                    $searchData
                                                ) ?>"
                                                data-semester="<?= e(
                                                    $assigned['semester_number']
                                                ) ?>"
                                                data-year="<?= (int)(
                                                    $assigned['year_level_id'] ?? 0
                                                ) ?>"
                                            >


                                                <td>

                                                    <span class="year-badge">

                                                        <i
                                                            class="bi bi-layers me-1"
                                                        ></i>

                                                        <?= e(
                                                            $academicLabel
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span
                                                        class="period-type-badge <?= e(
                                                            $periodClass
                                                        ) ?>"
                                                    >

                                                        <?php if (
                                                            $periodType === 'YEAR'
                                                        ): ?>

                                                            <i class="bi bi-calendar3"></i>

                                                        <?php elseif (
                                                            $periodType === 'MONTH'
                                                        ): ?>

                                                            <i class="bi bi-calendar-month"></i>

                                                        <?php else: ?>

                                                            <i class="bi bi-clock-history"></i>

                                                        <?php endif; ?>

                                                        <?= e(
                                                            $periodLabel
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="semester-badge">

                                                        <i
                                                            class="bi bi-calendar3 me-1"
                                                        ></i>

                                                        <?= e(
                                                            semesterLabel(
                                                                $assigned['semester_number']
                                                            )
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="subject-code">

                                                        <?= e(
                                                            $assigned['subject_code']
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="subject-name">

                                                        <?= e(
                                                            $assigned['subject_name']
                                                        ) ?>

                                                    </div>

                                                </td>


                                                <td>

                                                    <span class="subject-units">

                                                        <?= e(
                                                            $assigned['units']
                                                            ?? '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <span class="subject-hours">

                                                        <?= e(
                                                            $assigned['lecture_hours']
                                                            ?? '—'
                                                        ) ?>

                                                    </span>

                                                    <?php if (
                                                        $assigned['lecture_hours']
                                                        !== null &&
                                                        $assigned['lecture_hours']
                                                        !== ''
                                                    ): ?>

                                                        <small class="text-muted">
                                                            hrs
                                                        </small>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <span class="subject-hours">

                                                        <?= e(
                                                            $assigned['laboratory_hours']
                                                            ?? '—'
                                                        ) ?>

                                                    </span>

                                                    <?php if (
                                                        $assigned['laboratory_hours']
                                                        !== null &&
                                                        $assigned['laboratory_hours']
                                                        !== ''
                                                    ): ?>

                                                        <small class="text-muted">
                                                            hrs
                                                        </small>

                                                    <?php endif; ?>

                                                </td>


                                                <td>

                                                    <span class="room-type-badge">

                                                        <?= e(
                                                            $assigned['room_type']
                                                            ?: '—'
                                                        ) ?>

                                                    </span>

                                                </td>


                                                <td>

                                                    <div class="program-actions">
                                                        <button type="button" class="btn btn-sm btn-outline-primary edit-assignment"
                                                            data-id="<?= (int)$assigned['id'] ?>" data-subject="<?= (int)$assigned['subject_id'] ?>"
                                                            data-version="<?= e($assigned['version']) ?>" aria-label="Edit <?= e($assigned['subject_code']) ?>">Edit</button>

                                                        <form
                                                            method="POST"
                                                            action=""
                                                            class="remove-subject-form"
                                                        >

                                                            <input
                                                                type="hidden"
                                                                name="action"
                                                                value="remove"
                                                            >

                                                            <input
                                                                type="hidden"
                                                                name="assignment_id"
                                                                value="<?= (int)$assigned['id'] ?>"
                                                            >
                                                            <input type="hidden" name="edit_version" value="<?= e($assigned['version']) ?>">

                                                            <button
                                                                type="button"
                                                                class="program-action-btn delete remove-subject-btn"
                                                                title="Remove Subject"
                                                                data-subject-code="<?= e(
                                                                    $assigned['subject_code']
                                                                ) ?>"
                                                                data-subject-name="<?= e(
                                                                    $assigned['subject_name']
                                                                ) ?>"
                                                            >

                                                                <i class="bi bi-trash"></i>

                                                            </button>

                                                        </form>

                                                    </div>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </tbody>

                            </table>

                        </div>


                        <!-- PAGINATION -->

                        <div class="program-pagination-wrapper">

                            <div
                                id="subjectPaginationInfo"
                                class="program-pagination-info"
                            ></div>

                            <div
                                id="subjectPagination"
                                class="program-pagination"
                            ></div>

                        </div>


                        <!-- EMPTY SEARCH STATE -->

                        <div
                            id="emptyState"
                            class="empty-state"
                            style="display:none;"
                        >

                            <i class="bi bi-journal-x"></i>

                            <h5>
                                No Subjects Found
                            </h5>

                            <p>
                                No subjects match your current
                                search or filter.
                            </p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>


<!-- =====================================================
     REMOVE SUBJECT MODAL
====================================================== -->

<div
    id="removeSubjectModalOverlay"
    class="program-modal-overlay"
>

    <div
        class="program-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="removeSubjectModalTitle"
    >

        <div class="program-modal-header">

            <div>

                <h5
                    id="removeSubjectModalTitle"
                    class="program-modal-title"
                >

                    Remove Subject

                </h5>

                <p class="program-modal-subtitle">

                    Confirm removal of this subject assignment.

                </p>

            </div>


            <button
                type="button"
                class="modal-close-btn"
                id="closeRemoveSubjectModal"
                aria-label="Close"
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
                        Remove this subject?
                    </h5>

                    <p>
                        You are about to remove:
                    </p>


                    <div
                        id="removeSubjectName"
                        class="delete-program-name"
                    >
                        —
                    </div>


                    <p class="delete-warning-text">

                        This will remove the subject from this
                        program's curriculum. The subject itself
                        will not be deleted.

                    </p>

                </div>

            </div>

        </div>


        <div class="program-modal-footer">

            <button
                type="button"
                class="btn btn-light btn-modal"
                id="cancelRemoveSubjectModal"
            >

                Cancel

            </button>


            <button
                type="button"
                class="btn btn-danger btn-modal"
                id="confirmRemoveSubjectBtn"
            >

                <i class="bi bi-trash me-1"></i>

                Remove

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
// GLOBAL
// =====================================================

let subjectToRemoveForm = null;


// =====================================================
// TOAST
// =====================================================

function closeToast()
{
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
// DOM READY
// =====================================================

document.addEventListener(
    "DOMContentLoaded",
    function ()
    {

        // =================================================
        // ELEMENTS
        // =================================================

        const searchInput =
            document.getElementById(
                "subjectSearch"
            );

        const semesterFilter =
            document.getElementById(
                "semesterFilter"
            );

        const yearFilter =
            document.getElementById(
                "yearFilter"
            );

        document.getElementById('show-missing')?.addEventListener('click', () => {
            searchInput.value = '';
            yearFilter.value = 'ALL';
            semesterFilter.value = 'MISSING';
            semesterFilter.dispatchEvent(new Event('change'));
            semesterFilter.scrollIntoView({block:'center'});
            semesterFilter.focus({preventScroll:true});
        });
        const curriculumForm = document.getElementById('curriculum-form');
        const subjectPicker = document.getElementById('subject_id');
        const lockedSubject = document.getElementById('locked-subject');
        const cancelEdit = document.getElementById('cancel-assignment');
        const extra = document.getElementById('extra-subjects');
        const another = document.getElementById('add-another');
        function syncBatch() {
            const selects = [subjectPicker,...extra.querySelectorAll('select')];
            const selected = new Set(selects.map(s=>s.value).filter(Boolean));
            for (const select of selects) {
                for (const option of select.options) option.disabled = option.value!==select.value && selected.has(option.value);
            }
            if (!subjectPicker.disabled) document.getElementById('save-assignment').textContent =
                selects.length===1 ? 'Assign subject' : 'Assign '+selects.length+' subjects';
        }
        another.addEventListener('click',()=>{
            const line = document.createElement('div');
            line.className='d-flex gap-2 mt-2';
            const select = subjectPicker.cloneNode(true);
            select.removeAttribute('id');
            select.setAttribute('aria-label','Additional subject');
            select.name='extra_subjects[]';
            select.value='';
            const remove=document.createElement('button');
            remove.type='button';
            remove.className='btn btn-outline-secondary';
            remove.textContent='Remove';
            remove.onclick=()=>{line.remove();syncBatch()};
            line.append(select,remove);
            extra.append(line);
            syncBatch();
            select.focus();
        });
        curriculumForm.addEventListener('change',syncBatch);
        function setAssignment(button) {
            if (button && extra.childElementCount && !confirm('Discard the unsaved group and edit this row?')) return;
            extra.replaceChildren();
            syncBatch();
            const row = button?.closest('tr');
            const subject = button?.dataset.subject || '';
            subjectPicker.value = subject;
            if (button && !subjectPicker.value) {
                alert('Activate this subject in Subjects before editing its assignment.');
                return;
            }
            lockedSubject.disabled = !button;
            another.hidden = !!button;
            lockedSubject.value = subject;
            subjectPicker.disabled = !!button;
            curriculumForm.elements.edit_id.value = button?.dataset.id || '';
            curriculumForm.elements.edit_version.value = button?.dataset.version || '';
            curriculumForm.elements.year_level_id.value = row?.dataset.year || '';
            curriculumForm.elements.semester_number.value = row?.dataset.semester || '';
            document.getElementById('assignment-title').textContent = button ? 'Edit assignment' : 'Assign subject';
            document.getElementById('save-assignment').textContent = button ? 'Save changes' : 'Assign subject';
            cancelEdit.hidden = !button;
            curriculumForm.scrollIntoView({block:'center'});
            (button ? curriculumForm.elements.semester_number : subjectPicker).focus({preventScroll:true});
        }
        document.querySelectorAll('.edit-assignment').forEach(button => {
            button.addEventListener('click', () => setAssignment(button));
        });
        cancelEdit.addEventListener('click', () => setAssignment(null));

        const tableBody =
            document.getElementById(
                "subjectTableBody"
            );

        const emptyState =
            document.getElementById(
                "emptyState"
            );

        const pagination =
            document.getElementById(
                "subjectPagination"
            );

        const paginationInfo =
            document.getElementById(
                "subjectPaginationInfo"
            );


        // =================================================
        // PAGINATION
        // =================================================

        const ROWS_PER_PAGE = 10;

        let currentSubjectPage = 1;


        // =================================================
        // GET ROWS
        // =================================================

        function getSubjectRows()
        {

            if (!tableBody) {
                return [];
            }

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-subject-row="1"]'
                )
            );

        }


        // =================================================
        // FILTER
        // =================================================

        function getFilteredSubjectRows()
        {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();


            const selectedSemester =
                semesterFilter.value;


            const selectedYear =
                yearFilter.value;


            return getSubjectRows().filter(
                function (row)
                {

                    const searchData =
                        (
                            row.dataset.search ||
                            ""
                        )
                        .toLowerCase();


                    const rowSemester =
                        row.dataset.semester ||
                        "";


                    const rowYear =
                        row.dataset.year ||
                        "";


                    const matchesSearch =
                        searchValue === "" ||
                        searchData.includes(
                            searchValue
                        );


                    const matchesSemester =
                        selectedSemester === "ALL" ||
                    (rowSemester || 'MISSING') === selectedSemester;


                    const matchesYear =
                        selectedYear === "ALL" ||
                        rowYear === selectedYear;


                    return (
                        matchesSearch &&
                        matchesSemester &&
                        matchesYear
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
        )
        {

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
                    function ()
                    {

                        currentSubjectPage =
                            page;

                        renderSubjects();

                    }
                );

            }


            return button;

        }


        // =================================================
        // PAGE BUTTON
        // =================================================

        function addPageButton(
            container,
            page,
            label = page,
            active = false
        )
        {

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

        function addPageEllipsis(
            container
        )
        {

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
        // PAGINATION RENDER
        // =================================================

        function renderPagination(
            totalRows,
            totalPages,
            startIndex,
            endIndex
        )
        {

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
                " subjects";


            if (totalPages <= 1) {
                return;
            }


            // PREVIOUS

            pagination.appendChild(
                createPageButton(
                    "‹",
                    currentSubjectPage - 1,
                    currentSubjectPage === 1,
                    false,
                    "Previous"
                )
            );


            // PAGE NUMBERS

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
                        page === currentSubjectPage
                    );

                }

            } else {

                addPageButton(
                    pagination,
                    1,
                    1,
                    currentSubjectPage === 1
                );


                if (
                    currentSubjectPage > 4
                ) {

                    addPageEllipsis(
                        pagination
                    );

                }


                const startPage =
                    Math.max(
                        2,
                        currentSubjectPage - 1
                    );


                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentSubjectPage + 1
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
                        page === currentSubjectPage
                    );

                }


                if (
                    currentSubjectPage <
                    totalPages - 3
                ) {

                    addPageEllipsis(
                        pagination
                    );

                }


                addPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentSubjectPage === totalPages
                );

            }


            // NEXT

            pagination.appendChild(
                createPageButton(
                    "›",
                    currentSubjectPage + 1,
                    currentSubjectPage === totalPages,
                    false,
                    "Next"
                )
            );

        }


        // =================================================
        // RENDER SUBJECTS
        // =================================================

        function renderSubjects()
        {

            const allRows =
                getSubjectRows();


            const filteredRows =
                getFilteredSubjectRows();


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
                currentSubjectPage >
                totalPages
            ) {

                currentSubjectPage =
                    totalPages;

            }


            const startIndex =
                (
                    currentSubjectPage - 1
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
                function (row)
                {

                    row.style.display =
                        "none";

                }
            );


            visibleRows.forEach(
                function (row)
                {

                    row.style.display =
                        "";

                }
            );


            const noSubjectsRow =
                document.getElementById(
                    "noSubjectsRow"
                );


            if (noSubjectsRow) {

                noSubjectsRow.style.display =
                    "none";

            }


            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            } else {

                emptyState.style.display =
                    "none";

            }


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
            function ()
            {

                currentSubjectPage =
                    1;

                renderSubjects();

            }
        );


        // =================================================
        // SEMESTER
        // =================================================

        semesterFilter.addEventListener(
            "change",
            function ()
            {

                currentSubjectPage =
                    1;

                renderSubjects();

            }
        );


        // =================================================
        // ACADEMIC LEVEL
        // =================================================

        yearFilter.addEventListener(
            "change",
            function ()
            {

                currentSubjectPage =
                    1;

                renderSubjects();

            }
        );


        // =================================================
        // REMOVE MODAL
        // =================================================

        const removeModal =
            document.getElementById(
                "removeSubjectModalOverlay"
            );


        const removeSubjectName =
            document.getElementById(
                "removeSubjectName"
            );


        const closeRemoveButton =
            document.getElementById(
                "closeRemoveSubjectModal"
            );


        const cancelRemoveButton =
            document.getElementById(
                "cancelRemoveSubjectModal"
            );


        const confirmRemoveButton =
            document.getElementById(
                "confirmRemoveSubjectBtn"
            );


        // =================================================
        // OPEN MODAL
        // =================================================

        document
            .querySelectorAll(
                ".remove-subject-btn"
            )
            .forEach(
                function (button)
                {

                    button.addEventListener(
                        "click",
                        function ()
                        {

                            subjectToRemoveForm =
                                this.closest(
                                    ".remove-subject-form"
                                );


                            const code =
                                this.dataset.subjectCode ||
                                "—";


                            const name =
                                this.dataset.subjectName ||
                                "Unnamed Subject";


                            removeSubjectName.textContent =
                                code +
                                " - " +
                                name;


                            removeModal.classList.add(
                                "show"
                            );


                            document.body.style.overflow =
                                "hidden";

                        }
                    );

                }
            );


        // =================================================
        // CLOSE MODAL
        // =================================================

        function closeRemoveModal()
        {

            removeModal.classList.remove(
                "show"
            );


            document.body.style.overflow =
                "";


            subjectToRemoveForm =
                null;

        }


        closeRemoveButton.addEventListener(
            "click",
            closeRemoveModal
        );


        cancelRemoveButton.addEventListener(
            "click",
            closeRemoveModal
        );


        // =================================================
        // CLICK OUTSIDE MODAL
        // =================================================

        removeModal.addEventListener(
            "click",
            function (event)
            {

                if (
                    event.target ===
                    removeModal
                ) {

                    closeRemoveModal();

                }

            }
        );


        // =================================================
        // CONFIRM REMOVE
        // =================================================

        confirmRemoveButton.addEventListener(
            "click",
            function ()
            {

                if (!subjectToRemoveForm) {
                    return;
                }


                subjectToRemoveForm.submit();

            }
        );


        // =================================================
        // ESC KEY
        // =================================================

        document.addEventListener(
            "keydown",
            function (event)
            {

                if (
                    event.key === "Escape" &&
                    removeModal.classList.contains(
                        "show"
                    )
                ) {

                    closeRemoveModal();

                }

            }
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
                function ()
                {

                    closeToast();

                },
                4000
            );

        }


        // =================================================
        // INITIAL RENDER
        // =================================================

        renderSubjects();

    }
);

</script>


</body>

</html>
