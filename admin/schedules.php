<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';

if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role = $_SESSION['role'] ?? '';

switch ($role) {
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}

$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';

$message = '';
$messageType = '';

if (isset($_SESSION['schedule_flash_message'])) {
    $message = $_SESSION['schedule_flash_message']['message'] ?? '';
    $messageType = $_SESSION['schedule_flash_message']['type'] ?? 'success';

    unset($_SESSION['schedule_flash_message']);
}

/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

function setScheduleFlash(
    string $message,
    string $type = 'success'
): void {
    $_SESSION['schedule_flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

/*
|--------------------------------------------------------------------------
| SCHEDULE HISTORY
|--------------------------------------------------------------------------
*/

function getScheduleHistorySnapshot(
    PDO $pdo,
    int $scheduleId
): ?array {

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.academic_year_id,
            s.semester_id,
            s.section_id,
            s.subject_id,
            s.instructor_id,
            s.room_id,
            s.time_slot_id,
            s.status,
            s.created_by,
            s.created_at,
            s.updated_at,

            ay.academic_year,

            sem.semester_name,

            sec.section_name,
            sec.section_code,

            sub.subject_code,
            sub.subject_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name != ''
                    THEN CONCAT(LEFT(i.middle_name, 1), '. ')
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,
            r.room_name,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedules s

        LEFT JOIN academic_years ay
            ON ay.id = s.academic_year_id

        LEFT JOIN semesters sem
            ON sem.id = s.semester_id

        LEFT JOIN sections sec
            ON sec.id = s.section_id

        LEFT JOIN subjects sub
            ON sub.id = s.subject_id

        LEFT JOIN instructors i
            ON i.id = s.instructor_id

        LEFT JOIN rooms r
            ON r.id = s.room_id

        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id

        WHERE s.id = ?

        LIMIT 1
    ");

    $stmt->execute([$scheduleId]);

    $snapshot = $stmt->fetch(PDO::FETCH_ASSOC);

    return $snapshot ?: null;
}

function insertScheduleHistory(
    PDO $pdo,
    int $scheduleId,
    string $action,
    int $changedBy,
    ?array $oldData,
    ?array $newData
): void {

    $stmt = $pdo->prepare("
        INSERT INTO schedule_history (
            schedule_id,
            action,
            changed_by,
            old_data,
            new_data
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $oldJson = $oldData !== null
        ? json_encode(
            $oldData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        )
        : null;

    $newJson = $newData !== null
        ? json_encode(
            $newData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        )
        : null;

    if ($oldData !== null && $oldJson === false) {
        throw new Exception(
            'Unable to record previous schedule data.'
        );
    }

    if ($newData !== null && $newJson === false) {
        throw new Exception(
            'Unable to record new schedule data.'
        );
    }

    $stmt->execute([
        $scheduleId,
        $action,
        $changedBy,
        $oldJson,
        $newJson
    ]);
}

/*
|--------------------------------------------------------------------------
| POST ACTIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*
        |--------------------------------------------------------------------------
        | ADD / EDIT
        |--------------------------------------------------------------------------
        */

        if ($action === 'add' || $action === 'edit') {

            $id = intval($_POST['id'] ?? 0);

            $academicYearId = intval(
                $_POST['academic_year_id'] ?? 0
            );

            $semesterId = intval(
                $_POST['semester_id'] ?? 0
            );

            $sectionId = intval(
                $_POST['section_id'] ?? 0
            );

            $subjectId = intval(
                $_POST['subject_id'] ?? 0
            );

            $instructorId = intval(
                $_POST['instructor_id'] ?? 0
            );

            $roomId = intval(
                $_POST['room_id'] ?? 0
            );

            $timeSlotId = intval(
                $_POST['time_slot_id'] ?? 0
            );

            // New or revised entries return to draft; only the workflow page may approve or publish.
            $status = 'DRAFT';

            if (
                !$academicYearId ||
                !$semesterId ||
                !$sectionId ||
                !$subjectId ||
                !$instructorId ||
                !$roomId ||
                !$timeSlotId
            ) {
                throw new Exception(
                    'Please complete all required schedule fields.'
                );
            }

            if ($action === 'edit' && $id <= 0) {
                throw new Exception('Invalid schedule.');
            }

            /*
            |--------------------------------------------------------------------------
            | VALIDATE SECTION
            |--------------------------------------------------------------------------
            */

            $sectionStmt = $pdo->prepare("
                SELECT
                    id,
                    program_id,
                    year_level_id,
                    section_name,
                    section_code
                FROM sections
                WHERE id = ?
                LIMIT 1
            ");

            $sectionStmt->execute([$sectionId]);

            $selectedSection = $sectionStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$selectedSection) {
                throw new Exception(
                    'Invalid section selected.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | VALIDATE SUBJECT
            |--------------------------------------------------------------------------
            */

            $mappingType = 'none';

            try {

                $tableStmt = databaseTableProbe($pdo, 'section_subjects');

                if ($tableStmt->fetchColumn()) {
                    $mappingType = 'section';
                }

            } catch (PDOException $e) {
                $mappingType = 'none';
            }

            if ($mappingType === 'none') {

                try {

                    $tableStmt = databaseTableProbe($pdo, 'program_subjects');

                    if ($tableStmt->fetchColumn()) {
                        $mappingType = 'program';
                    }

                } catch (PDOException $e) {
                    $mappingType = 'none';
                }
            }

            if ($mappingType === 'section') {

                $subjectCheck = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM section_subjects ss
                    INNER JOIN subjects sub
                        ON sub.id = ss.subject_id
                    WHERE ss.section_id = ?
                      AND ss.subject_id = ?
                      AND sub.status = 'ACTIVE'
                ");

                $subjectCheck->execute([
                    $sectionId,
                    $subjectId
                ]);

                if ((int)$subjectCheck->fetchColumn() === 0) {

                    throw new Exception(
                        'The selected subject is not assigned to this section.'
                    );
                }

            } elseif ($mappingType === 'program') {

                $subjectCheck = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM program_subjects ps
                    INNER JOIN subjects sub
                        ON sub.id = ps.subject_id
                    WHERE ps.program_id = ?
                      AND ps.subject_id = ?
                      AND sub.status = 'ACTIVE'
                ");

                $subjectCheck->execute([
                    $selectedSection['program_id'],
                    $subjectId
                ]);

                if ((int)$subjectCheck->fetchColumn() === 0) {

                    throw new Exception(
                        'The selected subject is not assigned to this section\'s program.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | EXISTING SCHEDULE
            |--------------------------------------------------------------------------
            */

            // Serialize the final read/check/write so two admins cannot both
            // save a room or instructor that appeared free to each of them.
            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }

            $existingSchedule = null;

            if ($action === 'edit') {

                $existingSchedule =
                    getScheduleHistorySnapshot(
                        $pdo,
                        $id
                    );

                if (!$existingSchedule) {
                    throw new Exception(
                        'Schedule not found.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | TIME SLOT
            |--------------------------------------------------------------------------
            */

            $timeSlotStmt = $pdo->prepare("
                SELECT
                    id,
                    day_of_week,
                    start_time,
                    end_time
                FROM time_slots
                WHERE id = ?
                LIMIT 1
            ");

            $timeSlotStmt->execute([
                $timeSlotId
            ]);

            $slotData = $timeSlotStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$slotData) {
                throw new Exception(
                    'Invalid time slot.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | PROPOSED SCHEDULE
            |--------------------------------------------------------------------------
            */

            $proposed = [
                'id' => $id,
                'academic_year_id' => $academicYearId,
                'semester_id' => $semesterId,
                'section_id' => $sectionId,
                'subject_id' => $subjectId,
                'instructor_id' => $instructorId,
                'room_id' => $roomId,
                'time_slot_id' => $timeSlotId,
                'status' => $status,
                'day_of_week' => $slotData['day_of_week'],
                'start_time' => $slotData['start_time'],
                'end_time' => $slotData['end_time']
            ];

            /*
            |--------------------------------------------------------------------------
            | CONFLICT CHECK
            |--------------------------------------------------------------------------
            */

            $conflicts =
                getConflictsForProposedSchedule(
                    $pdo,
                    $proposed,
                    $id
                );

            if (!empty($conflicts)) {

                throw new Exception(
                    buildScheduleConflictMessage(
                        $conflicts
                    )
                );
            }

            /*
            |--------------------------------------------------------------------------
            | DUPLICATE CHECK
            |--------------------------------------------------------------------------
            */

            $duplicate =
                findDuplicateSchedule(
                    $pdo,
                    $academicYearId,
                    $semesterId,
                    $sectionId,
                    $subjectId,
                    $instructorId,
                    $roomId,
                    $timeSlotId,
                    $id
                );

            if ($duplicate) {

                $duplicateSubject = trim(
                    ($duplicate['subject_code'] ?? '') .
                    (
                        !empty($duplicate['subject_name'])
                            ? ' - ' . $duplicate['subject_name']
                            : ''
                    )
                );

                $duplicateDay =
                    scheduleConflictFormatDay(
                        $duplicate['day_of_week'] ?? ''
                    );

                $duplicateStart =
                    scheduleConflictFormatTime(
                        $duplicate['start_time'] ?? ''
                    );

                $duplicateEnd =
                    scheduleConflictFormatTime(
                        $duplicate['end_time'] ?? ''
                    );

                throw new Exception(
                    'Cannot save schedule: an identical schedule already exists' .
                    (
                        $duplicateSubject !== ''
                            ? ' for ' . $duplicateSubject
                            : ''
                    ) .
                    ' on ' .
                    $duplicateDay .
                    ' from ' .
                    $duplicateStart .
                    ' to ' .
                    $duplicateEnd .
                    '.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | SAVE
            |--------------------------------------------------------------------------
            */

            try {

                if ($action === 'add') {

                    $stmt = $pdo->prepare("
                        INSERT INTO schedules (
                            academic_year_id,
                            semester_id,
                            section_id,
                            subject_id,
                            instructor_id,
                            room_id,
                            time_slot_id,
                            status,
                            created_by
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $academicYearId,
                        $semesterId,
                        $sectionId,
                        $subjectId,
                        $instructorId,
                        $roomId,
                        $timeSlotId,
                        $status,
                        $_SESSION['user_id']
                    ]);

                    $savedScheduleId =
                        (int)$pdo->lastInsertId();

                    $newSchedule =
                        getScheduleHistorySnapshot(
                            $pdo,
                            $savedScheduleId
                        );

                    if (!$newSchedule) {

                        throw new Exception(
                            'Schedule was created but its history record could not be prepared.'
                        );
                    }

                    insertScheduleHistory(
                        $pdo,
                        $savedScheduleId,
                        'CREATED',
                        (int)$_SESSION['user_id'],
                        null,
                        $newSchedule
                    );

                    syncScheduleConflicts($pdo);

                    $pdo->commit();

                    setScheduleFlash(
                        'Schedule successfully added.',
                        'success'
                    );

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE schedules
                        SET
                            academic_year_id = ?,
                            semester_id = ?,
                            section_id = ?,
                            subject_id = ?,
                            instructor_id = ?,
                            room_id = ?,
                            time_slot_id = ?,
                            status = ?,
                            approved_by = NULL,
                            approved_at = NULL,
                            published_at = NULL
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $academicYearId,
                        $semesterId,
                        $sectionId,
                        $subjectId,
                        $instructorId,
                        $roomId,
                        $timeSlotId,
                        $status,
                        $id
                    ]);

                    $updatedSchedule =
                        getScheduleHistorySnapshot(
                            $pdo,
                            $id
                        );

                    if (!$updatedSchedule) {

                        throw new Exception(
                            'Schedule was updated but its history record could not be prepared.'
                        );
                    }

                    insertScheduleHistory(
                        $pdo,
                        $id,
                        'UPDATED',
                        (int)$_SESSION['user_id'],
                        $existingSchedule,
                        $updatedSchedule
                    );

                    syncScheduleConflicts($pdo);

                    $pdo->commit();

                    setScheduleFlash(
                        'Schedule successfully updated.',
                        'success'
                    );
                }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            redirect('admin/schedules');
        }

        /*
        |--------------------------------------------------------------------------
        | DELETE
        |--------------------------------------------------------------------------
        */

        if ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {
                throw new Exception(
                    'Invalid schedule.'
                );
            }

            $existing =
                loadScheduleForConflict(
                    $pdo,
                    $id
                );

            if (!$existing) {
                throw new Exception(
                    'Schedule not found.'
                );
            }

            $pdo->beginTransaction();

            try {

                $stmt = $pdo->prepare(
                    "DELETE FROM schedules WHERE id = ?"
                );

                $stmt->execute([$id]);

                deleteScheduleConflictRecords(
                    $pdo,
                    $id
                );

                syncScheduleConflicts($pdo);

                $pdo->commit();

                setScheduleFlash(
                    'Schedule successfully deleted.',
                    'success'
                );

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            redirect('admin/schedules');
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        setScheduleFlash(
            'Database error: ' . $e->getMessage(),
            'danger'
        );

        redirect('admin/schedules');

    } catch (Exception $e) {

        if ($pdo->inTransaction()) $pdo->rollBack();

        setScheduleFlash(
            $e->getMessage(),
            'danger'
        );

        redirect('admin/schedules');
    }
}

/*
|--------------------------------------------------------------------------
| LOAD ACADEMIC YEARS
|--------------------------------------------------------------------------
*/

$academicYears = adminPreparedQuery($pdo, "
    SELECT
        id,
        academic_year
    FROM academic_years
    ORDER BY academic_year DESC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| LOAD SEMESTERS
|--------------------------------------------------------------------------
*/

$semesters = adminPreparedQuery($pdo, "
    SELECT
        id,
        semester_name
    FROM semesters
    ORDER BY id
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| LOAD SECTIONS
|--------------------------------------------------------------------------
*/

$sections = adminPreparedQuery($pdo, "
    SELECT
        id,
        program_id,
        year_level_id,
        section_name,
        section_code
    FROM sections
    WHERE status = 'ACTIVE'
    ORDER BY section_code
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| LOAD ACTIVE SUBJECTS
|--------------------------------------------------------------------------
*/

$subjects = adminPreparedQuery($pdo, "
    SELECT
        id,
        subject_code,
        subject_name
    FROM subjects
    WHERE status = 'ACTIVE'
    ORDER BY subject_code
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| BUILD SECTION → SUBJECT MAP
|--------------------------------------------------------------------------
*/

$subjectsBySection = [];

$subjectMappingType = 'none';

/*
|--------------------------------------------------------------------------
| CHECK section_subjects
|--------------------------------------------------------------------------
*/

try {

    $tableStmt = databaseTableProbe($pdo, 'section_subjects');

    if ($tableStmt->fetchColumn()) {
        $subjectMappingType = 'section';
    }

} catch (PDOException $e) {
    $subjectMappingType = 'none';
}

/*
|--------------------------------------------------------------------------
| CHECK program_subjects
|--------------------------------------------------------------------------
*/

if ($subjectMappingType === 'none') {

    try {

        $tableStmt = databaseTableProbe($pdo, 'program_subjects');

        if ($tableStmt->fetchColumn()) {
            $subjectMappingType = 'program';
        }

    } catch (PDOException $e) {
        $subjectMappingType = 'none';
    }
}

/*
|--------------------------------------------------------------------------
| SECTION-BASED SUBJECTS
|--------------------------------------------------------------------------
*/

if ($subjectMappingType === 'section') {

    try {

        $stmt = adminPreparedQuery($pdo, "
            SELECT
                ss.section_id,
                sub.id,
                sub.subject_code,
                sub.subject_name
            FROM section_subjects ss
            INNER JOIN subjects sub
                ON sub.id = ss.subject_id
            WHERE sub.status = 'ACTIVE'
            ORDER BY
                ss.section_id,
                sub.subject_code
        ");

        $mappedSubjects =
            $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($mappedSubjects as $subject) {

            $sectionKey =
                (string)$subject['section_id'];

            if (!isset($subjectsBySection[$sectionKey])) {
                $subjectsBySection[$sectionKey] = [];
            }

            $subjectsBySection[$sectionKey][] = [
                'id' => (int)$subject['id'],
                'subject_code' => $subject['subject_code'],
                'subject_name' => $subject['subject_name']
            ];
        }

    } catch (PDOException $e) {

        $subjectMappingType = 'none';
        $subjectsBySection = [];
    }
}

/*
|--------------------------------------------------------------------------
| PROGRAM-BASED SUBJECTS
|--------------------------------------------------------------------------
*/

if ($subjectMappingType === 'program') {

    $subjectsByProgram = [];

    try {

        $stmt = adminPreparedQuery($pdo, "
            SELECT
                ps.program_id,
                sub.id,
                sub.subject_code,
                sub.subject_name
            FROM program_subjects ps
            INNER JOIN subjects sub
                ON sub.id = ps.subject_id
            WHERE sub.status = 'ACTIVE'
            ORDER BY
                ps.program_id,
                sub.subject_code
        ");

        $mappedSubjects =
            $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($mappedSubjects as $subject) {

            $programKey =
                (string)$subject['program_id'];

            if (!isset($subjectsByProgram[$programKey])) {
                $subjectsByProgram[$programKey] = [];
            }

            $subjectsByProgram[$programKey][] = [
                'id' => (int)$subject['id'],
                'subject_code' => $subject['subject_code'],
                'subject_name' => $subject['subject_name']
            ];
        }

        foreach ($sections as $section) {

            $sectionKey =
                (string)$section['id'];

            $programKey =
                (string)$section['program_id'];

            $subjectsBySection[$sectionKey] =
                $subjectsByProgram[$programKey] ?? [];
        }

    } catch (PDOException $e) {

        $subjectMappingType = 'none';
        $subjectsBySection = [];
    }
}

/*
|--------------------------------------------------------------------------
| FALLBACK
|--------------------------------------------------------------------------
*/

if ($subjectMappingType === 'none') {

    foreach ($sections as $section) {

        $sectionKey =
            (string)$section['id'];

        $subjectsBySection[$sectionKey] =
            array_map(
                function ($subject) {
                    return [
                        'id' => (int)$subject['id'],
                        'subject_code' => $subject['subject_code'],
                        'subject_name' => $subject['subject_name']
                    ];
                },
                $subjects
            );
    }
}

/*
|--------------------------------------------------------------------------
| INSTRUCTORS
|--------------------------------------------------------------------------
*/

$instructors = adminPreparedQuery($pdo, "
    SELECT
        id,
        first_name,
        middle_name,
        last_name
    FROM instructors
    WHERE status = 'ACTIVE'
    ORDER BY
        last_name,
        first_name
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| ROOMS
|--------------------------------------------------------------------------
*/

$rooms = adminPreparedQuery($pdo, "
    SELECT
        id,
        room_code,
        room_name
    FROM rooms
    WHERE status = 'AVAILABLE'
    ORDER BY room_code
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| TIME SLOTS
|--------------------------------------------------------------------------
*/

$timeSlots = adminPreparedQuery($pdo, "
    SELECT
        id,
        day_of_week,
        start_time,
        end_time
    FROM time_slots
    WHERE status = 'AVAILABLE'
    ORDER BY
        CASE day_of_week WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3 WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 WHEN 'SUNDAY' THEN 7 ELSE 8 END,
        start_time
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| LOAD SCHEDULES
|--------------------------------------------------------------------------
*/

$schedules = [];

try {

    $stmt = adminPreparedQuery($pdo, "
        SELECT
            s.id,
            s.academic_year_id,
            s.semester_id,
            s.section_id,
            s.subject_id,
            s.instructor_id,
            s.room_id,
            s.time_slot_id,
            s.status,
            s.created_at,
            s.updated_at,

            ay.academic_year,

            sem.semester_name,

            sec.section_name,
            sec.section_code,

            sub.subject_code,
            sub.subject_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name != ''
                    THEN CONCAT(
                        LEFT(i.middle_name, 1),
                        '. '
                    )
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,
            r.room_name,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedules s

        LEFT JOIN academic_years ay
            ON ay.id = s.academic_year_id

        LEFT JOIN semesters sem
            ON sem.id = s.semester_id

        LEFT JOIN sections sec
            ON sec.id = s.section_id

        LEFT JOIN subjects sub
            ON sub.id = s.subject_id

        LEFT JOIN instructors i
            ON i.id = s.instructor_id

        LEFT JOIN rooms r
            ON r.id = s.room_id

        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id

        ORDER BY s.id DESC
    ");

    $schedules =
        $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    $message =
        'Unable to load schedules: ' .
        $e->getMessage();

    $messageType = 'danger';
}

/*
|--------------------------------------------------------------------------
| STATISTICS
|--------------------------------------------------------------------------
*/

$totalSchedules = count($schedules);

$draftSchedules = 0;
$approvedSchedules = 0;
$publishedSchedules = 0;

foreach ($schedules as $schedule) {

    switch ($schedule['status']) {

        case 'DRAFT':
            $draftSchedules++;
            break;

        case 'APPROVED':
            $approvedSchedules++;
            break;

        case 'PUBLISHED':
            $publishedSchedules++;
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
    Class Schedules - PITA Smart Scheduler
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
    href="../assets/vendor/simple-datatables/style.css"
    rel="stylesheet"
>

<link
    href="../css/style.min.css"
    rel="stylesheet"
>

<style>

body {
    background:#f6f9ff;
}

.main {
    padding-top:90px;
}

.pagetitle h1 {
    font-weight:700;
    color:#012970;
}

.header {
    box-shadow:0 2px 12px rgba(1,41,112,.08);
}

.header .logo img {
    max-height:38px;
    margin-right:8px;
}

.header .logo span {
    font-size:18px;
    font-weight:700;
    color:#012970;
}

.sidebar {
    box-shadow:0 0 20px rgba(1,41,112,.05);
}

.sidebar-nav .nav-link {
    margin:5px 10px;
    border-radius:8px;
    font-weight:600;
}

.sidebar-nav .nav-link i {
    font-size:18px;
}

.schedule-card {
    border:0;
    border-radius:14px;
    box-shadow:0 4px 18px rgba(1,41,112,.06);
}

.schedule-card .card-body {
    padding:24px;
}

.schedule-toolbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    flex-wrap:wrap;
    margin-bottom:22px;
}

.schedule-toolbar-left {
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
}

.schedule-search {
    position:relative;
    min-width:280px;
}

.schedule-search i {
    position:absolute;
    left:13px;
    top:50%;
    transform:translateY(-50%);
    color:#899bbd;
}

.schedule-search input {
    padding-left:40px;
    height:42px;
    border-radius:8px;
    border:1px solid #dce4ef;
    font-size:13px;
}

.filter-select {
    height:42px;
    border-radius:8px;
    border:1px solid #dce4ef;
    font-size:13px;
    min-width:150px;
}

.btn-add-schedule {
    height:42px;
    border-radius:8px;
    padding:0 17px;
    font-size:13px;
    font-weight:600;
}

.schedule-table {
    margin-bottom:0;
}

.schedule-table thead th {
    background:#f8faff;
    color:#6c757d;
    font-size:11px;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.3px;
    border-bottom:1px solid #e5ebf3;
    padding:14px 12px;
    white-space:nowrap;
}

.schedule-table tbody td {
    padding:15px 12px;
    vertical-align:middle;
    border-bottom:1px solid #edf1f6;
    font-size:13px;
}

.schedule-table tbody tr:hover {
    background:#fafcff;
}

.subject-code {
    display:inline-flex;
    padding:5px 9px;
    border-radius:6px;
    background:#eaf2ff;
    color:#0d6efd;
    font-size:11px;
    font-weight:700;
}

.subject-name,
.section-name {
    font-weight:700;
    color:#012970;
}

.small-text {
    color:#6c757d;
    font-size:11px;
    margin-top:2px;
}

.time-text {
    font-weight:600;
    color:#012970;
    white-space:nowrap;
}

.status-badge {
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:5px 9px;
    border-radius:20px;
    font-size:11px;
    font-weight:700;
}

.status-dot {
    width:6px;
    height:6px;
    border-radius:50%;
    background:currentColor;
}

.status-badge.draft {
    background:#f1f3f5;
    color:#6c757d;
}

.status-badge.for_checking,
.status-badge.for_review {
    background:#fff3cd;
    color:#b58100;
}

.status-badge.approved {
    background:#e9f8f0;
    color:#198754;
}

.status-badge.published {
    background:#eaf2ff;
    color:#0d6efd;
}

.status-badge.rejected {
    background:#ffe9e9;
    color:#dc3545;
}

.schedule-actions {
    display:flex;
    gap:5px;
}

.schedule-action-btn {
    width:34px;
    height:34px;
    border:0;
    border-radius:7px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:#f4f7fb;
    color:#6c757d;
}

.schedule-action-btn.view:hover {
    background:#eaf2ff;
    color:#0d6efd;
}

.schedule-action-btn.edit:hover {
    background:#fff7df;
    color:#f6b900;
}

.schedule-action-btn.delete:hover {
    background:#ffe9e9;
    color:#dc3545;
}

.schedule-modal-overlay {
    position:fixed;
    inset:0;
    background:rgba(1,41,112,.35);
    backdrop-filter:blur(2px);
    z-index:2000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:20px;
}

.schedule-modal-overlay.show {
    display:flex;
}

.schedule-modal {
    width:100%;
    max-width:800px;
    max-height:90vh;
    overflow-y:auto;
    background:#fff;
    border-radius:14px;
    box-shadow:0 15px 50px rgba(1,41,112,.20);
}

.schedule-modal-header,
.schedule-modal-footer {
    padding:20px 24px;
    border-bottom:1px solid #edf1f6;
    display:flex;
    align-items:center;
    justify-content:space-between;
}

.schedule-modal-footer {
    border-top:1px solid #edf1f6;
    border-bottom:0;
    justify-content:flex-end;
    gap:8px;
}

.schedule-modal-body {
    padding:24px;
}

.schedule-modal-title {
    margin:0;
    color:#012970;
    font-size:18px;
    font-weight:700;
}

.schedule-modal-subtitle {
    margin:3px 0 0;
    color:#899bbd;
    font-size:11px;
}

.schedule-modal .form-label {
    margin-bottom:6px;
    color:#495057;
    font-size:12px;
    font-weight:600;
}

.schedule-modal .form-control,
.schedule-modal .form-select {
    min-height:42px;
    padding:10px 13px;
    border:1px solid #dce4ef;
    border-radius:8px;
    color:#212529;
    font-size:13px;
}

.schedule-modal .form-control:focus,
.schedule-modal .form-select:focus {
    border-color:#86b7fe;
    box-shadow:0 0 0 .2rem rgba(13,110,253,.10);
}

.schedule-modal .form-control::placeholder {
    color:#899bbd;
    font-size:13px;
}

.schedule-modal textarea.form-control {
    min-height:100px;
    resize:vertical;
}

.modal-close-btn {
    width:35px;
    height:35px;
    border:0;
    border-radius:7px;
    background:#f4f7fb;
    color:#6c757d;
}

.view-value {
    min-height:42px;
    padding:11px 13px;
    border:1px solid #dce4ef;
    border-radius:8px;
    background:#f8faff;
    color:#012970;
    font-size:13px;
    font-weight:600;
}

.toast-message {
    position:fixed;
    right:25px;
    bottom:25px;
    min-width:320px;
    max-width:450px;
    padding:16px 18px;
    border-radius:10px;
    display:flex;
    align-items:center;
    gap:12px;
    z-index:99999;
    box-shadow:0 8px 25px rgba(0,0,0,.18);
}

.toast-success {
    background:#fff;
    color:#198754;
    border-left:5px solid #198754;
}

.toast-error {
    background:#fff;
    color:#dc3545;
    border-left:5px solid #dc3545;
}

.subject-helper {
    margin-top:6px;
    font-size:11px;
    color:#899bbd;
}

.subject-helper strong {
    color:#0d6efd;
}

.schedule-modal .form-select:disabled {
    background-color:#f8faff;
    color:#899bbd;
    cursor:not-allowed;
}

@media(max-width:767px) {

    .main {
        padding-top:80px;
    }

    .schedule-toolbar-left {
        width:100%;
    }

    .schedule-search {
        width:100%;
        min-width:0;
    }

    .filter-select {
        flex:1;
    }

    .btn-add-schedule {
        width:100%;
    }

    .schedule-table-wrapper {
        overflow-x:auto;
    }

    .schedule-table {
        min-width:1100px;
    }
}

</style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>

<body>

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>

<div class="d-flex align-items-center justify-content-between">

<a
                href="/admin/dashboard"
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

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">

<div class="pagetitle">

<h1>
    Class Schedules
</h1>

<nav>

<ol class="breadcrumb">

<li class="breadcrumb-item">
                <a href="/admin/dashboard">
    Home
</a>
</li>

<li class="breadcrumb-item">
    Scheduling
</li>

<li class="breadcrumb-item active">
                <a href="/admin/schedules">
    Class Schedules
</a>
</li>

</ol>

</nav>

</div>

<?php if ($message !== ''): ?>

<div
    id="toastMessage"
    class="toast-message <?= $messageType === 'success'
        ? 'toast-success'
        : 'toast-error' ?>"
>

<strong>
    <?= $messageType === 'success' ? '✓' : '!' ?>
</strong>

<span>
    <?= htmlspecialchars($message) ?>
</span>

<button
type="button"
class="btn-close"
onclick="closeToast()"

> </button>

</div>

<?php endif; ?>

<section class="section">

<div class="row">

<div class="col-lg-3 col-md-6">

<div class="card schedule-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#eaf2ff;color:#0d6efd;"
>

<i class="bi bi-calendar3"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Total Schedules
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#012970;"
>
    <?= $totalSchedules ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card schedule-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#f1f3f5;color:#6c757d;"
>

<i class="bi bi-pencil-square"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Draft
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#012970;"
>
    <?= $draftSchedules ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card schedule-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#e9f8f0;color:#198754;"
>

<i class="bi bi-check-circle"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Approved
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#198754;"
>
    <?= $approvedSchedules ?>
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6">

<div class="card schedule-card">

<div class="card-body d-flex align-items-center">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:45px;height:45px;background:#eaf2ff;color:#0d6efd;"
>

<i class="bi bi-broadcast"></i>

</div>

<div class="ms-3">

<div
    class="text-muted"
    style="font-size:12px;"
>
    Published
</div>

<div
    class="fw-bold"
    style="font-size:22px;color:#0d6efd;"
>
    <?= $publishedSchedules ?>
</div>

</div>

</div>

</div>

</div>

</div>

</section>

<section class="section">

<div class="card schedule-card">

<div class="card-body">

<div class="schedule-toolbar">

<div class="schedule-toolbar-left">

<div class="schedule-search">

<i class="bi bi-search"></i>

<input
type="text"
id="scheduleSearch"
class="form-control"
placeholder="Search schedules..."

>

</div>

<select
id="statusFilter"
class="form-select filter-select"

>

<option value="ALL">
    All Status
</option>

<option value="DRAFT" selected>
    Draft · approval required
</option>

</select>

</div>

<button
type="button"
class="btn btn-primary btn-add-schedule"
onclick="openAddSchedule()"

>

<i class="bi bi-plus-lg me-1"></i>

Add Schedule

</button>

</div>

<div class="schedule-table-wrapper">

<table class="table schedule-table">

<thead>

<tr>

<th>Subject</th>
<th>Section</th>
<th>Instructor</th>
<th>Room</th>
<th>Day / Time</th>
<th>Academic Year</th>
<th>Semester</th>
<th>Status</th>
<th>Actions</th>

</tr>

</thead>

<tbody id="scheduleTableBody">

<?php foreach ($schedules as $schedule): ?>

<?php

$search = strtolower(
    implode(' ', [
        $schedule['subject_code'] ?? '',
        $schedule['subject_name'] ?? '',
        $schedule['section_code'] ?? '',
        $schedule['section_name'] ?? '',
        $schedule['instructor_name'] ?? '',
        $schedule['room_code'] ?? '',
        $schedule['room_name'] ?? '',
        $schedule['day_of_week'] ?? '',
        $schedule['academic_year'] ?? '',
        $schedule['semester_name'] ?? '',
        $schedule['status'] ?? ''
    ])
);

$statusClass = strtolower(
    $schedule['status']
);

$statusText = ucwords(
    strtolower(
        str_replace(
            '_',
            ' ',
            $schedule['status']
        )
    )
);

?>

<tr
    data-status="<?= htmlspecialchars($schedule['status']) ?>"
    data-search="<?= htmlspecialchars($search) ?>"
>

<td>

<span class="subject-code">
    <?= htmlspecialchars($schedule['subject_code']) ?>
</span>

<div class="subject-name">
    <?= htmlspecialchars($schedule['subject_name']) ?>
</div>

</td>

<td>

<div class="section-name">
    <?= htmlspecialchars($schedule['section_code']) ?>
</div>

<div class="small-text">
    <?= htmlspecialchars($schedule['section_name']) ?>
</div>

</td>

<td>
    <?= htmlspecialchars($schedule['instructor_name']) ?>
</td>

<td>

<strong>
    <?= htmlspecialchars($schedule['room_code']) ?>
</strong>

<div class="small-text">
    <?= htmlspecialchars($schedule['room_name']) ?>
</div>

</td>

<td>

<div class="time-text">
    <?= htmlspecialchars($schedule['day_of_week']) ?>
</div>

<div class="small-text">

<?= date(
    'g:i A',
    strtotime($schedule['start_time'])
) ?>



<?= date(
    'g:i A',
    strtotime($schedule['end_time'])
) ?>

</div>

</td>

<td>
    <?= htmlspecialchars($schedule['academic_year']) ?>
</td>

<td>
    <?= htmlspecialchars($schedule['semester_name']) ?>
</td>

<td>

<span
class="status-badge <?= htmlspecialchars($statusClass) ?>"

>

<span class="status-dot"></span>

<?= htmlspecialchars($statusText) ?>

</span>

</td>

<td>

<div class="schedule-actions">

<button
type="button"
class="schedule-action-btn view"
title="View"
onclick='viewSchedule(<?= json_encode(
     $schedule,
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
class="schedule-action-btn edit"
title="Edit"
onclick='editSchedule(<?= json_encode(
     $schedule,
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
class="schedule-action-btn delete"
title="Delete"
onclick="deleteSchedule(<?= intval($schedule['id']) ?>)"

>

<i class="bi bi-trash"></i>

</button>

</div>

</td>

</tr>

<?php endforeach; ?>

<?php if (empty($schedules)): ?>

<tr>

<td
    colspan="9"
    class="text-center text-muted py-5"
>

<i class="bi bi-calendar-x fs-2 d-block mb-2"></i>

No schedules have been added yet.

</td>

</tr>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

</section>

</main>

<!-- =====================================================
     ADD / EDIT SCHEDULE MODAL
===================================================== -->

<div
    id="scheduleModalOverlay"
    class="schedule-modal-overlay"
>

<div class="schedule-modal">

<div class="schedule-modal-header">

<div>

<h5
    id="scheduleModalTitle"
    class="schedule-modal-title"
>
    Add Schedule
</h5>

<p class="schedule-modal-subtitle">
    Configure a class schedule and prevent scheduling conflicts.
</p>

</div>

<button
type="button"
class="modal-close-btn"
onclick="closeScheduleModal()"

>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="schedule-modal-body">

<form
    method="POST"
    id="scheduleForm"
>

<input
type="hidden"
name="action"
id="formAction"
value="add"

>

<input
type="hidden"
name="id"
id="scheduleId"

>

<div class="row g-3">

<div class="col-md-6">

<label class="form-label">
    Academic Year
</label>

<select
name="academic_year_id"
id="academicYearId"
class="form-select"
required

>

<option value="">
    Select Academic Year
</option>

<?php foreach ($academicYears as $year): ?>

<option value="<?= $year['id'] ?>">

<?= htmlspecialchars(
    $year['academic_year']
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<div class="col-md-6">

<label class="form-label">
    Semester
</label>

<select
name="semester_id"
id="semesterId"
class="form-select"
required

>

<option value="">
    Select Semester
</option>

<?php foreach ($semesters as $semester): ?>

<option value="<?= $semester['id'] ?>">

<?= htmlspecialchars(
    $semester['semester_name']
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<!-- =====================================================
     SECTION
===================================================== -->

<div class="col-md-6">

<label class="form-label">
    Section
</label>

<select
name="section_id"
id="sectionId"
class="form-select"
required

>

<option value="">
    Select Section
</option>

<?php foreach ($sections as $section): ?>

<option value="<?= $section['id'] ?>">
    <?= htmlspecialchars($section['section_code']) ?>
</option>

<?php endforeach; ?>

</select>

</div>

<!-- =====================================================
     SUBJECT
===================================================== -->

<div class="col-md-6">

<label class="form-label">
    Subject
</label>

<select
name="subject_id"
id="subjectId"
class="form-select"
required
disabled

>

<option value="">
    Select Section First
</option>

</select>

<div
    id="subjectHelper"
    class="subject-helper"
>
    Select a section to display its subjects.
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Instructor
</label>

<select
name="instructor_id"
id="instructorId"
class="form-select"
required

>

<option value="">
    Select Instructor
</option>

<?php foreach ($instructors as $instructor): ?>

<option value="<?= $instructor['id'] ?>">

<?= htmlspecialchars(
    $instructor['last_name'] . ', ' .
    $instructor['first_name'] .
    (
        !empty($instructor['middle_name'])
            ? ' ' .
              strtoupper(
                  substr(
                      $instructor['middle_name'],
                      0,
                      1
                  )
              ) .
              '.'
            : ''
    )
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<div class="col-md-6">

<label class="form-label">
    Room
</label>

<select
name="room_id"
id="roomId"
class="form-select"
required

>

<option value="">
    Select Room
</option>

<?php foreach ($rooms as $room): ?>

<option value="<?= $room['id'] ?>">

<?= htmlspecialchars(
    $room['room_code']
) ?>

-

<?= htmlspecialchars(
    $room['room_name']
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<div class="col-md-8">

<label class="form-label">
    Time Slot
</label>

<select
name="time_slot_id"
id="timeSlotId"
class="form-select"
required

>

<option value="">
    Select Time Slot
</option>

<?php foreach ($timeSlots as $slot): ?>

<option value="<?= $slot['id'] ?>">

<?= htmlspecialchars(
    $slot['day_of_week']
) ?>

:

<?= date(
    'g:i A',
    strtotime($slot['start_time'])
) ?>

-

<?= date(
    'g:i A',
    strtotime($slot['end_time'])
) ?>

</option>

<?php endforeach; ?>

</select>

</div>

<div class="col-md-4">

<label class="form-label">
    Status
</label>

<select
name="status"
id="scheduleStatus"
class="form-select"

>

<option value="DRAFT">
    Draft
</option>

<option value="FOR_CHECKING">
    For Checking
</option>

<option value="FOR_REVIEW">
    For Review
</option>

<option value="APPROVED">
    Approved
</option>

<option value="PUBLISHED">
    Published
</option>

<option value="REJECTED">
    Rejected
</option>

</select>

</div>

</div>

</form>

</div>

<div class="schedule-modal-footer">

<button
type="button"
class="btn btn-light"
onclick="closeScheduleModal()"

>


Cancel


</button>

<button
type="submit"
form="scheduleForm"
class="btn btn-primary"

>

<i class="bi bi-check-lg me-1"></i>

Save Schedule

</button>

</div>

</div>

</div>

<!-- =====================================================
     VIEW SCHEDULE MODAL
===================================================== -->

<div
    id="viewScheduleOverlay"
    class="schedule-modal-overlay"
>

<div class="schedule-modal">

<div class="schedule-modal-header">

<div>

<h5 class="schedule-modal-title">
    Schedule Information
</h5>

<p class="schedule-modal-subtitle">
    View complete class schedule details.
</p>

</div>

<button
type="button"
class="modal-close-btn"
onclick="closeViewSchedule()"

>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="schedule-modal-body">

<div class="row g-3">

<?php

$viewFields = [
    'viewSubject' => 'Subject',
    'viewSection' => 'Section',
    'viewInstructor' => 'Instructor',
    'viewRoom' => 'Room',
    'viewTime' => 'Day / Time',
    'viewAcademicYear' => 'Academic Year',
    'viewSemester' => 'Semester',
    'viewStatus' => 'Status'
];

?>

<?php foreach ($viewFields as $id => $label): ?>

<div class="col-md-6">

<label class="form-label">
    <?= $label ?>
</label>

<div
    class="view-value"
    id="<?= $id ?>"
>
    —
</div>

</div>

<?php endforeach; ?>

</div>

</div>

<div class="schedule-modal-footer">

<button
type="button"
class="btn btn-light"
onclick="closeViewSchedule()"

>

```
Close
```

</button>

</div>

</div>

</div>

<!-- =====================================================
     DELETE MODAL
===================================================== -->

<div
    id="deleteScheduleOverlay"
    class="schedule-modal-overlay"
>

<div
    class="schedule-modal"
    style="max-width:500px;"
>

<div class="schedule-modal-header">

<div>

<h5 class="schedule-modal-title">
    Delete Schedule
</h5>

<p class="schedule-modal-subtitle">
    Confirm schedule deletion.
</p>

</div>

<button
type="button"
class="modal-close-btn"
onclick="closeDeleteSchedule()"

>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="schedule-modal-body">

<div class="d-flex gap-3">

<div
    class="rounded-circle d-flex align-items-center justify-content-center"
    style="width:50px;height:50px;min-width:50px;background:#ffe9e9;color:#dc3545;"
>

<i class="bi bi-exclamation-triangle"></i>

</div>

<div>

<h5
    style="color:#012970;font-size:16px;font-weight:700;"
>
    Delete this schedule?
</h5>

<p
    class="text-muted"
    style="font-size:13px;"
>
    This schedule will be permanently removed from the schedule list.
</p>

<div
    id="deleteScheduleName"
    style="font-weight:700;color:#012970;"
>
    —
</div>

</div>

</div>

</div>

<div class="schedule-modal-footer">

<button
type="button"
class="btn btn-light"
onclick="closeDeleteSchedule()"

>


Cancel


</button>

<button
type="button"
class="btn btn-danger"
onclick="confirmDeleteSchedule()"

>

<i class="bi bi-trash me-1"></i>

Delete

</button>

</div>

</div>

</div>

<footer id="footer" class="footer">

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

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../js/main.min.js?v=2"></script>

<script>

/*
|--------------------------------------------------------------------------
| SECTION → SUBJECT DATA
|--------------------------------------------------------------------------
*/

const subjectsBySection =
    <?= json_encode(
        $subjectsBySection,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>;

/*
|--------------------------------------------------------------------------
| GLOBALS
|--------------------------------------------------------------------------
*/

let scheduleToDelete = 0;

/*
|--------------------------------------------------------------------------
| TOAST
|--------------------------------------------------------------------------
*/

function closeToast()
{
    const toast =
        document.getElementById('toastMessage');

    if (toast) {
        toast.remove();
    }
}

/*
|--------------------------------------------------------------------------
| LOAD SUBJECTS FOR SECTION
|--------------------------------------------------------------------------
*/

function loadSubjectsForSection(
    sectionId,
    selectedSubjectId = ''
)
{
    const subjectSelect =
        document.getElementById('subjectId');

    const subjectHelper =
        document.getElementById('subjectHelper');

    if (!subjectSelect) {
        return;
    }

    subjectSelect.innerHTML = '';

    /*
    |--------------------------------------------------------------------------
    | NO SECTION
    |--------------------------------------------------------------------------
    */

    if (!sectionId) {

        subjectSelect.disabled = true;

        const option =
            document.createElement('option');

        option.value = '';
        option.textContent = 'Select Section First';

        subjectSelect.appendChild(option);

        if (subjectHelper) {
            subjectHelper.textContent =
                'Select a section to display its subjects.';
        }

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | GET SUBJECTS
    |--------------------------------------------------------------------------
    */

    const subjects =
        subjectsBySection[String(sectionId)] || [];

    /*
    |--------------------------------------------------------------------------
    | NO SUBJECTS
    |--------------------------------------------------------------------------
    */

    if (!subjects.length) {

        subjectSelect.disabled = true;

        const option =
            document.createElement('option');

        option.value = '';
        option.textContent =
            'No subjects assigned to this section';

        subjectSelect.appendChild(option);

        if (subjectHelper) {
            subjectHelper.textContent =
                'No active subjects are currently assigned to this section.';
        }

        return;
    }

    /*
    |--------------------------------------------------------------------------
    | ENABLE SUBJECT DROPDOWN
    |--------------------------------------------------------------------------
    */

    subjectSelect.disabled = false;

    const defaultOption =
        document.createElement('option');

    defaultOption.value = '';
    defaultOption.textContent = 'Select Subject';

    subjectSelect.appendChild(defaultOption);

    /*
    |--------------------------------------------------------------------------
    | ADD SUBJECTS
    |--------------------------------------------------------------------------
    */

    subjects.forEach(function(subject) {

        const option =
            document.createElement('option');

        option.value = subject.id;

        option.textContent =
            subject.subject_code +
            ' - ' +
            subject.subject_name;

        subjectSelect.appendChild(option);
    });

    /*
    |--------------------------------------------------------------------------
    | EDIT MODE — SELECT EXISTING SUBJECT
    |--------------------------------------------------------------------------
    */

    if (
        selectedSubjectId !== '' &&
        selectedSubjectId !== null &&
        selectedSubjectId !== undefined
    ) {

        const selectedExists =
            Array.from(
                subjectSelect.options
            ).some(function(option) {

                return String(option.value) ===
                    String(selectedSubjectId);
            });

        if (selectedExists) {

            subjectSelect.value =
                String(selectedSubjectId);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER
    |--------------------------------------------------------------------------
    */

    if (subjectHelper) {

        subjectHelper.innerHTML =
            '<strong>' +
            subjects.length +
            '</strong> subject' +
            (subjects.length === 1 ? '' : 's') +
            ' available for this section.';
    }
}

/*
|--------------------------------------------------------------------------
| ADD SCHEDULE
|--------------------------------------------------------------------------
*/

function openAddSchedule()
{
    const form =
        document.getElementById('scheduleForm');

    form.reset();

    document.getElementById('formAction').value =
        'add';

    document.getElementById('scheduleId').value =
        '';

    document.getElementById('scheduleStatus').value =
        'DRAFT';

    loadSubjectsForSection('');

    document.getElementById(
        'scheduleModalTitle'
    ).textContent = 'Add Schedule';

    document.getElementById(
        'scheduleModalOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

/*
|--------------------------------------------------------------------------
| EDIT SCHEDULE
|--------------------------------------------------------------------------
*/

function editSchedule(schedule)
{
    document.getElementById('formAction').value =
        'edit';

    document.getElementById('scheduleId').value =
        schedule.id;

    document.getElementById('academicYearId').value =
        schedule.academic_year_id;

    document.getElementById('semesterId').value =
        schedule.semester_id;

    document.getElementById('sectionId').value =
        schedule.section_id;

    /*
    |--------------------------------------------------------------------------
    | LOAD SUBJECTS FOR SELECTED SECTION
    |--------------------------------------------------------------------------
    */

    loadSubjectsForSection(
        schedule.section_id,
        schedule.subject_id
    );

    document.getElementById('instructorId').value =
        schedule.instructor_id;

    document.getElementById('roomId').value =
        schedule.room_id;

    document.getElementById('timeSlotId').value =
        schedule.time_slot_id;

    document.getElementById('scheduleStatus').value =
        schedule.status;

    document.getElementById(
        'scheduleModalTitle'
    ).textContent = 'Edit Schedule';

    document.getElementById(
        'scheduleModalOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

/*
|--------------------------------------------------------------------------
| CLOSE SCHEDULE MODAL
|--------------------------------------------------------------------------
*/

function closeScheduleModal()
{
    document.getElementById(
        'scheduleModalOverlay'
    ).classList.remove('show');

    document.body.style.overflow = '';
}

/*
|--------------------------------------------------------------------------
| VIEW SCHEDULE
|--------------------------------------------------------------------------
*/

function viewSchedule(schedule)
{
    document.getElementById('viewSubject').textContent =
        (schedule.subject_code || '') +
        ' - ' +
        (schedule.subject_name || '');

    document.getElementById('viewSection').textContent =
        (schedule.section_code || '') +
        ' - ' +
        (schedule.section_name || '');

    document.getElementById('viewInstructor').textContent =
        schedule.instructor_name || '—';

    document.getElementById('viewRoom').textContent =
        (schedule.room_code || '') +
        ' - ' +
        (schedule.room_name || '');

    document.getElementById('viewTime').textContent =
        (schedule.day_of_week || '') +
        ' | ' +
        formatTime(schedule.start_time) +
        ' - ' +
        formatTime(schedule.end_time);

    document.getElementById('viewAcademicYear').textContent =
        schedule.academic_year || '—';

    document.getElementById('viewSemester').textContent =
        schedule.semester_name || '—';

    document.getElementById('viewStatus').textContent =
        (schedule.status || '')
            .replaceAll('_', ' ');

    document.getElementById(
        'viewScheduleOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

/*
|--------------------------------------------------------------------------
| CLOSE VIEW
|--------------------------------------------------------------------------
*/

function closeViewSchedule()
{
    document.getElementById(
        'viewScheduleOverlay'
    ).classList.remove('show');

    document.body.style.overflow = '';
}

/*
|--------------------------------------------------------------------------
| DELETE
|--------------------------------------------------------------------------
*/

function deleteSchedule(id)
{
    scheduleToDelete = id;

    const row =
        document.querySelector(
            'button[onclick="deleteSchedule(' +
            id +
            ')"]'
        )?.closest('tr');

    if (row) {

        const subject =
            row
                .querySelector('.subject-name')
                ?.textContent
                .trim();

        const section =
            row
                .querySelector('.section-name')
                ?.textContent
                .trim();

        document.getElementById(
            'deleteScheduleName'
        ).textContent =
            (subject || 'Schedule') +
            (
                section
                    ? ' - ' + section
                    : ''
            );
    }

    document.getElementById(
        'deleteScheduleOverlay'
    ).classList.add('show');

    document.body.style.overflow = 'hidden';
}

/*
|--------------------------------------------------------------------------
| CLOSE DELETE
|--------------------------------------------------------------------------
*/

function closeDeleteSchedule()
{
    scheduleToDelete = 0;

    document.getElementById(
        'deleteScheduleOverlay'
    ).classList.remove('show');

    document.body.style.overflow = '';
}

/*
|--------------------------------------------------------------------------
| CONFIRM DELETE
|--------------------------------------------------------------------------
*/

function confirmDeleteSchedule()
{
    if (!scheduleToDelete) {
        return;
    }

    const form =
        document.createElement('form');

    form.method = 'POST';

    form.innerHTML = `
        <input
            type="hidden"
            name="action"
            value="delete"
        >

        <input
            type="hidden"
            name="id"
            value="${scheduleToDelete}"
        >
    `;

    document.body.appendChild(form);

    form.submit();
}

/*
|--------------------------------------------------------------------------
| FORMAT TIME
|--------------------------------------------------------------------------
*/

function formatTime(time)
{
    if (!time) {
        return '—';
    }

    const parts =
        time.split(':');

    let hour =
        parseInt(parts[0], 10);

    const minute =
        parts[1];

    const ampm =
        hour >= 12
            ? 'PM'
            : 'AM';

    hour =
        hour % 12 || 12;

    return (
        hour +
        ':' +
        minute +
        ' ' +
        ampm
    );
}

/*
|--------------------------------------------------------------------------
| DOM READY
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'DOMContentLoaded',
    function () {

        /*
        |--------------------------------------------------------------------------
        | SECTION CHANGE
        |--------------------------------------------------------------------------
        */

        const sectionSelect =
            document.getElementById('sectionId');

        if (sectionSelect) {

            sectionSelect.addEventListener(
                'change',
                function () {

                    loadSubjectsForSection(
                        this.value
                    );
                }
            );
        }

        /*
        |--------------------------------------------------------------------------
        | INITIAL SUBJECT STATE
        |--------------------------------------------------------------------------
        */

        loadSubjectsForSection('');

        /*
        |--------------------------------------------------------------------------
        | SEARCH / FILTER
        |--------------------------------------------------------------------------
        */

        const search =
            document.getElementById(
                'scheduleSearch'
            );

        const status =
            document.getElementById(
                'statusFilter'
            );

        const rows =
            document.querySelectorAll(
                '#scheduleTableBody tr'
            );

        function filterSchedules()
        {
            const keyword =
                search.value
                    .toLowerCase()
                    .trim();

            const selectedStatus =
                status.value;

            rows.forEach(
                function (row) {

                    const text =
                        row.dataset.search || '';

                    const rowStatus =
                        row.dataset.status || '';

                    const matchesSearch =
                        !keyword ||
                        text.includes(keyword);

                    const matchesStatus =
                        selectedStatus === 'ALL' ||
                        rowStatus === selectedStatus;

                    row.style.display =
                        matchesSearch &&
                        matchesStatus
                            ? ''
                            : 'none';
                }
            );
        }

        search.addEventListener(
            'input',
            filterSchedules
        );

        status.addEventListener(
            'change',
            filterSchedules
        );

        /*
        |--------------------------------------------------------------------------
        | AUTO CLOSE TOAST
        |--------------------------------------------------------------------------
        */

        const toast =
            document.getElementById(
                'toastMessage'
            );

        if (toast) {

            setTimeout(
                closeToast,
                4000
            );
        }

        /*
        |--------------------------------------------------------------------------
        | MODAL OVERLAYS
        |--------------------------------------------------------------------------
        */

        document
            .getElementById(
                'scheduleModalOverlay'
            )
            .addEventListener(
                'click',
                function (e) {

                    if (e.target === this) {
                        closeScheduleModal();
                    }
                }
            );

        document
            .getElementById(
                'viewScheduleOverlay'
            )
            .addEventListener(
                'click',
                function (e) {

                    if (e.target === this) {
                        closeViewSchedule();
                    }
                }
            );

        document
            .getElementById(
                'deleteScheduleOverlay'
            )
            .addEventListener(
                'click',
                function (e) {

                    if (e.target === this) {
                        closeDeleteSchedule();
                    }
                }
            );

        /*
        |--------------------------------------------------------------------------
        | ESCAPE KEY
        |--------------------------------------------------------------------------
        */

        document.addEventListener(
            'keydown',
            function (e) {

                if (e.key !== 'Escape') {
                    return;
                }

                closeScheduleModal();
                closeViewSchedule();
                closeDeleteSchedule();
            }
        );

    }
);

</script>

</body>

</html>
