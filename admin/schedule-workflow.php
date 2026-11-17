<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';



function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function flash(string $message, string $type = 'success'): never
{
    $_SESSION['schedule_workflow_flash'] = ['message' => $message, 'type' => $type];
    header('Location: schedule-workflow.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function requireCsrf(): void
{
    $token = (string)($_POST['csrf_token'] ?? '');
    if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
        throw new RuntimeException('Your session expired. Refresh the page and try again.');
    }
}

function slotOverlaps(array $candidate, array $existing): bool
{
    return strtoupper((string)$candidate['day_of_week']) === strtoupper((string)$existing['day_of_week'])
        && (string)$candidate['start_time'] < (string)$existing['end_time']
        && (string)$candidate['end_time'] > (string)$existing['start_time'];
}

function conflictFor(array $candidate, array $existing): bool
{
    if (!slotOverlaps($candidate, $existing)) {
        return false;
    }

    return (int)$candidate['instructor_id'] === (int)$existing['instructor_id']
        || (int)$candidate['room_id'] === (int)$existing['room_id']
        || (int)$candidate['section_id'] === (int)$existing['section_id'];
}

function semesterCodes(string $semesterName): array
{
    $name = strtoupper(trim($semesterName));
    if (str_contains($name, '1') || str_contains($name, 'FIRST')) {
        return ['1ST', '1', 'FIRST', '1ST SEMESTER'];
    }
    if (str_contains($name, '2') || str_contains($name, 'SECOND')) {
        return ['2ND', '2', 'SECOND', '2ND SEMESTER'];
    }
    return ['SUMMER', '3', '3RD'];
}

function getCourses(PDO $pdo, int $semesterId): array
{
    $stmt = $pdo->prepare('SELECT semester_name FROM semesters WHERE id = ?');
    $stmt->execute([$semesterId]);
    $semesterName = (string)($stmt->fetchColumn() ?: '');
    $codes = semesterCodes($semesterName);
    $marks = implode(',', array_fill(0, count($codes), '?'));

    $sql = "
        SELECT DISTINCT
            sec.id AS section_id,
            sec.section_code,
            sec.capacity AS section_capacity,
            sub.id AS subject_id,
            sub.subject_code,
            sub.subject_name,
            sub.lecture_hours,
            sub.laboratory_hours,
            sub.room_type
        FROM sections sec
        INNER JOIN program_subjects ps
            ON ps.program_id = sec.program_id
            AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
        INNER JOIN subjects sub ON sub.id = ps.subject_id
        WHERE sec.status = 'ACTIVE'
          AND sub.status = 'ACTIVE'
          AND UPPER(COALESCE(ps.semester_number, '')) IN ($marks)
        ORDER BY sec.section_code, sub.subject_code
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($codes);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function adminSchedule(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT s.*, ts.day_of_week, ts.start_time, ts.end_time
        FROM schedules s
        INNER JOIN time_slots ts ON ts.id = s.time_slot_id
        WHERE s.id = ?
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function recordWorkflowHistory(PDO $pdo, int $scheduleId, string $action, int $userId, ?array $old, ?array $new): void
{
    $stmt = $pdo->prepare("
        INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $scheduleId,
        $action,
        $userId,
        $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        requireCsrf();
        $action = (string)($_POST['action'] ?? '');
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $semesterId = (int)($_POST['semester_id'] ?? 0);

        if ($action === 'generate') {
            if ($yearId <= 0 || $semesterId <= 0) {
                throw new RuntimeException('Choose an academic year and semester first.');
            }

            $courses = getCourses($pdo, $semesterId);
            if (!$courses) {
                throw new RuntimeException('No active curriculum subjects are mapped to active sections for this semester. Add the program subjects first.');
            }

            $instructors = $pdo->query("
                SELECT id, first_name, middle_name, last_name
                FROM instructors
                WHERE status = 'ACTIVE'
                ORDER BY last_name, first_name
            ")->fetchAll(PDO::FETCH_ASSOC);
            $instructorIds = array_map(static fn($r) => (int)$r['id'], $instructors);
            if (!$instructorIds) {
                throw new RuntimeException('Add at least one active instructor before generating a timetable.');
            }

            $slots = $pdo->query("
                SELECT id, day_of_week, start_time, end_time
                FROM time_slots
                WHERE status = 'AVAILABLE'
                ORDER BY CASE UPPER(day_of_week)
                    WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
                    WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6
                    WHEN 'SUNDAY' THEN 7 ELSE 8 END, start_time, id
            ")->fetchAll(PDO::FETCH_ASSOC);
            $rooms = $pdo->query("
                SELECT id, room_code, room_type, capacity, status
                FROM rooms
                WHERE status = 'AVAILABLE'
                ORDER BY room_code
            ")->fetchAll(PDO::FETCH_ASSOC);
            if (!$slots || !$rooms) {
                throw new RuntimeException('Add available time slots and rooms before generating a timetable.');
            }

            $pdo->beginTransaction();
            $periodStmt = $pdo->prepare("
                SELECT id, status
                FROM schedules
                WHERE academic_year_id = ? AND semester_id = ?
                FOR UPDATE
            ");
            $periodStmt->execute([$yearId, $semesterId]);
            $existingRows = $periodStmt->fetchAll(PDO::FETCH_ASSOC);
            $hasNonDraft = false;
            $hasDraft = false;
            foreach ($existingRows as $existingRow) {
                if (strtoupper((string)$existingRow['status']) === 'DRAFT') {
                    $hasDraft = true;
                } else {
                    $hasNonDraft = true;
                }
            }
            if ($hasNonDraft) {
                throw new RuntimeException('This academic period already has approved or published classes. Create a different period to generate a fresh timetable.');
            }
            if ($hasDraft && empty($_POST['replace_drafts'])) {
                throw new RuntimeException('Draft classes already exist for this period. Check “Replace existing drafts” to regenerate them.');
            }
            if ($hasDraft) {
                $delete = $pdo->prepare("
                    DELETE FROM schedules
                    WHERE academic_year_id = ? AND semester_id = ? AND status = 'DRAFT'
                ");
                $delete->execute([$yearId, $semesterId]);
            }

            $instructorById = [];
            foreach ($instructors as $instructor) {
                $instructorById[(int)$instructor['id']] = trim(
                    (string)$instructor['first_name'] . ' ' .
                    (string)($instructor['middle_name'] ?? '') . ' ' .
                    (string)$instructor['last_name']
                );
            }

            $assignments = $_POST['instructor'] ?? [];
            $occupied = [];
            $insertSql = "
                INSERT INTO schedules
                    (academic_year_id, semester_id, section_id, subject_id, instructor_id, room_id, time_slot_id, status, created_by)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?)
            ";
            $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
            if ($isPostgres) {
                $insertSql .= ' RETURNING id';
            }
            $insert = $pdo->prepare($insertSql);
            $inserted = 0;
            foreach ($courses as $course) {
                $sectionId = (int)$course['section_id'];
                $subjectId = (int)$course['subject_id'];
                $instructorId = (int)($assignments[$sectionId][$subjectId] ?? 0);
                if (!in_array($instructorId, $instructorIds, true)) {
                    throw new RuntimeException('Assign an active instructor to ' . $course['subject_code'] . ' for ' . $course['section_code'] . '.');
                }

                $lectureCount = max(0, (int)ceil((float)$course['lecture_hours']));
                $labCount = max(0, (int)ceil((float)$course['laboratory_hours']));
                $sessionTypes = array_merge(array_fill(0, $lectureCount, 'CLASS'), array_fill(0, $labCount, 'LAB'));
                if (!$sessionTypes) {
                    $sessionTypes = ['CLASS'];
                }

                foreach ($sessionTypes as $sessionNumber => $sessionType) {
                    $placed = false;
                    foreach ($slots as $slot) {
                        $slotDay = strtoupper((string)$slot['day_of_week']);
                        $slotStart = (string)$slot['start_time'];
                        $slotEnd = (string)$slot['end_time'];
                        $requiredRoomType = $sessionType === 'LAB'
                            ? 'LABORATORY'
                            : strtoupper((string)$course['room_type']);
                        $roomCandidates = array_values(array_filter($rooms, static function ($room) use ($requiredRoomType, $course, $sessionType): bool {
                            if ((int)$room['capacity'] < (int)$course['section_capacity']) {
                                return false;
                            }
                            $roomType = strtoupper((string)$room['room_type']);
                            $isLabRoom = str_contains($roomType, 'LAB');
                            if ($sessionType === 'LAB') {
                                return $isLabRoom;
                            }
                            if (str_contains($requiredRoomType, 'LAB')) {
                                return $isLabRoom;
                            }
                            return !$isLabRoom;
                        }));

                        foreach ($roomCandidates as $room) {
                            $candidate = [
                                'section_id' => $sectionId,
                                'subject_id' => $subjectId,
                                'instructor_id' => $instructorId,
                                'room_id' => (int)$room['id'],
                                'time_slot_id' => (int)$slot['id'],
                                'day_of_week' => $slotDay,
                                'start_time' => $slotStart,
                                'end_time' => $slotEnd
                            ];
                            if (getInstructorAvailabilityConflicts($pdo, $candidate)) {
                                continue;
                            }
                            $conflict = false;
                            foreach ($occupied as $current) {
                                if (conflictFor($candidate, $current)) {
                                    $conflict = true;
                                    break;
                                }
                            }
                            if ($conflict) {
                                continue;
                            }

                            $insert->execute([
                                $yearId,
                                $semesterId,
                                $sectionId,
                                $subjectId,
                                $instructorId,
                                (int)$room['id'],
                                (int)$slot['id'],
                                $userId
                            ]);
                            $newId = $isPostgres ? (int)$insert->fetchColumn() : (int)$pdo->lastInsertId();
                            $candidate['id'] = $newId;
                            $candidate['status'] = 'DRAFT';
                            $occupied[] = $candidate;
                            recordWorkflowHistory($pdo, $newId, 'GENERATED', $userId, null, $candidate);
                            $inserted++;
                            $placed = true;
                            break 2;
                        }
                    }
                    if (!$placed) {
                        throw new RuntimeException(
                            'Unable to place ' . $course['subject_code'] . ' (' . $sessionType . ' session ' .
                            ($sessionNumber + 1) . ') for ' . $course['section_code'] .
                            '. Check instructor availability, room capacity/type, and open time slots.'
                        );
                    }
                }
            }

            syncScheduleConflicts($pdo);
            $pdo->commit();
            flash($inserted . ' draft class meeting(s) generated. Review the conflicts, approve the schedule, then publish it.');
        }

        if ($action === 'approve' || $action === 'publish') {
            if ($yearId <= 0 || $semesterId <= 0) {
                throw new RuntimeException('Choose an academic year and semester first.');
            }
            $pdo->beginTransaction();
            syncScheduleConflicts($pdo);
            $conflicts = $pdo->prepare("
                SELECT COUNT(*)
                FROM schedule_conflicts sc
                INNER JOIN schedules s ON s.id = sc.schedule_id
                WHERE s.academic_year_id = ? AND s.semester_id = ?
                  AND sc.status = 'OPEN'
            ");
            $conflicts->execute([$yearId, $semesterId]);
            if ((int)$conflicts->fetchColumn() > 0) {
                throw new RuntimeException('Resolve every open conflict for this period before approving or publishing it.');
            }

            $currentStatus = $action === 'approve' ? 'DRAFT' : 'APPROVED';
            $nextStatus = $action === 'approve' ? 'APPROVED' : 'PUBLISHED';
            $update = $pdo->prepare("
                UPDATE schedules
                SET status = ?,
                    approved_by = CASE WHEN ? = 'APPROVED' THEN ? ELSE approved_by END,
                    approved_at = CASE WHEN ? = 'APPROVED' THEN CURRENT_TIMESTAMP ELSE approved_at END,
                    published_at = CASE WHEN ? = 'PUBLISHED' THEN CURRENT_TIMESTAMP ELSE published_at END
                WHERE academic_year_id = ? AND semester_id = ? AND status = ?
            ");
            $update->execute([
                $nextStatus,
                $nextStatus,
                $userId,
                $nextStatus,
                $nextStatus,
                $yearId,
                $semesterId,
                $currentStatus
            ]);
            $changed = $update->rowCount();
            if ($changed === 0) {
                throw new RuntimeException($action === 'approve'
                    ? 'There are no draft classes to approve.'
                    : 'There are no approved classes to publish.');
            }

            $historyStmt = $pdo->prepare("
                SELECT id FROM schedules
                WHERE academic_year_id = ? AND semester_id = ? AND status = ?
            ");
            $historyStmt->execute([$yearId, $semesterId, $nextStatus]);
            foreach ($historyStmt->fetchAll(PDO::FETCH_COLUMN) as $scheduleId) {
                recordWorkflowHistory(
                    $pdo,
                    (int)$scheduleId,
                    $action === 'approve' ? 'APPROVED' : 'PUBLISHED',
                    $userId,
                    ['status' => $currentStatus],
                    ['status' => $nextStatus]
                );
            }
            $pdo->commit();
            flash($changed . ' class meeting(s) ' . strtolower($nextStatus) . ' successfully.');
        }

        if ($action === 'review_request') {
            $requestId = (int)($_POST['request_id'] ?? 0);
            $decision = strtoupper((string)($_POST['decision'] ?? ''));
            $remarks = trim((string)($_POST['review_remarks'] ?? ''));
            if ($requestId <= 0 || !in_array($decision, ['APPROVED', 'REJECTED'], true)) {
                throw new RuntimeException('Select a valid change request and decision.');
            }

            $pdo->beginTransaction();
            $requestStmt = $pdo->prepare("
                SELECT cr.*, s.academic_year_id, s.semester_id, s.section_id, s.subject_id,
                       s.instructor_id, s.room_id, s.time_slot_id, s.status AS schedule_status,
                       oldslot.day_of_week AS old_day, oldslot.start_time AS old_start, oldslot.end_time AS old_end
                FROM schedule_change_requests cr
                INNER JOIN schedules s ON s.id = cr.schedule_id
                INNER JOIN time_slots oldslot ON oldslot.id = s.time_slot_id
                WHERE cr.id = ? AND cr.status = 'PENDING'
                FOR UPDATE
            ");
            $requestStmt->execute([$requestId]);
            $request = $requestStmt->fetch(PDO::FETCH_ASSOC);
            if (!$request) {
                throw new RuntimeException('That request is no longer pending.');
            }

            if ($decision === 'APPROVED' && ($request['proposed_room_id'] !== null || $request['proposed_time_slot_id'] !== null)) {
                $roomId = $request['proposed_room_id'] === null ? (int)$request['room_id'] : (int)$request['proposed_room_id'];
                $timeSlotId = $request['proposed_time_slot_id'] === null ? (int)$request['time_slot_id'] : (int)$request['proposed_time_slot_id'];
                $newSlotStmt = $pdo->prepare('SELECT day_of_week, start_time, end_time, status FROM time_slots WHERE id = ?');
                $newSlotStmt->execute([$timeSlotId]);
                $newSlot = $newSlotStmt->fetch(PDO::FETCH_ASSOC);
                $roomStmt = $pdo->prepare('SELECT status, capacity, room_type FROM rooms WHERE id = ?');
                $roomStmt->execute([$roomId]);
                $newRoom = $roomStmt->fetch(PDO::FETCH_ASSOC);
                $requirementsStmt = $pdo->prepare("
                    SELECT sec.capacity AS section_capacity, sub.room_type AS subject_room_type
                    FROM sections sec CROSS JOIN subjects sub
                    WHERE sec.id = ? AND sub.id = ?
                ");
                $requirementsStmt->execute([(int)$request['section_id'], (int)$request['subject_id']]);
                $requirements = $requirementsStmt->fetch(PDO::FETCH_ASSOC);
                if (!$newSlot || $newSlot['status'] !== 'AVAILABLE' || !$newRoom || $newRoom['status'] !== 'AVAILABLE' || !$requirements) {
                    throw new RuntimeException('The proposed time or room is no longer available.');
                }
                $roomIsLab = str_contains(strtoupper((string)$newRoom['room_type']), 'LAB');
                $subjectNeedsLab = str_contains(strtoupper((string)$requirements['subject_room_type']), 'LAB');
                if ((int)$newRoom['capacity'] < (int)$requirements['section_capacity'] || $roomIsLab !== $subjectNeedsLab) {
                    throw new RuntimeException('The proposed room does not match the section capacity or subject room type.');
                }
                if (getInstructorAvailabilityConflicts($pdo, [
                    'instructor_id' => (int)$request['instructor_id'],
                    'day_of_week' => $newSlot['day_of_week'],
                    'start_time' => $newSlot['start_time'],
                    'end_time' => $newSlot['end_time']
                ])) {
                    throw new RuntimeException('The instructor is not available during the proposed time.');
                }
                $conflictStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM schedules s
                    INNER JOIN time_slots ts ON ts.id = s.time_slot_id
                    WHERE s.id <> ?
                      AND s.academic_year_id = ? AND s.semester_id = ?
                      AND s.status <> 'REJECTED'
                      AND UPPER(ts.day_of_week) = UPPER(?)
                      AND ts.start_time < ? AND ts.end_time > ?
                      AND (s.instructor_id = ? OR s.room_id = ? OR s.section_id = ?)
                ");
                $conflictStmt->execute([
                    (int)$request['schedule_id'],
                    (int)$request['academic_year_id'],
                    (int)$request['semester_id'],
                    $newSlot['day_of_week'],
                    $newSlot['end_time'],
                    $newSlot['start_time'],
                    (int)$request['instructor_id'],
                    $roomId,
                    (int)$request['section_id']
                ]);
                if ((int)$conflictStmt->fetchColumn() > 0) {
                    throw new RuntimeException('The proposed change conflicts with another approved or published class.');
                }
                $updateSchedule = $pdo->prepare('UPDATE schedules SET room_id = ?, time_slot_id = ? WHERE id = ?');
                $updateSchedule->execute([$roomId, $timeSlotId, (int)$request['schedule_id']]);
                recordWorkflowHistory(
                    $pdo,
                    (int)$request['schedule_id'],
                    'CHANGE_REQUEST_APPROVED',
                    $userId,
                    ['room_id' => (int)$request['room_id'], 'time_slot_id' => (int)$request['time_slot_id']],
                    ['room_id' => $roomId, 'time_slot_id' => $timeSlotId]
                );
            }

            $updateRequest = $pdo->prepare("
                UPDATE schedule_change_requests
                SET status = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, review_remarks = ?
                WHERE id = ? AND status = 'PENDING'
            ");
            $updateRequest->execute([$decision, $userId, $remarks !== '' ? $remarks : null, $requestId]);
            $pdo->commit();
            flash('Schedule change request ' . strtolower($decision) . '.');
        }

        throw new RuntimeException('Choose a valid schedule workflow action.');
    } catch (Throwable $error) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash($error->getMessage(), 'error');
    }
}

$flashData = $_SESSION['schedule_workflow_flash'] ?? null;
unset($_SESSION['schedule_workflow_flash']);

$years = $pdo->query("
    SELECT id, academic_year, status
    FROM academic_years
    ORDER BY CASE WHEN status = 'ACTIVE' THEN 0 ELSE 1 END, academic_year DESC
")->fetchAll(PDO::FETCH_ASSOC);
$semesters = $pdo->query("
    SELECT id, semester_name, status
    FROM semesters
    ORDER BY CASE WHEN status = 'ACTIVE' THEN 0 ELSE 1 END, id
")->fetchAll(PDO::FETCH_ASSOC);

$activeYearId = 0;
foreach ($years as $year) {
    if (strtoupper((string)$year['status']) === 'ACTIVE') {
        $activeYearId = (int)$year['id'];
        break;
    }
}
$activeSemesterId = 0;
foreach ($semesters as $semester) {
    if (strtoupper((string)$semester['status']) === 'ACTIVE') {
        $activeSemesterId = (int)$semester['id'];
        break;
    }
}
$selectedYearId = (int)($_GET['academic_year_id'] ?? $activeYearId);
$selectedSemesterId = (int)($_GET['semester_id'] ?? $activeSemesterId);

$courses = $selectedSemesterId > 0 ? getCourses($pdo, $selectedSemesterId) : [];
$instructors = $pdo->query("
    SELECT id, first_name, middle_name, last_name
    FROM instructors
    WHERE status = 'ACTIVE'
    ORDER BY last_name, first_name
")->fetchAll(PDO::FETCH_ASSOC);

$scheduleStmt = $pdo->prepare("
    SELECT s.id, s.status, s.section_id, s.subject_id, s.instructor_id, s.room_id,
           sec.section_code, sub.subject_code, sub.subject_name,
           CONCAT(i.first_name, ' ', CONCAT(COALESCE(i.middle_name, ''), ' '), i.last_name) AS instructor_name,
           r.room_code, ts.day_of_week, ts.start_time, ts.end_time
    FROM schedules s
    INNER JOIN sections sec ON sec.id = s.section_id
    INNER JOIN subjects sub ON sub.id = s.subject_id
    INNER JOIN instructors i ON i.id = s.instructor_id
    INNER JOIN rooms r ON r.id = s.room_id
    INNER JOIN time_slots ts ON ts.id = s.time_slot_id
    WHERE s.academic_year_id = ? AND s.semester_id = ?
    ORDER BY sec.section_code, CASE UPPER(ts.day_of_week)
        WHEN 'MONDAY' THEN 1 WHEN 'TUESDAY' THEN 2 WHEN 'WEDNESDAY' THEN 3
        WHEN 'THURSDAY' THEN 4 WHEN 'FRIDAY' THEN 5 WHEN 'SATURDAY' THEN 6 ELSE 7 END,
        ts.start_time, sub.subject_code
");
$scheduleStmt->execute([$selectedYearId, $selectedSemesterId]);
$schedules = $scheduleStmt->fetchAll(PDO::FETCH_ASSOC);

$pendingRequests = $pdo->query("
    SELECT cr.id, cr.reason, cr.proposed_room_id, cr.proposed_time_slot_id, cr.created_at,
           s.id AS schedule_id, s.status AS schedule_status, sec.section_code,
           sub.subject_code, sub.subject_name,
           CONCAT(i.first_name, ' ', COALESCE(i.middle_name || ' ', ''), i.last_name) AS instructor_name,
           oldroom.room_code AS current_room, oldslot.day_of_week AS current_day,
           oldslot.start_time AS current_start, oldslot.end_time AS current_end,
           proposedroom.room_code AS proposed_room,
           proposedslot.day_of_week AS proposed_day,
           proposedslot.start_time AS proposed_start,
           proposedslot.end_time AS proposed_end
    FROM schedule_change_requests cr
    INNER JOIN schedules s ON s.id = cr.schedule_id
    INNER JOIN sections sec ON sec.id = s.section_id
    INNER JOIN subjects sub ON sub.id = s.subject_id
    INNER JOIN instructors i ON i.id = s.instructor_id
    INNER JOIN rooms oldroom ON oldroom.id = s.room_id
    INNER JOIN time_slots oldslot ON oldslot.id = s.time_slot_id
    LEFT JOIN rooms proposedroom ON proposedroom.id = cr.proposed_room_id
    LEFT JOIN time_slots proposedslot ON proposedslot.id = cr.proposed_time_slot_id
    WHERE cr.status = 'PENDING'
    ORDER BY cr.created_at
")->fetchAll(PDO::FETCH_ASSOC);

$conflictStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM schedule_conflicts sc
    INNER JOIN schedules s ON s.id = sc.schedule_id
    WHERE s.academic_year_id = ? AND s.semester_id = ? AND sc.status = 'OPEN'
");
$conflictStmt->execute([$selectedYearId, $selectedSemesterId]);
$openConflicts = (int)$conflictStmt->fetchColumn();

$counts = ['DRAFT' => 0, 'APPROVED' => 0, 'PUBLISHED' => 0];
foreach ($schedules as $schedule) {
    $status = strtoupper((string)$schedule['status']);
    if (isset($counts[$status])) {
        $counts[$status]++;
    }
}
$csrf = e($_SESSION['csrf_token']);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Schedule Workflow | PITA Smart Scheduler</title>
<style>
:root{font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:#14213d;background:#f4f7fc;font-size:15px}
*{box-sizing:border-box}body{margin:0;background:#f4f7fc}a{color:#143da8;text-decoration:none}a:hover{text-decoration:underline}
header{background:#fff;border-bottom:1px solid #dce4f0;padding:15px clamp(16px,4vw,48px);display:flex;align-items:center;justify-content:space-between;gap:16px;position:sticky;top:0;z-index:2}
.brand{font-weight:750;color:#14213d}.nav{display:flex;gap:16px;align-items:center;flex-wrap:wrap}.nav a{font-size:14px}
main{max-width:1220px;margin:26px auto;padding:0 18px 48px}.heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;flex-wrap:wrap}h1{margin:0 0 6px;font-size:28px}h2{font-size:19px;margin:0 0 14px}p{color:#66758c;line-height:1.55}.card{background:#fff;border:1px solid #e1e8f2;border-radius:14px;padding:20px;margin:18px 0;box-shadow:0 4px 18px rgba(24,49,86,.04)}
.grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.metric{border-radius:12px;background:#f5f8ff;padding:15px}.metric b{font-size:24px;display:block;color:#102c83}.metric span{font-size:13px;color:#62718b}
label{display:block;font-size:13px;font-weight:650;margin:0 0 6px}select,input,textarea{font:inherit;width:100%;border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#fff;color:#17243a}textarea{min-height:80px;resize:vertical}.fields{display:grid;grid-template-columns:1fr 1fr;gap:12px}.button{border:0;border-radius:8px;padding:10px 15px;background:#102887;color:#fff;font-weight:650;cursor:pointer}.button:hover{background:#0a1d68}.button.secondary{background:#e8eef8;color:#13264a}.button.danger{background:#b52c39}.actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.notice{border-radius:9px;padding:12px 14px;margin:14px 0}.notice.success{background:#e5f7ee;color:#135b39}.notice.error{background:#fde9e8;color:#8a1c22}.warning{color:#a44b00}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;min-width:760px}th,td{text-align:left;padding:10px 9px;border-bottom:1px solid #edf0f5;vertical-align:top;font-size:13px}th{color:#52627a;background:#f8faff;font-weight:700}.badge{display:inline-block;padding:4px 8px;border-radius:999px;background:#e9efff;color:#193d9a;font-size:12px;font-weight:700}.badge.DRAFT{background:#fff1d6;color:#8a5200}.badge.APPROVED{background:#e3f7ee;color:#176342}.badge.PUBLISHED{background:#dce8ff;color:#173b9b}.muted{color:#6c7a90;font-size:13px}.inline-check{display:flex;gap:8px;align-items:center;font-weight:500}.inline-check input{width:auto}.course-select{min-width:170px}.section-block{margin:16px 0}.request{background:#fafcff;border:1px solid #e6ebf2;border-radius:10px;padding:14px;margin:12px 0}
@media(max-width:740px){.grid,.fields{grid-template-columns:1fr}.nav{gap:9px}header{align-items:flex-start}.card{padding:15px}}
</style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../assets/css/admin-theme.css" rel="stylesheet">
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main">
  <div class="heading">
    <div><h1>Schedule workflow</h1><p>Generate a draft, resolve conflicts, review it, then approve and publish it for student and instructor access.</p></div>
  </div>
  <?php if ($flashData): ?>
    <div class="notice <?= e($flashData['type'] === 'error' ? 'error' : 'success') ?>" role="status"><?= e($flashData['message']) ?></div>
  <?php endif; ?>

  <section class="grid" aria-label="Schedule status">
    <div class="metric"><b><?= $counts['DRAFT'] ?></b><span>Draft meetings</span></div>
    <div class="metric"><b><?= $counts['APPROVED'] ?></b><span>Approved meetings</span></div>
    <div class="metric"><b><?= $counts['PUBLISHED'] ?></b><span>Published meetings · <?= $openConflicts ?> open conflicts</span></div>
  </section>

  <section class="card">
    <h2>1. Select the academic period</h2>
    <form method="get" class="fields">
      <div><label for="academic_year_id">Academic year</label><select name="academic_year_id" id="academic_year_id" required>
        <?php foreach ($years as $year): ?><option value="<?= (int)$year['id'] ?>" <?= (int)$year['id'] === $selectedYearId ? 'selected' : '' ?>><?= e($year['academic_year']) ?><?= strtoupper((string)$year['status']) === 'ACTIVE' ? ' · Active' : '' ?></option><?php endforeach; ?>
      </select></div>
      <div><label for="semester_id">Semester</label><select name="semester_id" id="semester_id" required>
        <?php foreach ($semesters as $semester): ?><option value="<?= (int)$semester['id'] ?>" <?= (int)$semester['id'] === $selectedSemesterId ? 'selected' : '' ?>><?= e($semester['semester_name']) ?><?= strtoupper((string)$semester['status']) === 'ACTIVE' ? ' · Active' : '' ?></option><?php endforeach; ?>
      </select></div>
      <div class="actions"><button class="button secondary" type="submit">Load period</button></div>
    </form>
  </section>

  <section class="card">
    <h2>2. Generate a proposed timetable</h2>
    <p>The generator uses each section’s curriculum, the subject’s lecture/laboratory hours, active instructors, available rooms, and available time slots. Assign an instructor to every course before generating.</p>
    <?php if (!$courses): ?>
      <div class="notice error">No matching curriculum subjects were found for this period. Check active sections and program subject mappings.</div>
    <?php elseif (!$instructors): ?>
      <div class="notice error">No active instructors are available. <a href="instructors.php">Manage instructors</a>.</div>
    <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="generate">
      <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>">
      <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
      <?php $previousSection = ''; foreach ($courses as $course): ?>
        <?php if ($previousSection !== (string)$course['section_code']): $previousSection = (string)$course['section_code']; ?>
          <div class="section-block"><h3><?= e($course['section_code']) ?></h3>
          <div class="table-wrap"><table><thead><tr><th>Subject</th><th>Lecture hours</th><th>Lab hours</th><th>Instructor assignment</th></tr></thead><tbody>
        <?php endif; ?>
          <tr>
            <td><?= e($course['subject_code']) ?> · <?= e($course['subject_name']) ?></td>
            <td><?= e($course['lecture_hours']) ?></td>
            <td><?= e($course['laboratory_hours']) ?></td>
            <td><select class="course-select" name="instructor[<?= (int)$course['section_id'] ?>][<?= (int)$course['subject_id'] ?>]" required>
              <option value="">Choose instructor</option>
              <?php foreach ($instructors as $instructor): ?>
                <option value="<?= (int)$instructor['id'] ?>"><?= e(trim($instructor['first_name'] . ' ' . ($instructor['middle_name'] ?? '') . ' ' . $instructor['last_name'])) ?></option>
              <?php endforeach; ?>
            </select></td>
          </tr>
        <?php
          $nextCourse = $courses[array_search($course, $courses, true) + 1] ?? null;
          if (!$nextCourse || (string)$nextCourse['section_code'] !== $previousSection):
        ?>
          </tbody></table></div></div>
        <?php endif; ?>
      <?php endforeach; ?>
      <label class="inline-check"><input type="checkbox" name="replace_drafts" value="1"> Replace existing draft meetings for this period</label>
      <p class="muted">Approved or published periods cannot be replaced. The generated timetable remains a draft until approved.</p>
      <button class="button" type="submit">Generate draft timetable</button>
    </form>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>3. Review, approve, and publish</h2>
    <p>Review draft meetings and the conflict report before approval. Publishing makes this period’s approved schedule visible to instructors and students.</p>
    <?php if ($openConflicts > 0): ?><div class="notice error"><?= $openConflicts ?> open conflict(s) must be resolved before approval or publication. <a href="conflicts.php">Open conflict detection</a>.</div><?php endif; ?>
    <div class="actions">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="approve">
        <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
        <button class="button" type="submit" <?= $openConflicts > 0 ? 'disabled' : '' ?>>Approve all draft meetings</button>
      </form>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="publish">
        <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
        <button class="button secondary" type="submit" <?= $openConflicts > 0 ? 'disabled' : '' ?>>Publish approved meetings</button>
      </form>
      <a class="button secondary" href="conflicts.php">Review conflicts</a>
      <a class="button secondary" href="schedules.php">Revise schedule entries</a>
    </div>
    <div class="table-wrap"><table><thead><tr><th>Section</th><th>Subject</th><th>Instructor</th><th>Room</th><th>Day and time</th><th>Status</th></tr></thead><tbody>
    <?php if (!$schedules): ?><tr><td colspan="6" class="muted">No schedule meetings found for this period.</td></tr><?php endif; ?>
    <?php foreach ($schedules as $schedule): ?>
      <tr><td><?= e($schedule['section_code']) ?></td><td><?= e($schedule['subject_code']) ?> · <?= e($schedule['subject_name']) ?></td><td><?= e($schedule['instructor_name']) ?></td><td><?= e($schedule['room_code']) ?></td><td><?= e(ucfirst(strtolower((string)$schedule['day_of_week']))) ?> <?= e(substr((string)$schedule['start_time'], 0, 5)) ?>–<?= e(substr((string)$schedule['end_time'], 0, 5)) ?></td><td><span class="badge <?= e(strtoupper((string)$schedule['status'])) ?>"><?= e($schedule['status']) ?></span></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>

  <section class="card">
    <h2>Instructor schedule change requests</h2>
    <?php if (!$pendingRequests): ?><p class="muted">There are no pending requests.</p><?php endif; ?>
    <?php foreach ($pendingRequests as $request): ?>
      <article class="request">
        <strong><?= e($request['instructor_name']) ?> · <?= e($request['subject_code']) ?> · <?= e($request['section_code']) ?></strong>
        <p><?= e($request['reason']) ?></p>
        <p class="muted">Current: <?= e($request['current_day']) ?> <?= e(substr((string)$request['current_start'], 0, 5)) ?>–<?= e(substr((string)$request['current_end'], 0, 5)) ?>, <?= e($request['current_room']) ?>
          <?php if ($request['proposed_day'] || $request['proposed_room']): ?> · Proposed: <?= e($request['proposed_day'] ?: $request['current_day']) ?> <?= e(substr((string)($request['proposed_start'] ?: $request['current_start']), 0, 5)) ?>–<?= e(substr((string)($request['proposed_end'] ?: $request['current_end']), 0, 5)) ?>, <?= e($request['proposed_room'] ?: $request['current_room']) ?><?php endif; ?>
        </p>
        <form method="post" class="actions">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="review_request"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
          <input type="text" name="review_remarks" placeholder="Review note (optional)" aria-label="Review note">
          <button class="button" name="decision" value="APPROVED">Approve request</button>
          <button class="button danger" name="decision" value="REJECTED">Reject request</button>
        </form>
      </article>
    <?php endforeach; ?>
  </section>
</main>
<footer id="footer" class="footer">
  <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
  <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<script src="../js/main.js"></script>
</body>
</html>
