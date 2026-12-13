<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Manila');

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role = $_SESSION['role'] ?? '';

$roleDisplay = match ($role) {
    'SUPER_ADMIN' => 'Super Administrator',
    'SCHEDULING_ADMIN' => 'Scheduling Administrator',
    'INSTRUCTOR' => 'Instructor',
    'STUDENT' => 'Student',
    default => 'User'
};

$message = '';
$messageType = 'success';

if (isset($_SESSION['enrollment_flash'])) {
    $message = $_SESSION['enrollment_flash']['message'] ?? '';
    $messageType = $_SESSION['enrollment_flash']['type'] ?? 'success';
    unset($_SESSION['enrollment_flash']);
}

function enrollmentFlash(string $message, string $type = 'success'): void
{
    $_SESSION['enrollment_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function enrollmentRedirect(): never
{
    $registrationId = (int)($_POST['registration_id'] ?? 0);

    header(
        'Location: subject-enrollment.php' .
        ($registrationId > 0 ? '?registration_id=' . $registrationId : '')
    );

    exit;
}

function h(mixed $value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function enrollmentTime(string|null $time): string
{
    if (!$time) {
        return '';
    }

    $timestamp = strtotime($time);

    return $timestamp !== false
        ? date('g:i A', $timestamp)
        : $time;
}

function enrollmentStudentName(array $registration): string
{
    return trim(
        ($registration['last_name'] ?? '') . ', ' .
        ($registration['first_name'] ?? '') . ' ' .
        ($registration['middle_name'] ?? '')
    );
}

/*
|--------------------------------------------------------------------------
| PROCESS SUBJECT ENROLLMENT
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!in_array(
            $role,
            ['SUPER_ADMIN', 'SCHEDULING_ADMIN'],
            true
        )) {
            throw new RuntimeException(
                'You are not authorized to manage subject enrollment.'
            );
        }

        $registrationId = filter_input(
            INPUT_POST,
            'registration_id',
            FILTER_VALIDATE_INT
        ) ?: 0;

        $enrollmentType = $_POST['enrollment_type'] ?? 'REGULAR';

        if (!in_array(
            $enrollmentType,
            ['REGULAR', 'IRREGULAR'],
            true
        )) {
            throw new RuntimeException('Invalid enrollment type.');
        }

        $subjectIds = $_POST['subjects'] ?? [];
        $scheduleIds = $_POST['schedules'] ?? [];

        if (!is_array($subjectIds) || !$subjectIds) {
            throw new RuntimeException(
                'Please select at least one subject.'
            );
        }

        if (!is_array($scheduleIds)) {
            $scheduleIds = [];
        }

        $subjectIds = array_values(array_unique(array_filter(
            array_map('intval', $subjectIds),
            static fn($id) => $id > 0
        )));

        if (!$subjectIds) {
            throw new RuntimeException(
                'No valid subjects were selected.'
            );
        }

        $pdo->beginTransaction();

        /*
        |--------------------------------------------------------------------------
        | LOAD REGISTRATION
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare(
            "SELECT
                r.id,
                r.student_id,
                r.academic_year_id,
                r.semester_id,
                r.program_id,
                r.year_level_id,
                r.section_id,
                r.status,
                s.status AS student_status,
                sem.semester_name
             FROM student_registrations r
             INNER JOIN students s
                ON s.id = r.student_id
             INNER JOIN semesters sem
                ON sem.id = r.semester_id
             WHERE r.id = ?
             LIMIT 1
             FOR UPDATE"
        );

        $stmt->execute([$registrationId]);
        $registration = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$registration) {
            throw new RuntimeException(
                'The selected registration was not found.'
            );
        }

        if ($registration['student_status'] !== 'ACTIVE') {
            throw new RuntimeException(
                'The student must be active before enrolling in subjects.'
            );
        }

        if (!in_array(
            $registration['status'],
            ['PENDING', 'ACTIVE'],
            true
        )) {
            throw new RuntimeException(
                'This registration is no longer available for subject enrollment.'
            );
        }

        $studentId = (int)$registration['student_id'];
        $programId = (int)$registration['program_id'];
        $yearLevelId = (int)$registration['year_level_id'];

        /*
        |--------------------------------------------------------------------------
        | DETERMINE CURRICULUM SEMESTER
        |--------------------------------------------------------------------------
        */

        $semesterMap = [
            '1ST SEMESTER' => '1ST',
            '2ND SEMESTER' => '2ND',
            'SUMMER' => 'SUMMER'
        ];

        $curriculumSemester =
            $semesterMap[$registration['semester_name']] ?? null;

        if ($curriculumSemester === null) {
            throw new RuntimeException(
                'The semester is not supported by the curriculum configuration.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE AND SAVE SELECTED SUBJECTS
        |--------------------------------------------------------------------------
        */

        $insertedCount = 0;

        foreach ($subjectIds as $subjectId) {
 

            $sql = "
                SELECT ps.subject_id
                FROM program_subjects ps
                INNER JOIN subjects sub
                    ON sub.id = ps.subject_id
                WHERE ps.program_id = ?
                  AND ps.subject_id = ?
                  AND sub.status = 'ACTIVE'
                  AND (
                      ps.semester_number = ?
                      OR ps.semester_number IS NULL
                  )
            ";

            $params = [
                $programId,
                $subjectId,
                $curriculumSemester
            ];

            if ($enrollmentType === 'REGULAR') {
                $sql .= "
                    AND (
                        ps.year_level_id = ?
                        OR ps.year_level_id IS NULL
                    )
                ";

                $params[] = $yearLevelId;
            }

            $sql .= ' LIMIT 1';

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    'One or more selected subjects do not belong to the eligible curriculum for this registration.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | CHECK PREREQUISITES
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare(
                "SELECT
                    prereq.id,
                    prereq.subject_code,
                    prereq.subject_name
                 FROM subject_prerequisites sp
                 INNER JOIN subjects prereq
                    ON prereq.id = sp.prerequisite_subject_id
                 WHERE sp.subject_id = ?
                   AND NOT EXISTS (
                       SELECT 1
                       FROM student_subject_enrollments e
                       INNER JOIN student_registrations oldr
                           ON oldr.id = e.registration_id
                       WHERE oldr.student_id = ?
                         AND e.subject_id = sp.prerequisite_subject_id
                         AND (
                             e.enrollment_status = 'COMPLETED'
                             OR (
                                 e.grade IS NOT NULL
                                 AND TRIM(e.grade) <> ''
                                 AND e.grade NOT IN (
                                     '5.00',
                                     '5',
                                     'F',
                                     'FAILED',
                                     'INC'
                                 )
                             )
                         )
                   )
                   AND NOT EXISTS (
                       SELECT 1
                       FROM student_transfer_credits tc
                       WHERE tc.student_id = ?
                         AND tc.equivalent_subject_id =
                             sp.prerequisite_subject_id
                         AND tc.evaluation_status = 'APPROVED'
                   )
                 LIMIT 1"
            );

            $stmt->execute([
                $subjectId,
                $studentId,
                $studentId
            ]);

            $missingPrerequisite = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($missingPrerequisite) {
                throw new RuntimeException(
                    'Missing prerequisite: ' .
                    $missingPrerequisite['subject_code'] .
                    ' - ' .
                    $missingPrerequisite['subject_name'] .
                    '.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | CHECK DUPLICATE ENROLLMENT
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare(
                "SELECT id
                 FROM student_subject_enrollments
                 WHERE registration_id = ?
                   AND subject_id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $registrationId,
                $subjectId
            ]);

            if ($stmt->fetch()) {
                throw new RuntimeException(
                    'A selected subject is already recorded for this registration.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | VALIDATE OPTIONAL SCHEDULE
            |--------------------------------------------------------------------------
            */

            $scheduleId = isset($scheduleIds[$subjectId])
                ? (int)$scheduleIds[$subjectId]
                : 0;

            if ($scheduleId > 0) {
                $stmt = $pdo->prepare(
                    "SELECT
                        sc.id,
                        sc.subject_id,
                        sc.section_id,
                        sc.academic_year_id,
                        sc.semester_id,
                        sc.time_slot_id,
                        ts.day_of_week,
                        ts.start_time,
                        ts.end_time
                     FROM schedules sc
                     INNER JOIN time_slots ts
                        ON ts.id = sc.time_slot_id
                     WHERE sc.id = ?
                       AND sc.subject_id = ?
                       AND sc.section_id = ?
                       AND sc.academic_year_id = ?
                       AND sc.semester_id = ?
                       AND ts.status = 'AVAILABLE'
                       AND sc.published_at IS NOT NULL
                     LIMIT 1"
                );

                $stmt->execute([
                    $scheduleId,
                    $subjectId,
                    $registration['section_id'],
                    $registration['academic_year_id'],
                    $registration['semester_id']
                ]);

                $selectedSchedule = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$selectedSchedule) {
                    throw new RuntimeException(
                        'The selected schedule is unavailable or does not match the registration.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | CHECK EXISTING SCHEDULE CONFLICTS
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM student_subject_enrollments e
                     INNER JOIN student_registrations oldr
                        ON oldr.id = e.registration_id
                     INNER JOIN schedules oldsc
                        ON oldsc.id = e.schedule_id
                     INNER JOIN time_slots oldts
                        ON oldts.id = oldsc.time_slot_id
                     WHERE oldr.student_id = ?
                       AND oldr.academic_year_id = ?
                       AND oldr.semester_id = ?
                       AND e.enrollment_status = 'ENROLLED'
                       AND oldsc.published_at IS NOT NULL
                       AND oldts.day_of_week = ?
                       AND oldts.start_time < ?
                       AND oldts.end_time > ?"
                );

                $stmt->execute([
                    $studentId,
                    $registration['academic_year_id'],
                    $registration['semester_id'],
                    $selectedSchedule['day_of_week'],
                    $selectedSchedule['end_time'],
                    $selectedSchedule['start_time']
                ]);

                if ((int)$stmt->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'Schedule conflict detected with another enrolled subject.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | CHECK WHETHER THE SCHEDULE IS ALREADY ASSIGNED
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM student_subject_enrollments e
                     WHERE e.registration_id = ?
                       AND e.schedule_id = ?
                       AND e.enrollment_status = 'ENROLLED'"
                );

                $stmt->execute([
                    $registrationId,
                    $scheduleId
                ]);

                if ((int)$stmt->fetchColumn() > 0) {
                    throw new RuntimeException(
                        'A selected schedule is already assigned to another enrolled subject.'
                    );
                }
            } else {
                $scheduleId = null;
            }

            /*
            |--------------------------------------------------------------------------
            | INSERT ENROLLMENT
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare(
                "INSERT INTO student_subject_enrollments (
                    registration_id,
                    subject_id,
                    schedule_id,
                    enrollment_status
                ) VALUES (?, ?, ?, 'ENROLLED')"
            );

            $stmt->execute([
                $registrationId,
                $subjectId,
                $scheduleId
            ]);

            $insertedCount++;
        }

        $pdo->commit();

        enrollmentFlash(
            $insertedCount . ' subject(s) enrolled successfully.',
            'success'
        );

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        enrollmentFlash(
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Enrollment could not be completed. Please verify your database schema and schedule configuration.',
            'danger'
        );
    }

    enrollmentRedirect();
}

/*
|--------------------------------------------------------------------------
| LOAD REGISTRATIONS AND ENROLLMENT DATA
|--------------------------------------------------------------------------
*/

$registrations = [];
$selectedRegistration = null;
$subjects = [];
$schedulesBySubject = [];
$existingEnrollments = [];

$registrationId = filter_input(
    INPUT_GET,
    'registration_id',
    FILTER_VALIDATE_INT
) ?: 0;

try {
    $registrations = $pdo->query(
        "SELECT
            r.id,
            r.status,
            r.student_type,
            r.program_id,
            r.year_level_id,
            r.section_id,
            r.academic_year_id,
            r.semester_id,
            r.registered_at,
            s.student_number,
            s.first_name,
            s.middle_name,
            s.last_name,
            sem.semester_name,
            ay.academic_year,
            p.program_code,
            p.program_name,
            yl.year_name,
            sec.section_code,
            sec.section_name
         FROM student_registrations r
         INNER JOIN students s
            ON s.id = r.student_id
         INNER JOIN semesters sem
            ON sem.id = r.semester_id
         INNER JOIN academic_years ay
            ON ay.id = r.academic_year_id
         INNER JOIN programs p
            ON p.id = r.program_id
         INNER JOIN year_levels yl
            ON yl.id = r.year_level_id
         LEFT JOIN sections sec
            ON sec.id = r.section_id
         WHERE r.status IN ('PENDING', 'ACTIVE')
           AND s.status = 'ACTIVE'
         ORDER BY r.registered_at DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    if ($registrationId > 0) {
        foreach ($registrations as $item) {
            if ((int)$item['id'] === $registrationId) {
                $selectedRegistration = $item;
                break;
            }
        }
    }

    if ($selectedRegistration) {
        $semesterMap = [
            '1ST SEMESTER' => '1ST',
            '2ND SEMESTER' => '2ND',
            'SUMMER' => 'SUMMER'
        ];

        $curriculumSemester =
            $semesterMap[$selectedRegistration['semester_name']] ?? '';

        if ($curriculumSemester !== '') {
            $stmt = $pdo->prepare(
                "SELECT DISTINCT
                    sub.id,
                    sub.subject_code,
                    sub.subject_name,
                    sub.units,
                    sub.lecture_hours,
                    sub.laboratory_hours,
                    sub.room_type,
                    ps.year_level_id,
                    yl.year_name
                 FROM program_subjects ps
                 INNER JOIN subjects sub
                    ON sub.id = ps.subject_id
                 LEFT JOIN year_levels yl
                    ON yl.id = ps.year_level_id
                 WHERE ps.program_id = ?
                   AND sub.status = 'ACTIVE'
                   AND (
                       ps.semester_number = ?
                       OR ps.semester_number IS NULL
                   )
                 ORDER BY
                    ps.year_level_id,
                    sub.subject_code"
            );

            $stmt->execute([
                $selectedRegistration['program_id'],
                $curriculumSemester
            ]);

            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        /*
        |--------------------------------------------------------------------------
        | LOAD PUBLISHED SCHEDULES
        |--------------------------------------------------------------------------
        */

        foreach ($subjects as $subject) {
            $stmt = $pdo->prepare(
                "SELECT
                    sc.id,
                    ts.day_of_week,
                    ts.start_time,
                    ts.end_time,
                    sec.section_code
                 FROM schedules sc
                 INNER JOIN time_slots ts
                    ON ts.id = sc.time_slot_id
                 INNER JOIN sections sec
                    ON sec.id = sc.section_id
                 WHERE sc.subject_id = ?
                   AND sc.section_id = ?
                   AND sc.academic_year_id = ?
                   AND sc.semester_id = ?
                   AND sc.published_at IS NOT NULL
                   AND ts.status = 'AVAILABLE'
                 ORDER BY
                    FIELD(
                        ts.day_of_week,
                        'MONDAY',
                        'TUESDAY',
                        'WEDNESDAY',
                        'THURSDAY',
                        'FRIDAY',
                        'SATURDAY',
                        'SUNDAY'
                    ),
                    ts.start_time"
            );

            $stmt->execute([
                $subject['id'],
                $selectedRegistration['section_id'],
                $selectedRegistration['academic_year_id'],
                $selectedRegistration['semester_id']
            ]);

            $schedulesBySubject[$subject['id']] =
                $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        /*
        |--------------------------------------------------------------------------
        | LOAD ALREADY RECORDED SUBJECTS
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare(
            "SELECT
                e.id,
                e.subject_id,
                e.schedule_id,
                e.enrollment_status,
                e.grade,
                sub.subject_code,
                sub.subject_name,
                ts.day_of_week,
                ts.start_time,
                ts.end_time
             FROM student_subject_enrollments e
             INNER JOIN subjects sub
                ON sub.id = e.subject_id
             LEFT JOIN schedules sc
                ON sc.id = e.schedule_id
             LEFT JOIN time_slots ts
                ON ts.id = sc.time_slot_id
             WHERE e.registration_id = ?
             ORDER BY sub.subject_code"
        );

        $stmt->execute([$registrationId]);
        $existingEnrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    error_log('Subject enrollment page error: ' . $e->getMessage());

    $message =
        'Unable to load subject enrollment data. Please verify your database tables and columns.';

    $messageType = 'danger';
}

$alreadyEnrolledIds = array_map(
    static fn($enrollment) => (int)$enrollment['subject_id'],
    $existingEnrollments
);

$totalAvailableSubjects = count($subjects);
$totalRecordedSubjects = count($existingEnrollments);

$enrolledSubjectsCount = count(array_filter(
    $existingEnrollments,
    static fn($enrollment) =>
        ($enrollment['enrollment_status'] ?? '') === 'ENROLLED'
));

$completedSubjectsCount = count(array_filter(
    $existingEnrollments,
    static fn($enrollment) =>
        ($enrollment['enrollment_status'] ?? '') === 'COMPLETED'
));

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Subject Enrollment - PITA Smart Scheduler</title>

    <meta
        name="description"
        content="Subject enrollment management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <link href="../assets/img/pita.ico" rel="icon">
    <link href="../assets/img/pita.png" rel="apple-touch-icon">

    <link href="https://fonts.gstatic.com" rel="preconnect">

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
        rel="stylesheet"
    >

    <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../assets/vendor/boxicons/css/boxicons.min.css" rel="stylesheet">
    <link href="../assets/vendor/remixicon/remixicon.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">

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
            box-shadow: 0 2px 12px rgba(1, 41, 112, .08);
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
            box-shadow: 0 0 20px rgba(1, 41, 112, .05);
        }

        .sidebar-nav .nav-link {
            margin: 5px 10px;
            border-radius: 8px;
            font-weight: 600;
        }

        .sidebar-nav .nav-link i {
            font-size: 18px;
        }

        .student-card {
            border: 0;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(1, 41, 112, .06);
            margin-bottom: 22px;
        }

        .student-card .card-body {
            padding: 24px;
        }

        .card-heading {
            color: #012970;
            font-size: 16px;
            font-weight: 700;
            margin: 0;
        }

        .card-subheading {
            color: #899bbd;
            font-size: 12px;
            margin-top: 5px;
            margin-bottom: 0;
        }

        .summary-icon {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex: 0 0 45px;
        }

        .summary-icon.blue {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .summary-icon.green {
            background: #e9f8f0;
            color: #198754;
        }

        .summary-icon.orange {
            background: #fff5e5;
            color: #d6a000;
        }

        .summary-icon.purple {
            background: #f1eaff;
            color: #7952b3;
        }

        .summary-label {
            color: #899bbd;
            font-size: 12px;
        }

        .summary-number {
            color: #012970;
            font-size: 23px;
            font-weight: 700;
            line-height: 1.5;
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
            border-color: #86b7fe;
            box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .10);
        }

        .btn-primary {
            background: #0d6efd;
            border-color: #0d6efd;
        }

        .btn-primary:hover {
            background: #0b5ed7;
            border-color: #0a58ca;
        }

        .btn-action {
            min-height: 42px;
            padding: 0 17px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }

        .registration-select-row {
            display: flex;
            align-items: end;
            gap: 12px;
            flex-wrap: wrap;
        }

        .registration-select-field {
            flex: 1;
            min-width: 250px;
            max-width: 680px;
        }

        .student-information {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .information-item {
            padding: 13px 15px;
            background: #f8faff;
            border: 1px solid #edf1f6;
            border-radius: 9px;
            min-width: 0;
        }

        .information-label {
            color: #899bbd;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            margin-bottom: 5px;
        }

        .information-value {
            color: #012970;
            font-size: 13px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .student-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .student-toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .student-search {
            position: relative;
            min-width: 250px;
        }

        .student-search i {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #899bbd;
            font-size: 17px;
        }

        .student-search input {
            padding-left: 40px;
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
        }

        .filter-select {
            height: 42px;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            font-size: 13px;
            min-width: 145px;
        }

        .student-table-wrapper {
            overflow-x: auto;
        }

        .student-table {
            margin-bottom: 0;
            min-width: 1050px;
        }

        .student-table thead th {
            background: #f8faff;
            color: #495057;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .3px;
            border-bottom: 1px solid #edf1f6;
            white-space: nowrap;
            padding: 14px 12px;
        }

        .student-table tbody td {
            vertical-align: middle;
            font-size: 13px;
            color: #495057;
            padding: 13px 12px;
        }

        .subject-code {
            font-weight: 700;
            color: #012970;
            white-space: nowrap;
        }

        .subject-name {
            font-weight: 600;
            color: #495057;
            min-width: 180px;
        }

        .subject-meta {
            display: block;
            color: #899bbd;
            font-size: 11px;
            margin-top: 4px;
        }

        .subject-checkbox {
            width: 17px;
            height: 17px;
            cursor: pointer;
        }

        .subject-checkbox:disabled {
            cursor: not-allowed;
        }

        .schedule-select {
            min-width: 200px;
            max-width: 270px;
            min-height: 38px;
            font-size: 12px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-badge.active {
            background: #e9f8f0;
            color: #198754;
        }

        .status-badge.pending {
            background: #fff5e5;
            color: #b78103;
        }

        .status-badge.completed {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .status-badge.neutral {
            background: #f1f3f5;
            color: #6c757d;
        }

        .status-badge.danger {
            background: #ffe9e9;
            color: #dc3545;
        }

        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .subject-selection-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .enrollment-type-field {
            width: 260px;
            max-width: 100%;
        }

        .enrollment-note {
            border: 1px solid #d9e8ff;
            background: #f5f9ff;
            border-radius: 9px;
            padding: 13px 15px;
            color: #495057;
            font-size: 12px;
            line-height: 1.7;
            margin-bottom: 20px;
        }

        .enrollment-note i {
            color: #0d6efd;
        }

        .table-empty {
            text-align: center;
            padding: 38px 20px !important;
            color: #899bbd !important;
        }

        .table-empty i {
            display: block;
            font-size: 27px;
            color: #b5c3d9;
            margin-bottom: 9px;
        }

        .table-empty strong {
            display: block;
            color: #495057;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .table-empty span {
            display: block;
            font-size: 12px;
        }

        .section-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            border-top: 1px solid #edf1f6;
            padding-top: 18px;
            margin-top: 18px;
        }

        .selection-count {
            color: #899bbd;
            font-size: 12px;
            font-weight: 600;
        }

        .recorded-count {
            color: #899bbd;
            font-size: 12px;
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
            box-shadow: 0 10px 35px rgba(1, 41, 112, .15);
            z-index: 5000;
            animation: toastSlideIn .3s ease;
        }

        .toast-message.hide {
            animation: toastSlideOut .3s ease forwards;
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
            flex: 0 0 30px;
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
            color: #495057;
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

            .student-card .card-body {
                padding: 16px;
            }

            .student-toolbar {
                align-items: stretch;
            }

            .student-toolbar-left {
                width: 100%;
            }

            .student-search {
                width: 100%;
                min-width: 0;
            }

            .filter-select {
                flex: 1;
                min-width: 120px;
            }

            .registration-select-field {
                width: 100%;
                min-width: 0;
                max-width: none;
            }

            .registration-select-row .btn-action {
                width: 100%;
            }

            .student-information {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .enrollment-type-field {
                width: 100%;
            }

            .section-footer {
                align-items: stretch;
            }

            .section-footer .btn {
                width: 100%;
            }

            .toast-message {
                left: 15px;
                right: 15px;
                bottom: 15px;
                min-width: 0;
                max-width: none;
            }
        }
    </style>
</head>

<body>

<header id="header" class="header fixed-top d-flex align-items-center">
    <div class="d-flex align-items-center justify-content-between">
        <a href="dashboard.php" class="logo d-flex align-items-center">
            <img
                src="../assets/img/pita.png"
                alt="Polytechnic Institute of Tabaco Logo"
            >
            <span class="d-none d-lg-block">PITA - Smart Scheduler</span>
        </a>

        <i class="bi bi-list toggle-sidebar-btn"></i>
    </div>
</header>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main id="main" class="main">

    <div class="pagetitle">
        <h1>Subject Enrollment</h1>

        <nav>
            <ol class="breadcrumb">
                <li class="breadcrumb-item">
                    <a href="dashboard.php">Home</a>
                </li>

                <li class="breadcrumb-item">Academic Management</li>

                <li class="breadcrumb-item">
                    <a href="students.php">Students</a>
                </li>

                <li class="breadcrumb-item active">
                    Subject Enrollment
                </li>
            </ol>
        </nav>
    </div>

    <?php if ($message !== ''): ?>
        <div
            id="toastMessage"
            class="toast-message <?= in_array($messageType, ['success'], true) ? 'toast-success' : 'toast-error' ?>"
            role="alert"
            aria-live="polite"
        >
            <div class="toast-icon">
                <?= $messageType === 'success' ? '✓' : '!' ?>
            </div>

            <div class="toast-text">
                <?= h($message) ?>
            </div>

            <button
                type="button"
                class="toast-close"
                onclick="closeToast()"
                aria-label="Close notification"
            >
                &times;
            </button>
        </div>
    <?php endif; ?>

    <section class="section">

        <?php if (!in_array(
            $role,
            ['SUPER_ADMIN', 'SCHEDULING_ADMIN'],
            true
        )): ?>

            <div class="card student-card">
                <div class="card-body text-center py-5">
                    <i
                        class="bi bi-shield-lock"
                        style="font-size:40px;color:#dc3545;"
                    ></i>

                    <h5 class="mt-3" style="color:#012970;font-weight:700;">
                        Access Restricted
                    </h5>

                    <p class="text-muted mb-0">
                        You do not have permission to manage subject enrollment.
                    </p>
                </div>
            </div>

        <?php else: ?>

            <!-- SUMMARY CARDS -->

            <div class="row">

                <div class="col-lg-3 col-md-6">
                    <div class="card student-card">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="summary-icon blue">
                                    <i class="bi bi-journal-bookmark"></i>
                                </div>

                                <div class="ms-3">
                                    <div class="summary-label">
                                        Available Subjects
                                    </div>

                                    <div class="summary-number">
                                        <?= $totalAvailableSubjects ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card student-card">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="summary-icon green">
                                    <i class="bi bi-check2-circle"></i>
                                </div>

                                <div class="ms-3">
                                    <div class="summary-label">
                                        Recorded Subjects
                                    </div>

                                    <div class="summary-number">
                                        <?= $totalRecordedSubjects ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card student-card">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="summary-icon orange">
                                    <i class="bi bi-person-check"></i>
                                </div>

                                <div class="ms-3">
                                    <div class="summary-label">
                                        Enrolled
                                    </div>

                                    <div class="summary-number">
                                        <?= $enrolledSubjectsCount ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card student-card">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="summary-icon purple">
                                    <i class="bi bi-mortarboard"></i>
                                </div>

                                <div class="ms-3">
                                    <div class="summary-label">
                                        Completed
                                    </div>

                                    <div class="summary-number">
                                        <?= $completedSubjectsCount ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <!-- SELECT REGISTRATION -->

            <div class="card student-card">
                <div class="card-body">

                    <div class="d-flex align-items-start mb-4">
                        <div class="summary-icon blue me-3">
                            <i class="bi bi-person-vcard"></i>
                        </div>

                        <div>
                            <h5 class="card-heading">
                                Select Student Registration
                            </h5>

                            <p class="card-subheading">
                                Choose a registered student to view eligible
                                curriculum subjects and class schedules.
                            </p>
                        </div>
                    </div>

                    <form method="GET" action="subject-enrollment.php">
                        <div class="registration-select-row">

                            <div class="registration-select-field">
                                <label
                                    for="registration_id"
                                    class="form-label"
                                >
                                    Student / Registration
                                </label>

                                <select
                                    name="registration_id"
                                    id="registration_id"
                                    class="form-select"
                                    required
                                >
                                    <option value="">
                                        Select a registration
                                    </option>

                                    <?php foreach ($registrations as $r): ?>
                                        <option
                                            value="<?= (int)$r['id'] ?>"
                                            <?= $registrationId === (int)$r['id'] ? 'selected' : '' ?>
                                        >
                                            <?= h(
                                                $r['student_number'] . ' - ' .
                                                enrollmentStudentName($r) . ' | ' .
                                                $r['program_code'] . ' | ' .
                                                $r['academic_year'] . ' | ' .
                                                $r['semester_name'] . ' | ' .
                                                ($r['student_type'] ?? 'Unclassified') . ' | ' .
                                                $r['status']
                                            ) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary btn-action"
                            >
                                <i class="bi bi-search"></i>
                                Load Registration
                            </button>

                            <a
                                href="students.php"
                                class="btn btn-outline-secondary btn-action"
                            >
                                <i class="bi bi-arrow-left"></i>
                                Back to Students
                            </a>

                        </div>
                    </form>
                </div>
            </div>

            <?php if ($selectedRegistration): ?>

                <!-- STUDENT INFORMATION -->

                <div class="card student-card">
                    <div class="card-body">

                        <div class="d-flex align-items-start mb-4">
                            <div class="summary-icon green me-3">
                                <i class="bi bi-person-check"></i>
                            </div>

                            <div>
                                <h5 class="card-heading">
                                    Student Information
                                </h5>

                                <p class="card-subheading">
                                    Registration details and academic placement.
                                </p>
                            </div>
                        </div>

                        <div class="student-information">

                            <div class="information-item">
                                <div class="information-label">
                                    Student Number
                                </div>

                                <div class="information-value">
                                    <?= h($selectedRegistration['student_number']) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Student Name
                                </div>

                                <div class="information-value">
                                    <?= h(enrollmentStudentName($selectedRegistration)) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Program
                                </div>

                                <div class="information-value">
                                    <?= h(
                                        $selectedRegistration['program_code'] .
                                        ' - ' .
                                        $selectedRegistration['program_name']
                                    ) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Year Level
                                </div>

                                <div class="information-value">
                                    <?= h($selectedRegistration['year_name']) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Student Type
                                </div>

                                <div class="information-value">
                                    <?= h(
                                        $selectedRegistration['student_type']
                                            ? ucwords(strtolower($selectedRegistration['student_type']))
                                            : 'Unclassified'
                                    ) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Academic Year
                                </div>

                                <div class="information-value">
                                    <?= h($selectedRegistration['academic_year']) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Semester
                                </div>

                                <div class="information-value">
                                    <?= h($selectedRegistration['semester_name']) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Section
                                </div>

                                <div class="information-value">
                                    <?= h(
                                        $selectedRegistration['section_code']
                                        ?? 'Unassigned'
                                    ) ?>
                                </div>
                            </div>

                            <div class="information-item">
                                <div class="information-label">
                                    Registration Status
                                </div>

                                <div class="information-value">
                                    <?php
                                    $registrationStatus =
                                        strtoupper($selectedRegistration['status']);

                                    $registrationBadge = match ($registrationStatus) {
                                        'ACTIVE' => 'active',
                                        'PENDING' => 'pending',
                                        default => 'neutral'
                                    };
                                    ?>

                                    <span class="status-badge <?= $registrationBadge ?>">
                                        <span class="status-dot"></span>
                                        <?= h($registrationStatus) ?>
                                    </span>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- SUBJECT SELECTION -->

                <div class="card student-card">
                    <div class="card-body">

                        <div class="d-flex align-items-start mb-4">
                            <div class="summary-icon blue me-3">
                                <i class="bi bi-journal-plus"></i>
                            </div>

                            <div>
                                <h5 class="card-heading">
                                    Select Subjects
                                </h5>

                                <p class="card-subheading">
                                    Select curriculum subjects and their available
                                    published schedules.
                                </p>
                            </div>
                        </div>

                        <div class="enrollment-note">
                            <div class="mb-1">
                                <i class="bi bi-info-circle me-2"></i>
                                <strong>Regular Student:</strong>
                                subjects assigned to the registered year level.
                            </div>

                            <div class="mb-1">
                                <i class="bi bi-info-circle me-2"></i>
                                <strong>Irregular Student:</strong>
                                eligible curriculum subjects from other year
                                levels in the same program.
                            </div>

                            <div>
                                <i class="bi bi-shield-check me-2"></i>
                                Prerequisites, duplicate enrollments, and
                                existing schedule conflicts are validated
                                before saving.
                            </div>
                        </div>

                        <form
                            method="POST"
                            action="subject-enrollment.php?registration_id=<?= (int)$selectedRegistration['id'] ?>"
                            id="enrollmentForm"
                        >
                            <input
                                type="hidden"
                                name="registration_id"
                                value="<?= (int)$selectedRegistration['id'] ?>"
                            >

                            <div class="subject-selection-toolbar">

                                <div class="enrollment-type-field">
                                    <label
                                        for="enrollment_type"
                                        class="form-label"
                                    >
                                        Enrollment Type
                                    </label>

                                    <select
                                        name="enrollment_type"
                                        id="enrollment_type"
                                        class="form-select"
                                    >
                                        <option
                                            value="REGULAR"
                                            <?= ($selectedRegistration['student_type'] ?? '') === 'REGULAR' ? 'selected' : '' ?>
                                        >
                                            Regular Student
                                        </option>

                                        <option
                                            value="IRREGULAR"
                                            <?= in_array(
                                                $selectedRegistration['student_type'] ?? '',
                                                ['IRREGULAR', 'TRANSFEREE', 'RETURNEE'],
                                                true
                                            ) ? 'selected' : '' ?>
                                        >
                                            Irregular / Individual Selection
                                        </option>
                                    </select>
                                    <div class="form-text">
                                        Regular students follow the registered year curriculum. Irregular students, transferees, and returnees use individual subject selection; review prerequisites and approved transfer credits.
                                    </div>
                                </div>

                                <div class="student-toolbar-left">
                                    <div class="student-search">
                                        <i class="bi bi-search"></i>

                                        <input
                                            type="search"
                                            id="subjectSearch"
                                            class="form-control"
                                            placeholder="Search subjects..."
                                            aria-label="Search subjects"
                                        >
                                    </div>

                                    <button
                                        type="button"
                                        id="selectVisibleSubjects"
                                        class="btn btn-outline-primary btn-action"
                                    >
                                        <i class="bi bi-check2-square"></i>
                                        Select Visible
                                    </button>
                                </div>

                            </div>

                            <div class="student-table-wrapper">
                                <table
                                    class="table table-hover student-table"
                                    id="subjectTable"
                                >
                                    <thead>
                                        <tr>
                                            <th style="width:60px;">Select</th>
                                            <th>Subject Code</th>
                                            <th>Subject Name</th>
                                            <th>Year Level</th>
                                            <th>Units</th>
                                            <th>Lecture Hours</th>
                                            <th>Laboratory Hours</th>
                                            <th>Class Schedule</th>
                                        </tr>
                                    </thead>

                                    <tbody id="subjectTableBody">

                                    <?php if (!$subjects): ?>

                                        <tr>
                                            <td colspan="8" class="table-empty">
                                                <i class="bi bi-journal-x"></i>

                                                <strong>
                                                    No Curriculum Subjects Found
                                                </strong>

                                                <span>
                                                    No active curriculum subjects
                                                    were found for this program
                                                    and semester. Check the
                                                    program_subjects table.
                                                </span>
                                            </td>
                                        </tr>

                                    <?php else: ?>

                                        <?php foreach ($subjects as $subject): ?>

                                            <?php
                                            $sid = (int)$subject['id'];

                                            $alreadyEnrolled = in_array(
                                                $sid,
                                                $alreadyEnrolledIds,
                                                true
                                            );

                                            $availableSchedules =
                                                $schedulesBySubject[$sid] ?? [];
                                            ?>

                                            <tr
                                                class="subject-row"
                                                data-subject-code="<?= h($subject['subject_code']) ?>"
                                                data-subject-name="<?= h($subject['subject_name']) ?>"
                                                data-year="<?= h($subject['year_name'] ?? 'All Year Levels') ?>"
                                                data-already-enrolled="<?= $alreadyEnrolled ? '1' : '0' ?>"
                                            >

                                                <td>
                                                    <input
                                                        type="checkbox"
                                                        class="form-check-input subject-checkbox"
                                                        name="subjects[]"
                                                        value="<?= $sid ?>"
                                                        <?= $alreadyEnrolled ? 'disabled' : '' ?>
                                                        aria-label="Select <?= h($subject['subject_code']) ?>"
                                                    >
                                                </td>

                                                <td class="subject-code">
                                                    <?= h($subject['subject_code']) ?>
                                                </td>

                                                <td>
                                                    <div class="subject-name">
                                                        <?= h($subject['subject_name']) ?>
                                                    </div>

                                                    <?php if ($alreadyEnrolled): ?>
                                                        <span class="status-badge active mt-2">
                                                            <span class="status-dot"></span>
                                                            Already Recorded
                                                        </span>
                                                    <?php endif; ?>

                                                    <?php if (!empty($subject['room_type'])): ?>
                                                        <span class="subject-meta">
                                                            <?= h($subject['room_type']) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <?= h(
                                                        $subject['year_name']
                                                        ?? 'All Year Levels'
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= h($subject['units']) ?>
                                                </td>

                                                <td>
                                                    <?= h($subject['lecture_hours']) ?>
                                                </td>

                                                <td>
                                                    <?= h($subject['laboratory_hours']) ?>
                                                </td>

                                                <td>
                                                    <select
                                                        class="form-select schedule-select"
                                                        name="schedules[<?= $sid ?>]"
                                                        <?= $alreadyEnrolled ? 'disabled' : '' ?>
                                                    >
                                                        <option value="0">
                                                            No schedule selected
                                                        </option>

                                                        <?php foreach ($availableSchedules as $schedule): ?>
                                                            <option
                                                                value="<?= (int)$schedule['id'] ?>"
                                                            >
                                                                <?= h(
                                                                    $schedule['day_of_week'] . ' · ' .
                                                                    enrollmentTime($schedule['start_time']) .
                                                                    ' - ' .
                                                                    enrollmentTime($schedule['end_time'])
                                                                ) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>

                                                    <?php if (!$availableSchedules): ?>
                                                        <span class="subject-meta">
                                                            <i class="bi bi-info-circle me-1"></i>
                                                            No published schedule
                                                        </span>
                                                    <?php endif; ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                        <tr
                                            id="noSearchResults"
                                            style="display:none;"
                                        >
                                            <td colspan="8" class="table-empty">
                                                <i class="bi bi-search"></i>

                                                <strong>
                                                    No Matching Subjects
                                                </strong>

                                                <span>
                                                    Try another subject code,
                                                    subject name, or year level.
                                                </span>
                                            </td>
                                        </tr>

                                    <?php endif; ?>

                                    </tbody>
                                </table>
                            </div>

                            <div class="section-footer">

                                <div
                                    class="selection-count"
                                    id="selectionCount"
                                >
                                    0 subjects selected
                                </div>

                                <div class="d-flex flex-wrap gap-2">
                                    <button
                                        type="reset"
                                        class="btn btn-outline-secondary btn-action"
                                        id="clearSelection"
                                    >
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        Clear Selection
                                    </button>

                                    <button
                                        type="submit"
                                        class="btn btn-primary btn-action"
                                        <?= !$subjects ? 'disabled' : '' ?>
                                    >
                                        <i class="bi bi-check-circle"></i>
                                        Enroll Selected Subjects
                                    </button>
                                </div>

                            </div>
                        </form>

                    </div>
                </div>

                <!-- RECORDED SUBJECTS -->

                <div class="card student-card">
                    <div class="card-body">

                        <div class="d-flex align-items-start justify-content-between flex-wrap gap-3 mb-4">
                            <div class="d-flex align-items-start">
                                <div class="summary-icon green me-3">
                                    <i class="bi bi-list-check"></i>
                                </div>

                                <div>
                                    <h5 class="card-heading">
                                        Recorded Subjects
                                    </h5>

                                    <p class="card-subheading">
                                        Subjects currently associated with this
                                        student registration.
                                    </p>
                                </div>
                            </div>

                            <span class="status-badge neutral">
                                <?= $totalRecordedSubjects ?>
                                Recorded
                            </span>
                        </div>

                        <div class="student-toolbar">
                            <div class="student-toolbar-left">
                                <div class="student-search">
                                    <i class="bi bi-search"></i>

                                    <input
                                        type="search"
                                        id="recordedSearch"
                                        class="form-control"
                                        placeholder="Search recorded subjects..."
                                        aria-label="Search recorded subjects"
                                    >
                                </div>

                                <select
                                    id="recordedStatusFilter"
                                    class="form-select filter-select"
                                    aria-label="Filter enrollment status"
                                >
                                    <option value="">All statuses</option>
                                    <option value="ENROLLED">Enrolled</option>
                                    <option value="COMPLETED">Completed</option>
                                    <option value="DROPPED">Dropped</option>
                                    <option value="WITHDRAWN">Withdrawn</option>
                                </select>
                            </div>
                        </div>

                        <div class="student-table-wrapper">
                            <table
                                class="table table-hover student-table"
                                id="recordedTable"
                            >
                                <thead>
                                    <tr>
                                        <th>Subject Code</th>
                                        <th>Subject Name</th>
                                        <th>Schedule</th>
                                        <th>Status</th>
                                        <th>Grade</th>
                                    </tr>
                                </thead>

                                <tbody id="recordedTableBody">

                                <?php if (!$existingEnrollments): ?>

                                    <tr>
                                        <td colspan="5" class="table-empty">
                                            <i class="bi bi-journal-x"></i>

                                            <strong>
                                                No Recorded Subjects
                                            </strong>

                                            <span>
                                                No subjects have been recorded
                                                for this registration yet.
                                            </span>
                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php foreach ($existingEnrollments as $enrollment): ?>

                                        <?php
                                        $enrollmentStatus = strtoupper(
                                            $enrollment['enrollment_status'] ?? ''
                                        );

                                        $statusClass = match ($enrollmentStatus) {
                                            'ENROLLED' => 'active',
                                            'COMPLETED' => 'completed',
                                            'DROPPED', 'WITHDRAWN' => 'danger',
                                            default => 'neutral'
                                        };

                                        $scheduleText = 'Not assigned';

                                        if (!empty($enrollment['day_of_week'])) {
                                            $scheduleText =
                                                $enrollment['day_of_week'] . ' · ' .
                                                enrollmentTime($enrollment['start_time']) .
                                                ' - ' .
                                                enrollmentTime($enrollment['end_time']);
                                        }
                                        ?>

                                        <tr
                                            class="recorded-row"
                                            data-code="<?= h($enrollment['subject_code']) ?>"
                                            data-name="<?= h($enrollment['subject_name']) ?>"
                                            data-status="<?= h($enrollmentStatus) ?>"
                                        >
                                            <td class="subject-code">
                                                <?= h($enrollment['subject_code']) ?>
                                            </td>

                                            <td>
                                                <div class="subject-name">
                                                    <?= h($enrollment['subject_name']) ?>
                                                </div>
                                            </td>

                                            <td>
                                                <?= h($scheduleText) ?>
                                            </td>

                                            <td>
                                                <span class="status-badge <?= $statusClass ?>">
                                                    <span class="status-dot"></span>
                                                    <?= h($enrollmentStatus) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= h(
                                                    $enrollment['grade'] !== null &&
                                                    $enrollment['grade'] !== ''
                                                        ? $enrollment['grade']
                                                        : '—'
                                                ) ?>
                                            </td>
                                        </tr>

                                    <?php endforeach; ?>

                                    <tr
                                        id="noRecordedResults"
                                        style="display:none;"
                                    >
                                        <td colspan="5" class="table-empty">
                                            <i class="bi bi-search"></i>

                                            <strong>
                                                No Matching Records
                                            </strong>

                                            <span>
                                                Try changing your search or
                                                status filter.
                                            </span>
                                        </td>
                                    </tr>

                                <?php endif; ?>

                                </tbody>
                            </table>
                        </div>

                        <div class="recorded-count mt-3">
                            Showing recorded subjects for the selected registration.
                        </div>

                    </div>
                </div>

            <?php elseif ($registrationId > 0): ?>

                <div class="card student-card">
                    <div class="card-body text-center py-5">
                        <i
                            class="bi bi-exclamation-circle"
                            style="font-size:38px;color:#d6a000;"
                        ></i>

                        <h5 class="mt-3" style="color:#012970;font-weight:700;">
                            Registration Not Available
                        </h5>

                        <p class="text-muted mb-0">
                            The selected registration could not be found or is
                            not available for enrollment.
                        </p>
                    </div>
                </div>

            <?php else: ?>

                <div class="card student-card">
                    <div class="card-body text-center py-5">
                        <i
                            class="bi bi-person-lines-fill"
                            style="font-size:42px;color:#b5c3d9;"
                        ></i>

                        <h5 class="mt-3" style="color:#012970;font-weight:700;">
                            Select a Student Registration
                        </h5>

                        <p class="text-muted mb-0">
                            Choose a student registration above and click
                            <strong>Load Registration</strong> to view available
                            subjects and recorded enrollments.
                        </p>
                    </div>
                </div>

            <?php endif; ?>

        <?php endif; ?>

    </section>


</main>


    <footer id="footer" class="footer">
        <div class="copyright">
            <strong><span>Smart Class Scheduling and Conflict Detection System</span></strong>
        </div>
        <div class="credits">Polytechnic Institute of Tabaco</div>
    </footer>

    <a href="#" class="back-to-top d-flex align-items-center justify-content-center">
        <i class="bi bi-arrow-up-short"></i>
    </a>

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/main.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    /*
    |--------------------------------------------------------------------------
    | TOAST NOTIFICATION
    |--------------------------------------------------------------------------
    */

    const toastMessage = document.getElementById('toastMessage');

    window.closeToast = function () {
        if (!toastMessage) return;

        toastMessage.classList.add('hide');

        window.setTimeout(function () {
            toastMessage.remove();
        }, 300);
    };

    if (toastMessage) {
        window.setTimeout(function () {
            closeToast();
        }, 5000);
    }

    /*
    |--------------------------------------------------------------------------
    | SUBJECT SEARCH
    |--------------------------------------------------------------------------
    */

    const subjectSearch = document.getElementById('subjectSearch');
    const subjectRows = Array.from(
        document.querySelectorAll('.subject-row')
    );

    const noSearchResults = document.getElementById('noSearchResults');

    function filterSubjects() {
        if (!subjectSearch) return;

        const searchValue = subjectSearch.value
            .trim()
            .toLowerCase();

        let visibleCount = 0;

        subjectRows.forEach(function (row) {
            const code = (row.dataset.subjectCode || '').toLowerCase();
            const name = (row.dataset.subjectName || '').toLowerCase();
            const year = (row.dataset.year || '').toLowerCase();

            const matches =
                code.includes(searchValue) ||
                name.includes(searchValue) ||
                year.includes(searchValue);

            row.style.display = matches ? '' : 'none';

            if (matches) {
                visibleCount++;
            }
        });

        if (noSearchResults) {
            noSearchResults.style.display =
                subjectRows.length > 0 && visibleCount === 0
                    ? ''
                    : 'none';
        }
    }

    if (subjectSearch) {
        subjectSearch.addEventListener('input', filterSubjects);
    }

    /*
    |--------------------------------------------------------------------------
    | SUBJECT SELECTION COUNTER
    |--------------------------------------------------------------------------
    */

    const selectionCount = document.getElementById('selectionCount');

    function updateSelectionCount() {
        if (!selectionCount) return;

        const selected = document.querySelectorAll(
            '.subject-checkbox:checked:not(:disabled)'
        ).length;

        selectionCount.textContent =
            selected + (selected === 1
                ? ' subject selected'
                : ' subjects selected');
    }

    document.querySelectorAll('.subject-checkbox').forEach(function (checkbox) {
        checkbox.addEventListener('change', updateSelectionCount);
    });

    /*
    |--------------------------------------------------------------------------
    | SELECT VISIBLE SUBJECTS
    |--------------------------------------------------------------------------
    */

    const selectVisibleSubjects = document.getElementById(
        'selectVisibleSubjects'
    );

    if (selectVisibleSubjects) {
        selectVisibleSubjects.addEventListener('click', function () {
            const visibleCheckboxes = subjectRows
                .filter(function (row) {
                    return row.style.display !== 'none';
                })
                .map(function (row) {
                    return row.querySelector('.subject-checkbox');
                })
                .filter(function (checkbox) {
                    return checkbox && !checkbox.disabled;
                });

            const allSelected = visibleCheckboxes.length > 0 &&
                visibleCheckboxes.every(function (checkbox) {
                    return checkbox.checked;
                });

            visibleCheckboxes.forEach(function (checkbox) {
                checkbox.checked = !allSelected;
            });

            updateSelectionCount();

            selectVisibleSubjects.innerHTML = allSelected
                ? '<i class="bi bi-check2-square"></i> Select Visible'
                : '<i class="bi bi-square"></i> Deselect Visible';
        });
    }

    /*
    |--------------------------------------------------------------------------
    | CLEAR SELECTION
    |--------------------------------------------------------------------------
    */

    const enrollmentForm = document.getElementById('enrollmentForm');
    const clearSelection = document.getElementById('clearSelection');

    if (enrollmentForm) {
        enrollmentForm.addEventListener('reset', function () {
            window.setTimeout(function () {
                updateSelectionCount();

                if (selectVisibleSubjects) {
                    selectVisibleSubjects.innerHTML =
                        '<i class="bi bi-check2-square"></i> Select Visible';
                }
            }, 0);
        });
    }

    if (clearSelection) {
        clearSelection.addEventListener('click', function () {
            document.querySelectorAll('.subject-checkbox').forEach(
                function (checkbox) {
                    if (!checkbox.disabled) {
                        checkbox.checked = false;
                    }
                }
            );

            document.querySelectorAll('.schedule-select').forEach(
                function (select) {
                    if (!select.disabled) {
                        select.value = '0';
                    }
                }
            );

            updateSelectionCount();

            if (selectVisibleSubjects) {
                selectVisibleSubjects.innerHTML =
                    '<i class="bi bi-check2-square"></i> Select Visible';
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | RECORDED SUBJECTS SEARCH AND STATUS FILTER
    |--------------------------------------------------------------------------
    */

    const recordedSearch = document.getElementById('recordedSearch');
    const recordedStatusFilter = document.getElementById(
        'recordedStatusFilter'
    );

    const recordedRows = Array.from(
        document.querySelectorAll('.recorded-row')
    );

    const noRecordedResults = document.getElementById(
        'noRecordedResults'
    );

    function filterRecordedSubjects() {
        const searchValue = recordedSearch
            ? recordedSearch.value.trim().toLowerCase()
            : '';

        const selectedStatus = recordedStatusFilter
            ? recordedStatusFilter.value.toUpperCase()
            : '';

        let visibleCount = 0;

        recordedRows.forEach(function (row) {
            const code = (row.dataset.code || '').toLowerCase();
            const name = (row.dataset.name || '').toLowerCase();
            const status = (row.dataset.status || '').toUpperCase();

            const matchesSearch =
                code.includes(searchValue) ||
                name.includes(searchValue);

            const matchesStatus =
                selectedStatus === '' ||
                status === selectedStatus;

            const visible = matchesSearch && matchesStatus;

            row.style.display = visible ? '' : 'none';

            if (visible) {
                visibleCount++;
            }
        });

        if (noRecordedResults) {
            noRecordedResults.style.display =
                recordedRows.length > 0 && visibleCount === 0
                    ? ''
                    : 'none';
        }
    }

    if (recordedSearch) {
        recordedSearch.addEventListener(
            'input',
            filterRecordedSubjects
        );
    }

    if (recordedStatusFilter) {
        recordedStatusFilter.addEventListener(
            'change',
            filterRecordedSubjects
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PREVENT EMPTY SUBMISSION
    |--------------------------------------------------------------------------
    */

    if (enrollmentForm) {
        enrollmentForm.addEventListener('submit', function (event) {
            const selectedSubjects = document.querySelectorAll(
                '.subject-checkbox:checked:not(:disabled)'
            );

            if (selectedSubjects.length === 0) {
                event.preventDefault();

                alert('Please select at least one subject before enrolling.');

                return;
            }

            const confirmed = confirm(
                'Enroll the selected subjects for this student?'
            );

            if (!confirmed) {
                event.preventDefault();
            }
        });
    }

    updateSelectionCount();
});
</script>

</body>
</html>