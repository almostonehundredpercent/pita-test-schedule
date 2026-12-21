<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';
require_once __DIR__ . '/faculty-assignments.php';
require_once __DIR__ . '/schedule_optimizer_data.php';
require_once __DIR__ . '/schedule_workflow_persistence.php';
require_once __DIR__ . '/schedule_workflow_moves.php';



function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function scheduleTimeLabel(mixed $value): string
{
    $time = substr(trim((string)$value), 0, 8);
    foreach (['!H:i:s', '!H:i'] as $format) {
        $parsed = DateTimeImmutable::createFromFormat($format, $time);
        if ($parsed !== false && DateTimeImmutable::getLastErrors() === false) {
            return $parsed->format('g:i A');
        }
    }

    return (string)$value;
}

function scheduleCohort(string $sectionCode): array
{
    static $palette = [
        '1A' => ['label' => '1st year · Block A', 'color' => '#AD424E', 'bg' => '#EFD5D9', 'ink' => '#743D42'],
        '1B' => ['label' => '1st year · Block B', 'color' => '#9E792E', 'bg' => '#EFE2BA', 'ink' => '#665528'],
        '1C' => ['label' => '1st year · Block C', 'color' => '#4B67AC', 'bg' => '#D6DFF4', 'ink' => '#40517F'],
        '1D' => ['label' => '1st year · Block D', 'color' => '#337E58', 'bg' => '#D1E8D9', 'ink' => '#315E49'],
        '2A' => ['label' => '2nd year · Block A', 'color' => '#B66538', 'bg' => '#F2DCCB', 'ink' => '#784C33'],
        '2B' => ['label' => '2nd year · Block B', 'color' => '#7352A9', 'bg' => '#E5D8F3', 'ink' => '#594676'],
        '2C' => ['label' => '2nd year · Block C', 'color' => '#327E94', 'bg' => '#D0E8EE', 'ink' => '#305D68'],
        '2D' => ['label' => '2nd year · Block D', 'color' => '#9B477F', 'bg' => '#EFD5E7', 'ink' => '#6D3E59'],
        '3A' => ['label' => '3rd year · Block A', 'color' => '#688337', 'bg' => '#E1E9C8', 'ink' => '#4D5C33'],
        '3B' => ['label' => '3rd year · Block B', 'color' => '#247E72', 'bg' => '#CDE8E0', 'ink' => '#2F5D53'],
        '3C' => ['label' => '3rd year · Block C', 'color' => '#3877B1', 'bg' => '#D1E3F4', 'ink' => '#31577E'],
        '3D' => ['label' => '3rd year · Block D', 'color' => '#AE4B70', 'bg' => '#F2D8E2', 'ink' => '#773C51'],
        '4A' => ['label' => '4th year · Block A', 'color' => '#8952A3', 'bg' => '#EAD8F1', 'ink' => '#654775'],
        '4B' => ['label' => '4th year · Block B', 'color' => '#B48336', 'bg' => '#F1E2BD', 'ink' => '#6C552A'],
        '4C' => ['label' => '4th year · Block C', 'color' => '#B55C50', 'bg' => '#F3DAD3', 'ink' => '#774740'],
        '4D' => ['label' => '4th year · Block D', 'color' => '#53609E', 'bg' => '#D9DFF0', 'ink' => '#424C77'],
    ];

    if (preg_match('/(?:^|[-\s])([1-4])[-\s]?([A-Z])$/', strtoupper(trim($sectionCode)), $matches)) {
        $key = $matches[1] . $matches[2];
        if (isset($palette[$key])) {
            $palette[$key]['key'] = $key;
            return $palette[$key];
        }
    }

    return ['key' => 'other', 'label' => 'Other section', 'color' => '#64748b', 'bg' => '#f8fafc', 'ink' => '#334155'];
}

function flash(string $message, string $type = 'success'): never
{
    $_SESSION['schedule_workflow_flash'] = ['message' => $message, 'type' => $type];
    $period = [];
    foreach (['academic_year_id', 'semester_id'] as $key) {
        $id = (int)($_POST[$key] ?? 0);
        if ($id > 0) {
            $period[$key] = $id;
        }
    }
    header('Location: schedule-workflow.php' . ($period ? '?' . http_build_query($period) : ''));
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

function getWorkflowReadiness(PDO $pdo, string $semesterName): array
{
    $codes = semesterCodes($semesterName);
    $marks = implode(',', array_fill(0, count($codes), '?'));

    $sql = "
        SELECT COUNT(*) AS course_count, COUNT(DISTINCT section_id) AS section_count,
               EXISTS (SELECT 1 FROM instructors WHERE status = 'ACTIVE') AS has_instructors
        FROM (
            SELECT DISTINCT sec.id AS section_id, sub.id AS subject_id
            FROM sections sec
            INNER JOIN programs p ON p.id=sec.program_id AND p.status='ACTIVE'
            INNER JOIN program_subjects ps
                ON ps.program_id = sec.program_id
                AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
            INNER JOIN subjects sub ON sub.id = ps.subject_id
            WHERE sec.status = 'ACTIVE'
              AND sub.status = 'ACTIVE'
              AND UPPER(TRIM(ps.semester_number)) IN ($marks)
        ) course_assignments
    ";
    $options = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
        ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
        : [];
    $stmt = $pdo->prepare($sql, $options);
    $stmt->execute($codes);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function adminSchedule(PDO $pdo, int $id): ?array
{
    return adminScheduleRows($pdo, 0, 0, $id)[0] ?? null;
}

function adminScheduleRows(PDO $pdo, int $yearId, int $semesterId, ?int $id = null): array
{
    $where = $id === null ? 's.academic_year_id = ? AND s.semester_id = ?' : 's.id = ?';
    $stmt = $pdo->prepare("
        SELECT s.*, ts.day_of_week, ts.start_time, ts.end_time,
               sec.capacity AS section_capacity, sec.section_code, sub.room_type AS subject_room_type
        FROM schedules s
        INNER JOIN time_slots ts ON ts.id = s.time_slot_id
        INNER JOIN sections sec ON sec.id = s.section_id
        INNER JOIN subjects sub ON sub.id = s.subject_id
        WHERE $where
    ");
    $stmt->execute($id === null ? [$yearId, $semesterId] : [$id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Recheck the current curriculum and resources even if a draft was created before a setup change.
function verifyDraftForPublication(PDO $pdo, int $year, int $semester): void
{
    $input = loadScheduleOptimizationInput($pdo, $year, $semester);
    if ($input['preflight_errors']) throw new RuntimeException($input['preflight_errors'][0]);
    $pending = [];
    foreach ($input['demands'] as $d) {
        $pending[$d['section_id']][$d['subject_id']][$d['required_room_type']][$d['duration_minutes']][] = $d;
    }
    $state = [
        'placements'=>[],
        'instructor_availability'=>array_map(static fn($i)=>$i['availability'],$input['instructors']),
        'room_availability'=>array_map(static fn($r)=>$r['availability'],$input['rooms']),
    ];
    foreach (adminScheduleRows($pdo,$year,$semester) as $row) {
        if (!in_array($row['status'],['DRAFT','APPROVED','PUBLISHED'],true)) continue;
        foreach ($input['blocked_slots'][strtoupper($row['day_of_week'])] ?? [] as $closed) {
            if (scheduleIntervalsOverlap($row,$closed)) throw new RuntimeException($row['section_code'].' overlaps a closed time slot. Move the class before publishing.');
        }
        $room = $input['rooms'][$row['room_id']] ?? null;
        $type = str_contains(strtoupper($room['type'] ?? ''),'LAB') ? 'LABORATORY' : 'CLASSROOM';
        $minutes = scheduleTimeMinutes($row['end_time']) - scheduleTimeMinutes($row['start_time']);
        $matches = &$pending[$row['section_id']][$row['subject_id']][$type][$minutes];
        if (!$room || !$matches) throw new RuntimeException($row['section_code'].' has a room or class outside the current requirements. Review the draft.');
        $demand = array_pop($matches);
        unset($matches);
        $teacher = (int)$row['instructor_id'];
        $label = $row['section_code'].' / '.$demand['subject_code'];
        if (!in_array($teacher,$demand['instructor_ids'],true)) throw new RuntimeException($label.' requires a qualified instructor. Check Faculty Teaching Assignments.');
        $candidate = $row + $demand + ['room_capacity'=>$room['capacity'],'room_type'=>$room['type']];
        [$hours] = instructorAvailabilityForClass($state['instructor_availability'][$teacher],$candidate);
        if (!scheduleAvailabilityAllows($hours,$candidate,true) || !scheduleCandidateFits($candidate,$state)) {
            throw new RuntimeException($label.' no longer fits the block, room or instructor schedule. Review the draft.');
        }
        $state['placements'][] = $candidate;
    }
    if (count($state['placements']) !== count($input['demands'])) {
        throw new RuntimeException('The draft is missing required meetings. Complete the timetable before publishing.');
    }
}

function recordWorkflowHistory(PDO $pdo, int $scheduleId, string $action, int $userId, ?array $old, ?array $new): void
{
    static $statement = null;
    static $statementConnection = null;
    if ($statement === null || $statementConnection !== $pdo) {
        $statement = $pdo->prepare("
            INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data)
            VALUES (?, ?, ?, ?, ?)
        ");
        $statementConnection = $pdo;
    }
    $statement->execute([
        $scheduleId,
        $action,
        $userId,
        $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ]);
}

$officialRoomCodeOrder = $pdo->query("SELECT UPPER(TRIM(room_code)) FROM rooms WHERE UPPER(status)='AVAILABLE' AND UPPER(TRIM(room_code)) NOT IN ('AVR','LIBRARY')")->fetchAll(PDO::FETCH_COLUMN);
$officialRoomCodeSet = array_fill_keys($officialRoomCodeOrder, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        requireCsrf();
        $action = (string)($_POST['action'] ?? '');
        $userId = (int)($_SESSION['user_id'] ?? 0);
        $yearId = (int)($_POST['academic_year_id'] ?? 0);
        $semesterId = (int)($_POST['semester_id'] ?? 0);

        if ($action==='select_term') {
            $requested = $_POST['planning_term'] ?? '';
            $valid = $requested==='';
            foreach (schedulingCalendar($pdo) as $row) {
                if (calendarKey($row)===$requested && $row['start_date']>schoolDate() && $row['year_status']!=='CLOSED') $valid=true;
            }
            if (!$valid) throw new RuntimeException('Choose an upcoming semester from the calendar.');
            $_SESSION['planning_term']=$requested;
            unset($_SESSION['workflow_bulk_plan']);
            flash($requested ? 'Planning a future draft. The current timetable is unchanged.' : 'Returned to the school calendar.');
        }
        $term = workingSchedulingTerm($pdo);
        if (!empty($term['planning']) && in_array($action,['approve','publish','approve_publish'],true)) {
            throw new RuntimeException('This is a future draft. Publish when the semester begins.');
        }
        if (!$term || $yearId !== (int)$term['year_id'] || $semesterId !== (int)$term['semester_id']) {
            throw new RuntimeException('The active term changed. Reload the timetable before saving.');
        }
        if (in_array($action, ['generate', 'add_missing'], true)) {
            $addMissing = $action === 'add_missing';
            if ($yearId <= 0 || $semesterId <= 0) {
                throw new RuntimeException('Choose an academic year and semester first.');
            }

            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }
            if (!$addMissing && !empty($_POST['replace_drafts'])) {
                checkTimetableRevision($pdo,$yearId,$semesterId,(string)($_POST['revision'] ?? ''));
            }
            $periodStmt = $pdo->prepare("SELECT id, status FROM schedules WHERE academic_year_id = ? AND semester_id = ? FOR UPDATE");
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
            if ($hasNonDraft && !$addMissing) {
                throw new RuntimeException('This academic period already has approved or published classes. Create a different period to generate a fresh timetable.');
            }
            if (!$addMissing && $hasDraft && empty($_POST['replace_drafts'])) {
                throw new RuntimeException('Draft classes already exist for this period. Check “Replace existing draft meetings” to regenerate them.');
            }

            $input = loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
            $unmapped = [];
            if ($addMissing) {
                $unmapped = array_values(array_filter($input['preflight_errors'], static fn(string $error): bool =>
                    str_ends_with($error, 'has no active curriculum subjects mapped for this semester.')
                ));
                $input['preflight_errors'] = array_diff($input['preflight_errors'], $unmapped);
                $input['allow_partial'] = true;
            }
            if ($input['preflight_errors']) {
                throw new RuntimeException('Check the curriculum and block headcounts first: ' . implode(' ', array_slice($input['preflight_errors'], 0, 4)));
            }
            if ($addMissing) {
                $bookings = $pdo->prepare("
                    SELECT s.section_id, s.subject_id, s.instructor_id, s.room_id,
                           ts.day_of_week, ts.start_time, ts.end_time, r.room_type
                    FROM schedules s
                    JOIN time_slots ts ON ts.id = s.time_slot_id
                    JOIN rooms r ON r.id = s.room_id
                    WHERE s.academic_year_id = ? AND s.semester_id = ?
                      AND s.status IN ('DRAFT', 'APPROVED', 'PUBLISHED')
                ");
                $bookings->execute([$yearId, $semesterId]);
                $input['existing'] = $bookings->fetchAll(PDO::FETCH_ASSOC);
                $studentsByCourse = [];
                foreach ($input['demands'] as $demand) {
                    $courseKey = $demand['section_id'] . ':' . $demand['subject_id'];
                    $studentsByCourse[$courseKey] = $demand['student_ids'] ?? [];
                }
                $covered = [];
                foreach ($input['existing'] as &$booking) {
                    $courseKey = $booking['section_id'] . ':' . $booking['subject_id'];
                    $booking['student_ids'] = $studentsByCourse[$courseKey] ?? [];
                    $roomKind = stripos((string)$booking['room_type'], 'LAB') !== false ? 'LABORATORY' : 'CLASSROOM';
                    $booking['block_course'] = $courseKey;
                    $booking['session_type'] = $roomKind === 'LABORATORY' ? 'LAB' : 'CLASS';
                    $duration = (int)((strtotime($booking['end_time']) - strtotime($booking['start_time'])) / 60);
                    $key = $courseKey . ':' . $roomKind . ':' . $duration;
                    $covered[$key] = ($covered[$key] ?? 0) + 1;
                }
                unset($booking);
                $input['demands'] = array_values(array_filter($input['demands'], static function (array $demand) use (&$covered): bool {
                    $key = $demand['section_id'] . ':' . $demand['subject_id'] . ':' . $demand['required_room_type'] . ':' . $demand['duration_minutes'];
                    if (($covered[$key] ?? 0) < 1) {
                        return true;
                    }
                    $covered[$key]--;
                    return false;
                }));
                if (!$input['demands']) {
                    $pdo->commit();
                    flash('All required meetings are already on this timetable.');
                }
            }
            if (!$input['demands']) {
                throw new RuntimeException('No active curriculum subjects are mapped to active sections for this semester. Add the program subjects first.');
            }
            if (!$input['instructors']) {
                throw new RuntimeException('Add active instructors before generating a timetable.');
            }

            applyTeachingChoices($input, teachingChoices($pdo,$yearId,$semesterId));
            $hasInstructorHours = false;
            foreach ($input['instructors'] as $instructor) {
                foreach (($instructor['availability'] ?? []) as $availability) {
                    if (strtoupper(trim((string)($availability['availability'] ?? 'AVAILABLE'))) === 'AVAILABLE') {
                        $hasInstructorHours = true;
                        break 2;
                    }
                }
            }
            if (!$hasInstructorHours) {
                throw new RuntimeException('Set the instructors hours first.');
            }

            if (!$input['rooms'] || !$input['slots']) {
                throw new RuntimeException('Check room availability and add faculty hours long enough for each class.');
            }

            $unqualified = [];
            foreach ($input['demands'] as $demand) {
                if (!$demand['instructor_ids']) $unqualified[$demand['subject_code']] = true;
            }
            if ($unqualified && !$addMissing) {
                throw new RuntimeException('Mark at least one qualified instructor in Faculty Teaching Assignments for '.implode(', ',array_keys($unqualified)).'.');
            }
            $result = optimizeSchedule($input, 10000);
            if (!$result['complete'] && (!$addMissing || !$result['placements'])) {
                $reasons = [];
                foreach ($result['unplaced'] as $item) {
                    $label = trim((string)($item['section_code'] ?? '') . ' ' . (string)($item['subject_code'] ?? '') . ' ' . (string)($item['session_type'] ?? ''));
                    $reasons[$label] = ($label !== '' ? $label . ': ' : '') . (string)$item['reason'];
                    if (count($reasons) === 4) break;
                }
                throw new RuntimeException('No complete timetable was saved. ' . implode(' ', $reasons));
            }

            // Keep existing drafts until a full solution exists; replacement and
            // insertion happen together so failures roll back to the prior draft.
            if ($hasDraft && !$addMissing) {
                $resetEnrollments = $pdo->prepare("UPDATE student_subject_enrollments SET schedule_id = NULL WHERE registration_id IN (SELECT id FROM student_registrations WHERE academic_year_id = ? AND semester_id = ?)");
                $resetEnrollments->execute([$yearId, $semesterId]);
                $delete = $pdo->prepare("DELETE FROM schedules WHERE academic_year_id = ? AND semester_id = ? AND status = 'DRAFT'");
                $delete->execute([$yearId, $semesterId]);
            }

            $insertSql = "INSERT INTO schedules (academic_year_id, semester_id, section_id, subject_id, instructor_id, room_id, time_slot_id, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?)";
            $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
            // Create editable alternatives in one statement under the schedule write lock.
            if ($isPostgres) {
                $prepareSlots = $pdo->prepare("INSERT INTO time_slots (day_of_week,start_time,end_time,status)
                    SELECT DISTINCT w.day_of_week,w.start_time,w.end_time,'AVAILABLE'
                    FROM jsonb_to_recordset(CAST(? AS jsonb)) AS w(day_of_week text,start_time time,end_time time)
                    WHERE NOT EXISTS (SELECT 1 FROM time_slots t WHERE UPPER(t.day_of_week)=w.day_of_week AND t.start_time=w.start_time AND t.end_time=w.end_time)");
                $prepareSlots->execute([json_encode($input['slots'], JSON_THROW_ON_ERROR)]);
            }
            $insert = $isPostgres ? null : $pdo->prepare($insertSql);
            $findSlot = $pdo->prepare('SELECT id FROM time_slots WHERE UPPER(day_of_week) = ? AND start_time = ? AND end_time = ? ORDER BY id LIMIT 1');
            $addSlotSql = 'INSERT INTO time_slots (day_of_week, start_time, end_time, status) VALUES (?, ?, ?, \'AVAILABLE\')';
            if ($isPostgres) {
                $addSlotSql .= ' RETURNING id';
            }
            $addSlot = $pdo->prepare($addSlotSql);
            $linkEnrollment = $isPostgres ? null : $pdo->prepare('INSERT INTO schedule_enrollment_assignments (enrollment_id, schedule_id) VALUES (?, ?)');
            $slotIds = [];
            $postgresPlacements = [];
            $enrollmentFirstSchedule = [];
            $inserted = 0;
            foreach ($result['placements'] as $placement) {
                $timeSlotId = (int)$placement['time_slot_id'];
                if ($timeSlotId < 0) {
                    $slotKey = strtoupper((string)$placement['day_of_week']) . '|' . (string)$placement['start_time'] . '|' . (string)$placement['end_time'];
                    if (!isset($slotIds[$slotKey])) {
                        $findSlot->execute([strtoupper((string)$placement['day_of_week']), $placement['start_time'], $placement['end_time']]);
                        $foundId = $findSlot->fetchColumn();
                        if ($foundId) {
                            $slotIds[$slotKey] = (int)$foundId;
                        } else {
                            $addSlot->execute([strtoupper((string)$placement['day_of_week']), $placement['start_time'], $placement['end_time']]);
                            $slotIds[$slotKey] = $isPostgres ? (int)$addSlot->fetchColumn() : (int)$pdo->lastInsertId();
                        }
                    }
                    $timeSlotId = $slotIds[$slotKey];
                }

                $placement['time_slot_id'] = $timeSlotId;
                if ($isPostgres) {
                    $postgresPlacements[] = $placement;
                    continue;
                }

                $insert->execute([$yearId, $semesterId, (int)$placement['section_id'], (int)$placement['subject_id'], (int)$placement['instructor_id'], (int)$placement['room_id'], $timeSlotId, $userId]);
                $scheduleId = (int)$pdo->lastInsertId();
                $placement['id'] = $scheduleId;
                $placement['status'] = 'DRAFT';
                recordWorkflowHistory($pdo, $scheduleId, 'GENERATED', $userId, null, $placement);
                foreach ($placement['enrollment_ids'] ?? [] as $enrollmentId) {
                    $linkEnrollment->execute([(int)$enrollmentId, $scheduleId]);
                    $enrollmentFirstSchedule[(int)$enrollmentId] ??= $scheduleId;
                }
                $inserted++;
            }
            if ($isPostgres) {
                $inserted = insertPostgresWorkflowDraft($pdo, $yearId, $semesterId, $userId, $postgresPlacements);
            } elseif ($enrollmentFirstSchedule) {
                $setEnrollmentSchedule = $pdo->prepare('UPDATE student_subject_enrollments SET schedule_id = COALESCE(schedule_id, ?) WHERE id = ?');
                foreach ($enrollmentFirstSchedule as $enrollmentId => $scheduleId) {
                    $setEnrollmentSchedule->execute([$scheduleId, $enrollmentId]);
                }
            }

            syncScheduleConflicts($pdo);
            $pdo->commit();
            if ($addMissing) {
                $details = array_map(static fn(array $item): string =>
                    trim($item['section_code'] . ' ' . $item['subject_code'] . ' ' . $item['session_type']) . ': ' . $item['reason'],
                    array_slice($result['unplaced'], 0, 5)
                );
                flash($inserted . ' missing meetings saved as drafts. '
                    . count($result['unplaced']) . ' meetings still need attention. '
                    . count($unmapped) . ' sections have no curriculum mapped. '
                    . implode(' ', $details));
            }
            flash('Your schedule draft is ready: ' . $inserted . ' class meetings across ' . $input['summary']['section_count'] . ' sections. Review the draft before publishing.');
        }

        if (in_array($action, ['approve', 'publish', 'approve_publish'], true)) {
            if ($yearId <= 0 || $semesterId <= 0) {
                throw new RuntimeException('Choose an academic year and semester first.');
            }
            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }
            checkTimetableRevision($pdo,$yearId,$semesterId,(string)($_POST['revision'] ?? ''));
            verifyDraftForPublication($pdo,$yearId,$semesterId);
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

            if (!$officialRoomCodeOrder) throw new RuntimeException('Add an available classroom or laboratory before publishing.');
            $unlistedRoomPlaceholders = implode(',', array_fill(0, count($officialRoomCodeOrder), '?'));
            $unlistedScheduleStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM schedules AS schedule
                INNER JOIN rooms AS room ON room.id = schedule.room_id
                WHERE schedule.academic_year_id = ? AND schedule.semester_id = ?
                  AND UPPER(schedule.status) <> 'REJECTED'
                  AND UPPER(TRIM(room.room_code)) NOT IN ($unlistedRoomPlaceholders)
            ");
            $unlistedScheduleStmt->execute(array_merge([$yearId, $semesterId], $officialRoomCodeOrder));
            if ((int)$unlistedScheduleStmt->fetchColumn() > 0) {
                throw new RuntimeException('Reassign every class using an unlisted room before approving or publishing this period.');
            }

            $steps = match ($action) {
                'approve' => [['DRAFT', 'APPROVED']],
                'publish' => [['APPROVED', 'PUBLISHED']],
                default => [['DRAFT', 'APPROVED'], ['APPROVED', 'PUBLISHED']],
            };
            foreach ($steps as [$currentStatus, $nextStatus]) {
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                    $changed = transitionPostgresWorkflowStatus($pdo, $yearId, $semesterId, $userId, $currentStatus, $nextStatus);
                } else {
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

                    if ($changed > 0) {
                        $historyStmt = $pdo->prepare("
                            SELECT id FROM schedules
                            WHERE academic_year_id = ? AND semester_id = ? AND status = ?
                        ");
                        $historyStmt->execute([$yearId, $semesterId, $nextStatus]);
                        foreach ($historyStmt->fetchAll(PDO::FETCH_COLUMN) as $scheduleId) {
                            recordWorkflowHistory(
                                $pdo,
                                (int)$scheduleId,
                                $nextStatus,
                                $userId,
                                ['status' => $currentStatus],
                                ['status' => $nextStatus]
                            );
                        }
                    }
                }

            }

            if ($changed === 0) {
                throw new RuntimeException($action === 'approve'
                    ? 'There are no draft classes to approve.'
                    : 'There are no approved classes to publish.');
            }

            $pdo->commit();
            flash($changed . ' class meeting(s) ' . strtolower($nextStatus) . ' successfully.');
        }

        if ($action === 'check_clashes') {
            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }
            syncScheduleConflicts($pdo);
            $pdo->commit();
            flash('Clash check complete. Affected classes are marked on the timetable.');
        }

        if (in_array($action, ['preview_bulk_clashes', 'preview_rebalance'], true)) {
            if ($yearId <= 0 || $semesterId <= 0) {
                throw new RuntimeException('Choose an academic year and semester first.');
            }
            $plan = workflowBulkMovePlan($pdo, $yearId, $semesterId, $officialRoomCodeSet, $action === 'preview_rebalance');
            $_SESSION['workflow_bulk_plan'] = $plan + [
                'rebalance' => $action === 'preview_rebalance',
                'year' => $yearId,
                'semester' => $semesterId,
                'token' => bin2hex(random_bytes(24)),
            ];
            header('Location: schedule-workflow.php?' . http_build_query([
                'academic_year_id' => $yearId, 'semester_id' => $semesterId,
            ]) . '#bulk-clash-preview', true, 303);
            exit;
        }

        if ($action === 'apply_bulk_clashes') {
            $plan = $_SESSION['workflow_bulk_plan'] ?? null;
            $token = $_POST['bulk_plan_token'] ?? '';
            if (!$plan || !$plan['moves'] || $plan['year'] !== $yearId || $plan['semester'] !== $semesterId
                || !is_string($token) || !hash_equals($plan['token'], $token)) {
                throw new RuntimeException('Generate a new bulk preview before applying moves.');
            }
            unset($_SESSION['workflow_bulk_plan']);
            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
                $pdo->exec('LOCK TABLE rooms, time_slots, room_availability, instructor_availability IN SHARE MODE');
            }
            $input = loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
            $update = $pdo->prepare('UPDATE schedules SET room_id = ?, time_slot_id = ? WHERE id = ?');
            $checkedPlacements = [];
            $moveCache = ['meetings' => array_column(adminScheduleRows($pdo, $yearId, $semesterId), null, 'id')];
            foreach ($plan['moves'] as $meetingId => $move) {
                $roomId = (int)$move['option']['room_id'];
                $slotId = (int)$move['option']['id'];
                $preview = workflowMoveOptions($pdo, $yearId, $semesterId, $meetingId, $officialRoomCodeSet, $roomId, $slotId, $input, $checkedPlacements, 1, !empty($move['balance_day']), $moveCache);
                $option = $preview['options'][0] ?? null;
                if (!$option || $preview['meeting'] !== $move['meeting'] || $option !== $move['option']) {
                    throw new RuntimeException('The timetable or availability changed after the preview. Generate a new preview.');
                }
                $update->execute([$roomId, $slotId, $meetingId]);
                $checkedPlacements[$meetingId] = array_intersect_key($option, array_flip(['room_id', 'day_of_week', 'start_time', 'end_time']));
                recordWorkflowHistory($pdo, $meetingId, 'UPDATED', $userId,
                    ['room_id' => (int)$move['meeting']['room_id'], 'time_slot_id' => (int)$move['meeting']['time_slot_id']],
                    ['room_id' => $roomId, 'time_slot_id' => $slotId]
                );
            }
            syncScheduleConflicts($pdo);
            $pdo->commit();
            flash(sprintf('Moved %d class meetings and refreshed the clash list.', count($plan['moves'])));
        }

        if ($action === 'move_clash') {
            $pdo->beginTransaction();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
            }
            $meetingId = (int)($_POST['schedule_id'] ?? 0);
            $move = $_POST['move_option'] ?? '';
            if (!is_string($move) || !preg_match('/^([1-9][0-9]*):([1-9][0-9]*|[A-Z]+:[0-9]{1,4}:[0-9]{1,4})$/D', $move, $parts)) {
                throw new RuntimeException('Choose a suggested move first.');
            }
            $roomId = (int)$parts[1];
            $moveInput = loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
            $slotId = str_contains($parts[2], ':') ? workflowResolveSlot($pdo, $moveInput, $parts[2]) : (int)$parts[2];
            $preview = workflowMoveOptions($pdo, $yearId, $semesterId, $meetingId, $officialRoomCodeSet, $roomId, $slotId, $moveInput);
            if (!$preview['options']) {
                throw new RuntimeException('That move is no longer available. Open the class again to see its current options.');
            }
            $meeting = $preview['meeting'];
            if ((int)$meeting['room_id'] !== (int)($_POST['previous_room_id'] ?? 0)
                || (int)$meeting['time_slot_id'] !== (int)($_POST['previous_slot_id'] ?? 0)
                || $meeting['status'] !== ($_POST['previous_status'] ?? '')) {
                throw new RuntimeException('This meeting changed after you opened the preview. Review the new timetable before moving it.');
            }
            $update = $pdo->prepare('UPDATE schedules SET room_id = ?, time_slot_id = ? WHERE id = ?');
            $update->execute([$roomId, $slotId, $meetingId]);
            recordWorkflowHistory($pdo, $meetingId, 'UPDATED', $userId,
                ['room_id' => (int)$meeting['room_id'], 'time_slot_id' => (int)$meeting['time_slot_id']],
                ['room_id' => $roomId, 'time_slot_id' => $slotId]
            );
            syncScheduleConflicts($pdo);
            $pdo->commit();
            flash('Class moved. The timetable and clash list are up to date.');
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
$workflowCsrfToken = (string)$_SESSION['csrf_token'];
$bulkPlan = $_SESSION['workflow_bulk_plan'] ?? null;

// This is now the read-only GET view; let other requests use the session.
session_write_close();

$workflowQueryOptions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
    ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
    : [];

$calendar = schedulingCalendar($pdo);
$working = workingSchedulingTerm($pdo,$calendar);
$selectedYearId = (int)($working['year_id'] ?? 0);
$selectedSemesterId = (int)($working['semester_id'] ?? 0);
$selectedYearName = $working['academic_year'] ?? '';
$selectedSemesterName = $working['semester_name'] ?? '';
$planning = !empty($working['planning']);
if ($bulkPlan && ((int)$bulkPlan['year']!==$selectedYearId || (int)$bulkPlan['semester']!==$selectedSemesterId)) $bulkPlan=null;

$readiness = $selectedSemesterId > 0
    ? getWorkflowReadiness($pdo, $working['curriculum_code'] ?? $selectedSemesterName)
    : ['course_count' => 0, 'section_count' => 0, 'has_instructors' => false];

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
", $workflowQueryOptions);
$scheduleStmt->execute([$selectedYearId, $selectedSemesterId]);
$schedules = $scheduleStmt->fetchAll(PDO::FETCH_ASSOC);
$revision = timetableRevision($schedules);
$unlistedRoomCodes = [];
$unlistedScheduleCount = 0;
foreach ($schedules as $schedule) {
    if (strtoupper((string)$schedule['status']) === 'REJECTED') {
        continue;
    }
    $scheduleRoomCode = strtoupper(trim((string)$schedule['room_code']));
    if (!isset($officialRoomCodeSet[$scheduleRoomCode])) {
        $unlistedScheduleCount++;
        $unlistedRoomCodes[$scheduleRoomCode] = true;
    }
}
$unlistedRoomCodes = array_keys($unlistedRoomCodes);
$calendarRoomStmt = $pdo->query("
    SELECT room.room_code, room.room_name, room.building, room.floor, room.room_type, room.capacity, room.status
    FROM rooms AS room
    WHERE UPPER(TRIM(room.room_code)) NOT IN ('AVR','LIBRARY')
    ORDER BY room.floor, room.room_code
");
$calendarRooms = $calendarRoomStmt->fetchAll(PDO::FETCH_ASSOC);
$calendarRoomByCode = [];
foreach ($calendarRooms as $calendarRoom) {
    $calendarRoomByCode[(string)$calendarRoom['room_code']] = $calendarRoom;
}
$calendarFloors = array_fill_keys(['Ground Floor', 'Second Floor', 'Fourth Floor'], []);
foreach ($calendarRoomByCode as $code => $room) {
    $floor = trim((string)$room['floor']);
    $calendarFloors[$floor ?: 'Floor not assigned'][] = $code;
}
$calendarRoomRows = $calendarFloorStarts = [];
$calendarTracks = ['52px'];
foreach ($calendarFloors as $floor => $codes) {
    if (!$codes) {
        continue;
    }
    $calendarFloorStarts[$codes[0]] = ['label' => $floor, 'row' => count($calendarTracks) + 1];
    $calendarTracks[] = '36px';
    foreach ($codes as $code) {
        $calendarRoomRows[$code] = count($calendarTracks) + 1;
        $calendarTracks[] = 'minmax(112px,auto)';
    }
}
$calendarRowTemplate = implode(' ', $calendarTracks);
$weekDayOrder = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
$weekDays = array_fill_keys($weekDayOrder, []);
foreach ($weekDays as &$dayRooms) {
    $dayRooms = array_fill_keys(array_keys($calendarRoomRows), []);
}
unset($dayRooms);
$calendarStartHour = 7;
$calendarEndHour = 17;
if ($schedules) {
    $calendarStartHour = intdiv(min(array_map(static fn(array $item): int => scheduleTimeMinutes($item['start_time']), $schedules)), 60);
    $lastMinute = max(array_map(static fn(array $item): int => scheduleTimeMinutes($item['end_time']), $schedules));
    $calendarEndHour = max($calendarStartHour + 1, (int)ceil($lastMinute / 60));
}
// Keep the hour width fixed while aligning the grid to actual meeting boundaries.
$gridMinutes = 15;
foreach ($schedules as $meeting) {
    foreach (['start_time','end_time'] as $field) {
        $minutes = scheduleTimeMinutes($meeting[$field]);
        while ($minutes !== 0) {
            [$gridMinutes,$minutes] = [$minutes, $gridMinutes % $minutes];
        }
    }
}
$perHour = intdiv(60,$gridMinutes);
$calendarSlotCount = max(1, $calendarEndHour - $calendarStartHour) * $perHour;
$calendarCohorts = [];
$calendarCohortCounts = [];
foreach ($schedules as $schedule) {
    $day = strtoupper((string)$schedule['day_of_week']);
    $scheduleRoomCode = strtoupper(trim((string)$schedule['room_code']));
    if (!isset($weekDays[$day]) || !isset($officialRoomCodeSet[$scheduleRoomCode])) {
        continue;
    }
    $cohort = scheduleCohort((string)$schedule['section_code']);
    $schedule['cohort'] = $cohort;
    $weekDays[$day][(string)$schedule['room_code']][] = $schedule;
    $calendarCohorts[$cohort['label']] = $cohort;
    $key = $cohort['key'];
    $calendarCohortCounts[$key] = ($calendarCohortCounts[$key] ?? 0) + 1;
}
foreach ($weekDays as &$dayRooms) {
    foreach ($dayRooms as &$roomSchedules) {
        usort($roomSchedules, static function (array $left, array $right): int {
            return strcmp((string)$left['start_time'], (string)$right['start_time'])
                ?: strcmp((string)$left['section_code'], (string)$right['section_code']);
        });
    }
    unset($roomSchedules);
}
unset($dayRooms);

$calendarCohortsByYear = ['1st year' => [], '2nd year' => [], '3rd year' => [], '4th year' => [], 'Other sections' => []];
foreach ($calendarCohorts as $cohort) {
    if (preg_match('/^(1st|2nd|3rd|4th) year · Block ([A-D])$/', $cohort['label'], $matches)) {
        $calendarCohortsByYear[$matches[1] . ' year'][$matches[2]] = $cohort;
    } else {
        $calendarCohortsByYear['Other sections']['Other'] = $cohort;
    }
}

$conflictStmt = $pdo->prepare("
    SELECT sc.schedule_id, sc.conflict_type, sc.description
    FROM schedule_conflicts sc
    INNER JOIN schedules s ON s.id = sc.schedule_id
    WHERE s.academic_year_id = ? AND s.semester_id = ? AND sc.status = 'OPEN'
", $workflowQueryOptions);
$conflictStmt->execute([$selectedYearId, $selectedSemesterId]);
$conflictRows = $conflictStmt->fetchAll(PDO::FETCH_ASSOC);
$openConflicts = count($conflictRows);
$meetingsById = array_column($schedules, null, 'id');
$clashMeetings = [];
$clashReasons = [];
foreach ($conflictRows as $conflict) {
    $description = trim((string)$conflict['description']);
    preg_match_all('/Schedule #(\d+)/', $description, $references);
    $meetingIds = array_values(array_unique(array_map('intval', array_merge([$conflict['schedule_id']], $references[1]))));
    foreach ($meetingIds as $meetingId) {
        $clashMeetings[$meetingId] = true;
        $meeting = $meetingsById[$meetingId] ?? null;
        $reason = $description;
        if ($meeting && $conflict['conflict_type'] === 'INSTRUCTOR_AVAILABILITY') {
            $instructor = trim($meeting['instructor_name']) ?: 'The instructor';
            $day = ucfirst(strtolower($meeting['day_of_week']));
            if (preg_match('/marked UNAVAILABLE from (.+?) to (.+?)\.$/i', $description, $blocked)) {
                $reason = "$instructor is unavailable on $day from $blocked[1] to $blocked[2].";
            } elseif (str_contains($description, 'no single AVAILABLE period')) {
                $time = scheduleTimeLabel($meeting['start_time']) . '–' . scheduleTimeLabel($meeting['end_time']);
                $reason = "{$instructor}’s available hours don’t cover the full class on $day ($time).";
            }
        } elseif ($meeting && count($meetingIds) === 2) {
            $otherId = $meetingIds[0] === $meetingId ? $meetingIds[1] : $meetingIds[0];
            $other = $meetingsById[$otherId] ?? null;
            if ($other) {
                $booking = $other['subject_code'] . ' · ' . $other['section_code'] . ' in Room ' . $other['room_code'];
                $time = scheduleTimeLabel($other['start_time']) . '–' . scheduleTimeLabel($other['end_time']);
                $reason = match ($conflict['conflict_type']) {
                    'ROOM' => 'This room is also booked for ' . $booking . " ($time).",
                    'INSTRUCTOR' => trim($meeting['instructor_name']) . ' also teaches ' . $booking . " ($time).",
                    'SECTION' => $meeting['section_code'] . ' also has ' . $booking . " ($time).",
                    default => $description,
                };
            }
        }
        if ($reason !== '') {
            $clashReasons[$meetingId][$reason] = $reason;
        }
    }
}

$affectedMeetings = array_column(array_filter($schedules, static fn(array $meeting): bool =>
    isset($clashMeetings[(int)$meeting['id']]) && strtoupper((string)$meeting['status']) !== 'REJECTED'
), null, 'id');
$availableHours = [];
foreach (array_chunk(array_values(array_unique(array_column($affectedMeetings, 'instructor_id'))), 500) as $ids) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $hoursStmt = $pdo->prepare("
        SELECT instructor_id, day_of_week, start_time, end_time, availability, subject_id, academic_year_id, semester_id
        FROM instructor_availability
        WHERE UPPER(availability) = 'AVAILABLE' AND instructor_id IN ($marks)
          AND ((academic_year_id IS NULL AND semester_id IS NULL)
               OR (academic_year_id = ? AND semester_id = ?))
        ORDER BY start_time, end_time
    ", $workflowQueryOptions);
    $hoursStmt->execute(array_merge($ids, [$selectedYearId, $selectedSemesterId]));
    foreach ($hoursStmt->fetchAll(PDO::FETCH_ASSOC) as $window) {
        $availableHours[(int)$window['instructor_id']][] = $window;
    }
}
$clashHours = [];
foreach ($affectedMeetings as $meetingId => $meeting) {
    $day = strtoupper($meeting['day_of_week']);
    [$hours] = instructorAvailabilityForClass($availableHours[(int)$meeting['instructor_id']] ?? [], $meeting);
    $windows = [];
    foreach ($hours as $window) {
        if (strtoupper($window['day_of_week']) === $day) {
            $label = scheduleTimeLabel($window['start_time']) . '–' . scheduleTimeLabel($window['end_time']);
            $windows[$label] = $label;
        }
    }
    $clashHours[$meetingId] = [
        'day' => ucfirst(strtolower($day)),
        'hours' => $windows ? implode(', ', $windows) : 'No available hours recorded.',
    ];
}
$counts = ['DRAFT' => 0, 'APPROVED' => 0, 'PUBLISHED' => 0];
foreach ($schedules as $schedule) {
    $status = strtoupper((string)$schedule['status']);
    if (isset($counts[$status])) {
        $counts[$status]++;
    }
}
$setup = [];
if ($calendar && !$working) {
    $setup['semesters.php']='No semester covers today. Check dates or choose an upcoming term to plan.';
} elseif ($selectedYearName === '' || $selectedSemesterName === '') {
    if (!$selectedYearId) $setup['academic-years.php'] = 'Activate an academic year.';
    if (!$selectedSemesterId) $setup['semesters.php'] = 'Activate a semester.';
}
if (!$schedules && $selectedYearId && $selectedSemesterId) {
    $offerings = currentTeachingSubjects($pdo, $working);
    $covered = array_column($offerings, 'section_id');
    $active = $pdo->query("SELECT sec.id,sec.section_code FROM sections sec JOIN programs p ON p.id=sec.program_id WHERE sec.status='ACTIVE' AND p.status='ACTIVE' ORDER BY sec.section_code")->fetchAll(PDO::FETCH_KEY_PAIR);
    $missing = array_diff_key($active,array_flip($covered));
    if (!$active) {
        $setup['sections.php'] = 'Add or activate a block in an active program.';
    } elseif ($missing) {
        $setup['program-subjects.php'] = 'Assign semester subjects to '.count($missing).' active block(s), including '.implode(', ',array_slice($missing,0,4)).'.';
    }
    $qualifiedSubjects = $pdo->query("SELECT DISTINCT q.subject_id FROM faculty_qualifications q JOIN instructors i ON i.id=q.instructor_id WHERE i.status='ACTIVE'")->fetchAll(PDO::FETCH_COLUMN);
    $missingTeachers = array_diff_key(array_column($offerings,'subject_code','id'),array_flip($qualifiedSubjects));
    if ($missingTeachers) {
        $setup['faculty-preferences'] = 'Select qualified faculty for '.implode(', ',array_slice($missingTeachers,0,6)).(count($missingTeachers)>6?' and '.(count($missingTeachers)-6).' more':'').'.';
    }
}
if (!$readiness['has_instructors']) {
    $setup['instructors.php'] = 'Add an active instructor.';
}
$missingHours = [];
if ($readiness['has_instructors'] && !$schedules) {
    $instructorHoursStmt = $pdo->prepare("
        SELECT i.id, i.first_name, i.last_name,
               CASE WHEN EXISTS (
                   SELECT 1 FROM instructor_availability ia
                   WHERE ia.instructor_id = i.id AND UPPER(ia.availability) = 'AVAILABLE'
                     AND ((ia.academic_year_id IS NULL AND ia.semester_id IS NULL)
                          OR (ia.academic_year_id = ? AND ia.semester_id = ?))
               ) THEN 1 ELSE 0 END AS has_hours
        FROM instructors i WHERE UPPER(i.status) = 'ACTIVE'
        ORDER BY i.last_name, i.first_name
    ");
    $instructorHoursStmt->execute([$selectedYearId, $selectedSemesterId]);
    $instructorHours = $instructorHoursStmt->fetchAll(PDO::FETCH_ASSOC);
    $missingHours = array_filter($instructorHours, static fn(array $row): bool => !(int)$row['has_hours']);
    if ($instructorHours && count($missingHours) === count($instructorHours)) {
        $setup['instructor-availability.php'] = 'Add teaching hours for the instructors listed below.';
    }
    if (!$officialRoomCodeOrder) $setup['rooms.php'] = 'Add an available classroom or laboratory.';
}
$periodQuery = http_build_query(['academic_year_id' => $selectedYearId, 'semester_id' => $selectedSemesterId]);
$hasDraftToPublish = $counts['DRAFT'] + $counts['APPROVED'] > 0;
$canPublish = !$planning && $hasDraftToPublish && $openConflicts === 0 && $unlistedScheduleCount === 0;
$movePreview = null;
$moveError = '';
$previewId = (int)($_GET['preview_move'] ?? 0);
$editable = array_column(array_filter($schedules, static fn($row) => $row['status'] === 'DRAFT'), null, 'id');
$selectedMeeting = $affectedMeetings[$previewId] ?? $editable[$previewId] ?? null;
$destination = isset($_GET['drop_day']) ? [
    'day' => strtoupper((string)$_GET['drop_day']),
    'room' => (string)($_GET['drop_room'] ?? ''),
    'minute' => (int)($_GET['drop_minute'] ?? -1),
] : [];
if ($selectedMeeting) {
    try {
        $movePreview = workflowMoveOptions($pdo, $selectedYearId, $selectedSemesterId, $previewId, $officialRoomCodeSet, limit: 24, destination: $destination, includeNewHours: true);
        if ($destination && !$movePreview['options']) {
            $movePreview = workflowMoveOptions($pdo, $selectedYearId, $selectedSemesterId, $previewId, $officialRoomCodeSet, limit: 5, includeNewHours: true);
            $movePreview['alternatives'] = true;
        }
    } catch (RuntimeException $error) {
        $moveError = $error->getMessage();
    }
}
$csrf = e($workflowCsrfToken);

if (($_GET['preview_fragment'] ?? '') === '1') {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: private, no-store');
    require __DIR__ . '/includes/schedule-move-preview.php';
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" href="/img/pita.ico">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Schedule Workflow | PITA Smart Scheduler</title>
<style>
.schedule-workflow{max-width:1440px;padding-bottom:48px;color:#10265b}.schedule-workflow h1,.schedule-workflow h2,.schedule-workflow h3{color:#071c63}.schedule-workflow h1{font-size:30px;font-weight:750;margin:0 0 5px}.schedule-workflow h2{font-size:20px;font-weight:700;margin:0 0 8px}.schedule-workflow p{color:#536582;line-height:1.5;margin:0 0 14px}.schedule-workflow a{color:#0757c9;text-underline-offset:3px}.schedule-workflow a:hover{text-decoration-thickness:2px}
.schedule-workflow .page-heading{margin:0 0 18px}.schedule-workflow .page-heading p{margin:0}.schedule-workflow .schedule-hero{background:linear-gradient(120deg,#061b68,#075dcc);color:#fff;border-radius:16px;padding:clamp(22px,4vw,38px);margin:0 0 20px;box-shadow:0 10px 28px rgba(6,34,106,.16)}.schedule-workflow .schedule-hero h2{font-size:clamp(24px,3vw,34px);color:#fff;margin-bottom:8px}.schedule-workflow .schedule-hero p{max-width:60ch;color:#e2edff;font-size:16px;margin-bottom:22px}.schedule-workflow .period-form{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin-bottom:20px}.schedule-workflow .field{min-width:190px;flex:1 1 220px}.schedule-workflow label{display:block;color:inherit;font-size:13px;font-weight:650;margin:0 0 6px}.schedule-workflow select,.schedule-workflow input,.schedule-workflow textarea{font:inherit;width:100%;border:1px solid #cbd8ed;border-radius:9px;padding:11px 12px;background:#fff;color:#17243a}.schedule-workflow select:focus,.schedule-workflow input:focus,.schedule-workflow textarea:focus{outline:3px solid rgba(255,230,0,.6);outline-offset:2px}.schedule-workflow .button{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;border-radius:9px;padding:11px 16px;background:#0757d5;color:#fff;font-weight:700;cursor:pointer;text-decoration:none;min-height:44px}.schedule-workflow .button:hover{background:#0648b2;text-decoration:none}.schedule-workflow .button:focus-visible{outline:3px solid #ffeb00;outline-offset:3px}.schedule-workflow .button:disabled{opacity:.55;cursor:not-allowed}.schedule-workflow .button.secondary{background:#edf3ff;color:#123577;border:1px solid #cbdafa}.schedule-workflow .button.secondary:hover{background:#dfeaff}.schedule-workflow .button.danger{background:#a62232;color:#fff}.schedule-workflow .button.generate{background:#ffea00;color:#071c63;font-size:17px;padding:14px 22px;min-height:54px;box-shadow:0 4px 0 rgba(0,0,0,.1)}.schedule-workflow .button.generate:hover{background:#f6dc00}.schedule-workflow .hero-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}.schedule-workflow .hero-actions .muted{color:#e1eaff;margin:0}.schedule-workflow .inline-check{display:flex;align-items:center;gap:9px;color:#e9f0ff;font-weight:500;margin:14px 0 6px}.schedule-workflow .inline-check input{width:17px;height:17px;accent-color:#ffea00}.schedule-workflow .hero-help{font-size:13px;color:#d6e4ff!important;margin:0!important}.schedule-workflow .period-submit{min-width:125px}.schedule-workflow .period-submit .button{background:#fff;color:#092466}.schedule-workflow .notice{border-radius:9px;padding:12px 14px;margin:14px 0}.schedule-workflow .notice.success{background:#e5f7ee;color:#135b39}.schedule-workflow .notice.error{background:#fde9e8;color:#8a1c22}.schedule-workflow .notice.error a{font-weight:700}.schedule-workflow .status-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:0 2px 18px;color:#536582;font-size:14px}.schedule-workflow .status-line strong{color:#10265b}.schedule-workflow .status-dot{width:8px;height:8px;border-radius:50%;background:#0757d5;display:inline-block;margin-left:8px}.schedule-workflow .support-section,.schedule-workflow .review-section,.schedule-workflow .requests-section{background:#fff;border:1px solid #dce5f2;border-radius:14px;padding:22px;margin:18px 0;box-shadow:0 5px 18px rgba(15,45,100,.045)}.schedule-workflow .support-section{display:grid;grid-template-columns:minmax(210px,.8fr) minmax(0,2fr);gap:18px;align-items:start}.schedule-workflow .support-section p{margin:0}.schedule-workflow .setup-links{display:flex;flex-wrap:wrap;gap:9px}.schedule-workflow .setup-links a{display:inline-flex;align-items:center;min-height:40px;padding:8px 12px;border:1px solid #d4e0f2;border-radius:9px;color:#123577;background:#f7f9fd;font-weight:600}.schedule-workflow .setup-links a:hover{background:#edf3ff;text-decoration:none}.schedule-workflow .review-heading{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px}.schedule-workflow .review-heading p{margin:0}.schedule-workflow .actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.schedule-workflow .table-wrap{overflow:auto;border:1px solid #e3eaf4;border-radius:10px}.schedule-workflow table{border-collapse:collapse;width:100%;min-width:760px}.schedule-workflow th,.schedule-workflow td{text-align:left;padding:11px 10px;border-bottom:1px solid #edf0f5;vertical-align:top;font-size:13px}.schedule-workflow th{color:#52627a;background:#f6f8fc;font-weight:700}.schedule-workflow tbody tr:last-child td{border-bottom:0}.schedule-workflow .badge{display:inline-block;padding:4px 8px;border-radius:999px;background:#e9efff;color:#193d9a;font-size:12px;font-weight:700}.schedule-workflow .badge.DRAFT{background:#fff1d6;color:#8a5200}.schedule-workflow .badge.APPROVED{background:#e3f7ee;color:#176342}.schedule-workflow .badge.PUBLISHED{background:#dce8ff;color:#173b9b}.schedule-workflow .muted{color:#6c7a90;font-size:13px}.schedule-workflow details{margin-top:16px;border-top:1px solid #e4eaf3;padding-top:14px}.schedule-workflow summary{cursor:pointer;color:#123577;font-weight:700}.schedule-workflow .request{background:#fafcff;border:1px solid #e6ebf2;border-radius:10px;padding:14px;margin:12px 0}.schedule-workflow .request p{margin:8px 0}.schedule-workflow .request input{max-width:320px}.schedule-workflow .empty-schedule{padding:26px;text-align:center;color:#536582}
.schedule-workflow .schedule-hero{padding:clamp(24px,4vw,44px)}.schedule-workflow .schedule-hero-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(300px,410px);align-items:center;gap:clamp(28px,6vw,84px)}.schedule-workflow .schedule-hero-copy{max-width:620px}.schedule-workflow .schedule-hero-copy p{margin-bottom:18px}.schedule-workflow .current-period{display:inline-flex;gap:8px;align-items:center;padding:9px 13px;border:1px solid rgba(255,255,255,.38);border-radius:9px;color:#fff;font-size:15px}.schedule-workflow .current-period strong{color:#fff}.schedule-workflow .period-change{margin-top:18px;border:0!important;padding:0!important}.schedule-workflow .schedule-hero .period-change summary{display:inline-flex;align-items:center;gap:7px;color:#fff;text-decoration:underline;text-underline-offset:3px;font-size:14px}.schedule-workflow .schedule-hero .period-form{margin:12px 0 0}.schedule-workflow .schedule-hero .period-submit .button{background:#fff;color:#092466}.schedule-workflow .schedule-hero .period-form label{color:#fff}.schedule-workflow .generate-panel{padding:22px;border-radius:14px;background:rgba(0,10,60,.28);border:1px solid rgba(255,255,255,.2)}.schedule-workflow .generate-panel .button.generate{width:100%;min-height:76px;font-size:22px}.schedule-workflow .generate-panel .add-missing-action{margin-top:12px}.schedule-workflow .add-missing-action .button{display:flex;width:100%;text-align:center;background:rgba(255,255,255,.08);border-color:#a7c4ff;color:#fff}.schedule-workflow .add-missing-action .button:hover{background:rgba(255,255,255,.18)}.schedule-workflow .generate-panel .hero-help{margin:12px 0 0!important}.schedule-workflow .generate-panel .inline-check{align-items:flex-start;margin-top:14px}.schedule-workflow .generate-panel .inline-check input{flex:0 0 17px;margin-top:2px}.schedule-workflow .generate-note{font-size:13px!important;color:#e1eaff!important;margin:12px 0 0!important}.schedule-workflow .support-section h2{font-size:18px}
.schedule-workflow .calendar-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:14px}.schedule-workflow .calendar-heading h2{margin-bottom:5px}.schedule-workflow .calendar-heading p{margin:0}.schedule-workflow .cohort-legend{display:flex;gap:8px 14px;flex-wrap:wrap;margin:0 0 14px}.schedule-workflow .cohort-key{display:inline-flex;align-items:center;gap:7px;color:#40526d;font-size:12px}.schedule-workflow .cohort-swatch{width:4px;height:17px;border-radius:3px;background:var(--cohort-color)}.schedule-workflow .week-calendar-wrap{overflow-x:auto;border:1px solid #dce5f2;border-radius:11px;background:#fff}.schedule-workflow .week-calendar{display:grid;grid-template-columns:repeat(6,minmax(180px,1fr));min-width:1080px}.schedule-workflow .week-day{min-width:0}.schedule-workflow .week-day+.week-day{border-left:1px solid #e4eaf3}.schedule-workflow .week-day-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:13px 12px;background:#f5f8fd;border-bottom:1px solid #e4eaf3}.schedule-workflow .week-day-heading h3{margin:0;color:#10265b;font-size:14px;font-weight:700}.schedule-workflow .week-day-count{color:#64748b;font-size:11px;white-space:nowrap}.schedule-workflow .week-day-list{display:grid;align-content:start;gap:9px;min-height:210px;padding:10px}.schedule-workflow .week-class{min-width:0;padding:10px 10px 10px 11px;border:1px solid #e1e8f2;border-radius:8px;background:var(--cohort-bg);color:#172b4d}.schedule-workflow .week-class-time{margin-bottom:6px;color:#243c61;font-size:12px;font-weight:750;font-variant-numeric:tabular-nums}.schedule-workflow .week-class-section{display:inline-flex;max-width:100%;margin-bottom:6px;padding:3px 7px;border-radius:5px;background:rgba(255,255,255,.82);color:var(--cohort-ink);font-size:11px;font-weight:750;overflow-wrap:anywhere}.schedule-workflow .week-class-subject{color:#10265b;font-size:12px;font-weight:700;line-height:1.35;overflow-wrap:anywhere}.schedule-workflow .week-class-meta{display:grid;gap:3px;margin-top:7px;color:#536582;font-size:11px;line-height:1.3;overflow-wrap:anywhere}.schedule-workflow .week-day-empty{align-self:center;margin:0;padding:18px 8px;color:#8794a8;font-size:12px;text-align:center}.schedule-workflow .schedule-list{margin-top:14px!important;padding:0!important;border:0!important}.schedule-workflow .schedule-list summary{display:inline-flex;align-items:center;gap:7px;padding:9px 0;font-size:13px}.schedule-workflow .schedule-list[open] summary{margin-bottom:10px}
@media(max-width:740px){.schedule-workflow .support-section{grid-template-columns:1fr}.schedule-workflow .schedule-hero{padding:22px 18px}.schedule-workflow .period-form{align-items:stretch}.schedule-workflow .period-submit{width:100%}.schedule-workflow .period-submit .button,.schedule-workflow .hero-actions>.button{width:100%}.schedule-workflow .review-section,.schedule-workflow .support-section,.schedule-workflow .requests-section{padding:16px}}
@media(max-width:850px){.schedule-workflow .schedule-hero-layout{grid-template-columns:1fr}.schedule-workflow .generate-panel{max-width:600px}.schedule-workflow .generate-panel .button.generate{min-height:64px}.schedule-workflow .week-calendar{grid-template-columns:repeat(6,minmax(190px,1fr))}}

.schedule-workflow :is(#review-title,#before-generate-title,#move-preview,#fix-clashes){scroll-margin-top:96px}
.schedule-workflow .workflow-publish{margin-block:12px}
.schedule-workflow .workflow-publish p{margin-top:12px}
.schedule-workflow .week-class[data-meeting]{cursor:grab;user-select:none;-webkit-user-select:none}
.week-class[data-meeting] .week-class-header{touch-action:none;cursor:grab}
.week-class[data-meeting] .week-class-time::before{content:"⠿ ";font-size:15px}
.week-class.moving{opacity:.42;cursor:grabbing}
.drop-marker{position:absolute;inset-block:4px;border:2px dashed #075dcc;background:#287aff33;pointer-events:none;border-radius:8px}
.drop-hint:not(:empty){position:fixed;z-index:10000;background:#102b54;color:white;padding:9px 12px;border-radius:8px;font:600 13px system-ui;pointer-events:none;max-width:235px}
#drop-confirm{margin:auto;width:min(94vw,490px);border:0;border-radius:16px;padding:22px;color:#142c4e;box-shadow:0 16px 60px #061b6833}
#drop-confirm::backdrop{background:#071e4470}
#drop-confirm h3{font-size:18px;font-weight:700}
#drop-confirm .workflow-move{margin:12px 0}
.schedule-workflow .week-class a.edit-class{position:absolute;bottom:4px;right:4px;display:inline-flex;align-items:center;gap:5px;min-height:30px;padding:4px 10px;border-radius:8px;background:#133f88;color:#fff;font-size:13px;font-weight:650;text-decoration:none}
.schedule-workflow .week-class a.edit-class:is(:hover,:focus-visible){background:#075dcc;text-decoration:underline}
.schedule-workflow .week-class a.edit-class:focus-visible{outline:2px solid #061b68;outline-offset:1px}
.schedule-workflow .week-room-track[data-day]{pointer-events:auto}
.schedule-workflow .week-room-track.drag-target{outline:2px solid #147aff;outline-offset:-2px;background-color:#bedaff}
</style>
<style>
/* Homepage blue and yellow organize the week; cohort colors stay on each class. */
.schedule-workflow{max-width:none;padding-bottom:112px}
.schedule-workflow + #footer.footer{padding-bottom:96px}
.schedule-workflow .review-section{padding:26px;background:#fff}
.schedule-workflow .cohort-legend{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 18px;padding:14px;border:1px solid #cbd9f0;border-radius:12px;background:#eef4ff}
.schedule-workflow .cohort-year-group{min-width:0;padding:11px;border:1px solid #cbd9f0;border-radius:9px;background:#fff}
.schedule-workflow .cohort-year-title{margin:0 0 9px;color:#09266c;font-size:14px;font-weight:800;text-transform:capitalize}
.schedule-workflow .cohort-blocks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
.schedule-workflow .cohort-legend-hint{grid-column:1/-1;margin:0 0 1px;color:#29466f;font-size:13px}
.schedule-workflow .cohort-key{display:flex;align-items:center;gap:8px;min-width:0;min-height:36px;padding:6px 9px;border:1px solid var(--cohort-color);border-radius:8px;background:var(--cohort-bg);color:var(--cohort-ink);font:inherit;font-size:13px;font-weight:750;text-align:left;cursor:pointer;transition:background-color .18s ease,border-color .18s ease,box-shadow .18s ease,opacity .18s ease,transform .18s ease}
.schedule-workflow .cohort-key:hover{transform:translateY(-1px);box-shadow:0 3px 8px rgba(6,35,112,.12)}
.schedule-workflow .cohort-key:focus-visible{outline:3px solid #0764cf;outline-offset:2px}
.schedule-workflow .cohort-key[aria-pressed="true"]{border-color:var(--cohort-color);background:var(--cohort-bg);color:var(--cohort-ink);box-shadow:inset 0 0 0 1px var(--cohort-color),0 0 0 2px color-mix(in srgb,var(--cohort-color) 24%,transparent)}
.schedule-workflow .cohort-legend.is-filtering .cohort-key:not([aria-pressed="true"]){opacity:.58}
.schedule-workflow .cohort-swatch{width:15px;height:15px;flex:0 0 15px;border:1px solid currentColor;border-radius:4px;background:var(--cohort-color)}
.schedule-workflow .week-calendar-wrap{overflow:visible;padding:0;border:0;border-radius:0;background:transparent}
.schedule-workflow .week-calendar{display:grid;grid-template-columns:minmax(0,1fr);gap:18px;min-width:0}
.schedule-workflow .week-day{min-width:0;overflow:hidden;border:1px solid #cbd9f0;border-radius:13px;background:#f5f8ff;box-shadow:0 4px 14px rgba(6,35,112,.07)}
.schedule-workflow .week-day+.week-day{border-left:1px solid #cbd9f0}
.schedule-workflow .week-day-heading{min-height:58px;padding:14px 18px;background:linear-gradient(110deg,#082780,#0764cf);border-bottom:4px solid #ffea00}
.schedule-workflow .week-day-heading h3{margin:0;color:#fff;font-size:18px;font-weight:750}
.schedule-workflow .week-day-count{padding:4px 10px;border-radius:999px;background:#fff;color:#073481;font-size:13px;font-weight:700}
html[data-theme="dark"] body .schedule-workflow .week-day-heading .week-day-count{background:#243a53!important;color:#edf5ff!important}
.schedule-workflow .week-room-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));align-items:start;gap:12px;padding:14px}
.schedule-workflow .week-room{min-width:0;overflow:hidden;border:1px solid #d3def0;border-radius:10px;background:#fff}
.schedule-workflow .week-room-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px;background:#edf3ff;border-bottom:1px solid #d7e3f7}
.schedule-workflow .week-floor-heading {
    display: flex;
    align-items: center;
    border-block: 1px solid #cbd9ee;
    background: #e8effb;
    color: #193b68;
    font-size: 13px;
    font-weight: 750;
}
.schedule-workflow .week-floor-heading[hidden] { display: none; }
.schedule-workflow .week-floor-heading span { position: sticky; left: 0; padding-inline: 12px; }
html[data-theme="dark"] .schedule-workflow .week-floor-heading {
    border-color: #425973;
    background: #203247;
    color: #e5effc;
}
.schedule-workflow .week-room-name{display:flex;align-items:center;gap:8px;color:#08276c;font-size:15px;font-weight:750}
.schedule-workflow .week-room-name .bi{color:#0757d5}
.schedule-workflow .week-room-count{color:#40577d;font-size:12px;white-space:nowrap}
.schedule-workflow .week-room-schedules{display:grid;gap:9px;padding:10px}
.schedule-workflow .week-day-empty{margin:0;padding:22px 16px;color:#344b70;font-size:14px}
.schedule-workflow .room-filter-toolbar{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;margin:0 0 12px;padding:12px 14px;border:1px solid #cbd9f0;border-radius:10px;background:#f5f8ff}
.schedule-workflow .room-filter-field{display:grid;gap:5px;color:#17315e;font-size:12px;font-weight:700}
.schedule-workflow .room-filter-field input,.schedule-workflow .room-filter-field select{min-width:190px;height:40px;padding:7px 10px;border:1px solid #b9c9e3;border-radius:8px;background:#fff;color:#10265b;font:inherit}
.schedule-workflow .room-filter-field input:focus,.schedule-workflow .room-filter-field select:focus{border-color:#0757d5;outline:3px solid rgba(7,87,213,.16)}
.schedule-workflow .room-filter-occupied{display:flex;align-items:center;gap:8px;min-height:40px;color:#17315e;font-size:13px;font-weight:650}
.schedule-workflow .room-filter-occupied input{width:17px;height:17px;accent-color:#0757d5}
.schedule-workflow .room-filter-status{margin:0 0 2px auto;color:#29466f;font-size:13px;font-weight:700}
.schedule-workflow .room-filter-empty{margin:0 0 10px;padding:10px 12px;border:1px solid #bfd3f4;border-radius:8px;background:#eef4ff;color:#173b72;font-size:13px;font-weight:650}
.schedule-workflow .week-day-timeline-scroll{overflow-x:auto;background:#fff;overscroll-behavior-inline:contain;scrollbar-color:#8ca8d5 #eef4ff}
.schedule-workflow .week-day-timeline{display:grid;align-items:stretch;width:100%;background:#fff}
.schedule-workflow .week-time-heading,.schedule-workflow .week-hour-label{position:sticky;top:0;z-index:4;display:flex;align-items:center;padding:10px 12px;border-bottom:1px solid #d7e3f7;background:#edf3ff;color:#08276c;font-size:13px;font-weight:750;font-variant-numeric:tabular-nums}
.schedule-workflow .week-time-heading{left:0;z-index:6;justify-content:flex-start}
.schedule-workflow .week-hour-label{justify-content:flex-start;border-left:1px solid #d7e3f7}
.schedule-workflow .week-room-heading{position:sticky;left:0;z-index:3;display:grid;align-content:center;gap:5px;min-width:0;padding:9px 12px;border-bottom:1px solid #d7e3f7;border-right:1px solid #d7e3f7;background:#f5f8ff;color:#08276c}
.schedule-workflow .week-room-heading[hidden],.schedule-workflow .week-room-track[hidden],.schedule-workflow .week-class[hidden]{display:none!important}
.schedule-workflow .week-room-name{display:flex;align-items:center;gap:7px;color:#08276c;font-size:14px;font-weight:800}
.schedule-workflow .week-room-name .bi{color:#0757d5}
.schedule-workflow .week-room-details{display:flex;align-items:center;gap:6px;flex-wrap:wrap;color:#40577d;font-size:11px;line-height:1.25}
.schedule-workflow .week-room-type,.schedule-workflow .week-room-capacity,.schedule-workflow .week-room-count{display:inline-flex;align-items:center;min-height:20px;padding:2px 6px;border:1px solid #d5e0f1;border-radius:5px;background:#fff;color:#29466f;font-size:10px;font-weight:650}
.schedule-workflow .week-room-track{
    --slot-line:#e4eaf3;
    --hour-line:#c9d7ec;
    position:relative;
    z-index:0;
    min-width:0;
    background-color:#fff;
    background-image:linear-gradient(to right,var(--hour-line) 1px,transparent 1px),linear-gradient(to right,var(--slot-line) 1px,transparent 1px);
    background-size:calc(100% * var(--per-hour) / var(--slot-count)) 100%,calc(100% * var(--per-hour) / 2 / var(--slot-count)) 100%;
    border-bottom:1px solid #d7e1ef;
}
.schedule-workflow .week-room-empty{position:absolute;inset:0;display:flex;align-items:center;padding-left:12px;color:#8794a8;font-size:12px;pointer-events:none}
.schedule-workflow .week-class{position:relative;z-index:1;align-self:stretch;min-width:0;overflow:hidden;margin:5px}
.schedule-workflow .week-class{transition:opacity .2s ease,transform .2s ease,box-shadow .2s ease,filter .2s ease}
.schedule-workflow .week-class.is-dimmed{opacity:.24;filter:saturate(.45);transform:scale(.985)}
.schedule-workflow .week-class.is-highlighted{z-index:4;box-shadow:0 0 0 3px var(--cohort-color),0 10px 24px rgba(6,35,112,.2);transform:scale(1.018)}
.schedule-workflow .week-class.is-animating{animation:cohort-focus .62s cubic-bezier(.16,1,.3,1) both}
@keyframes cohort-focus{0%{transform:scale(.96);box-shadow:0 0 0 0 color-mix(in srgb,var(--cohort-color) 12%,transparent)}55%{transform:scale(1.035);box-shadow:0 0 0 5px color-mix(in srgb,var(--cohort-color) 30%,transparent),0 12px 26px rgba(6,35,112,.18)}100%{transform:scale(1.018);box-shadow:0 0 0 3px var(--cohort-color),0 10px 24px rgba(6,35,112,.2)}}
.schedule-workflow .cohort-filter-status{min-height:20px;margin:0 0 2px;color:#29466f;font-size:13px;font-weight:600}
.schedule-workflow .week-class {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 9px;
    border: 1px solid color-mix(in srgb, var(--cohort-color) 60%, #d6dce5);
    border-radius: 10px;
    background: var(--cohort-bg);
    color: #172132;
    box-shadow: 0 1px 3px #17213212;
}
.schedule-workflow .week-class-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: baseline;
    gap: 3px 6px;
}
.schedule-workflow .week-class .week-class-time {
    margin: 0;
    color: inherit;
    font-size: 12px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.schedule-workflow .week-class .week-class-section {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    font-size: 11px;
    font-weight: 650;
}
.schedule-workflow .week-class-section::before {
    content: "";
    flex: 0 0 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--cohort-color);
}
.schedule-workflow .week-class-code,
.schedule-workflow .week-class-status {
    color: #536176;
    font-size: 10px;
    font-weight: 650;
    overflow-wrap: anywhere;
}
.schedule-workflow .week-class .week-class-subject {
    color: inherit;
    font-size: 14px;
    font-weight: 700;
    line-height: 1.2;
}
.schedule-workflow .week-class-instructor {
    color: #465469;
    font-size: 11px;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.schedule-workflow .week-class a.workflow-clash-link {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: auto;
    padding: 6px 0 0;
    border-top: 1px solid #d6dce5;
    color: #a11e35 !important;
    font-size: 11px;
    font-weight: 700;
    text-decoration: none;
}
.schedule-workflow .week-class a.workflow-clash-link span { color: inherit !important; }
.schedule-workflow .workflow-clash-link .bi-arrow-right { margin-left: auto; }
.schedule-workflow .workflow-clash-link:hover { text-decoration: underline; }
.schedule-workflow .workflow-clash-link:focus-visible { outline-offset: -2px; }
.schedule-workflow .week-day-nav{position:fixed;right:0;bottom:0;left:270px;z-index:995;display:flex;justify-content:safe center;gap:8px;overflow-x:auto;padding:11px 18px calc(11px + env(safe-area-inset-bottom));border-top:1px solid #cbd9f0;background:rgba(255,255,255,.97);box-shadow:0 -8px 24px rgba(6,35,112,.12);scrollbar-width:thin}
.schedule-workflow .week-day-nav button {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-width: 112px;
    min-height: 44px;
    padding: 8px 13px;
    border: 1px solid #cbd9f0;
    border-radius: 10px;
    background: #fff;
    color: #173559;
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
}
.schedule-workflow .week-day-nav button:hover { background: #edf4ff; }
.schedule-workflow .week-day-nav button[aria-selected="true"] {
    border-color: #084ab0;
    background: #084ab0;
    color: #fff;
}
.schedule-workflow .week-day-nav button:focus-visible {
    outline: 2px solid var(--theme-link, #1769d2);
    outline-offset: 2px;
}
html body .schedule-workflow .week-day-nav button .day-tab-count {
    min-width: 1.65rem;
    padding: 2px 5px;
    border-radius: 6px;
    background: color-mix(in srgb, currentColor 11%, transparent) !important;
    color: inherit !important;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
    line-height: 1.3;
    text-align: center;
}
.schedule-workflow .week-day-nav .bi-exclamation-triangle {
    color: #b42335 !important;
    font-size: .8em;
}
html[data-theme="dark"] body .schedule-workflow .week-day-nav .bi-exclamation-triangle,
.schedule-workflow .week-day-nav button[aria-selected="true"] .bi-exclamation-triangle {
    color: #ffb4ba !important;
}
body.toggle-sidebar .schedule-workflow .week-day-nav{left:0}
@media(max-width:1199px){.schedule-workflow .week-day-nav{left:0;justify-content:flex-start}}
@media(max-width:1100px){.schedule-workflow .cohort-legend{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.schedule-workflow .cohort-legend{grid-template-columns:minmax(0,1fr)}}
@media(prefers-reduced-motion:reduce){.schedule-workflow .cohort-key,.schedule-workflow .week-class{transition:none}.schedule-workflow .cohort-key:hover,.schedule-workflow .week-class.is-dimmed,.schedule-workflow .week-class.is-highlighted{transform:none}.schedule-workflow .week-class.is-animating{animation:none}}
@media(max-width:640px){.schedule-workflow .week-day-nav{gap:6px;padding:9px 10px calc(9px + env(safe-area-inset-bottom))}.schedule-workflow .week-day-nav button{min-width:94px;min-height:42px;padding:7px 10px;font-size:13px}}
@media(max-width:740px){.schedule-workflow .review-section{padding:16px}.schedule-workflow .cohort-legend{padding:12px;gap:9px 12px}.schedule-workflow .week-day-heading{padding:12px 14px}.schedule-workflow .week-day-heading h3{font-size:16px}}
@media(max-width:1050px){.schedule-workflow .week-room-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:740px){.schedule-workflow .review-section{padding:16px}.schedule-workflow .cohort-legend{padding:12px;gap:9px 12px}.schedule-workflow .week-room-grid{grid-template-columns:minmax(0,1fr);padding:10px}.schedule-workflow .week-day-heading{padding:12px 14px}.schedule-workflow .week-day-heading h3{font-size:16px}}
</style>
<style>
html[data-theme="dark"] body .schedule-workflow {
    --workflow-surface: var(--theme-surface, #0b0e13);
    --workflow-raised: var(--theme-surface-raised, #11161d);
    --workflow-inset: var(--theme-input, #080b10);
    --workflow-line: var(--theme-border, #5b6b7c);
    --workflow-text: var(--theme-text, #f1f4f8);
    --workflow-muted: #bdcbe0;
    color: var(--workflow-text) !important;
}
html[data-theme="dark"] body .schedule-workflow .status-line,
html[data-theme="dark"] body .schedule-workflow .status-line strong,
html[data-theme="dark"] body .schedule-workflow .cohort-year-title {
    color: var(--workflow-text) !important;
}
html[data-theme="dark"] body .schedule-workflow .cohort-legend,
html[data-theme="dark"] body .schedule-workflow .support-section,
html[data-theme="dark"] body .schedule-workflow .review-section,
html[data-theme="dark"] body .schedule-workflow .requests-section {
    color: var(--workflow-text) !important;
    background: var(--workflow-surface) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .cohort-year-group {
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .cohort-key {
    color: var(--workflow-text) !important;
    background: color-mix(in srgb, var(--cohort-color) 22%, var(--workflow-raised)) !important;
    border-color: var(--cohort-color) !important;
}
html[data-theme="dark"] body .schedule-workflow .cohort-key:hover,
html[data-theme="dark"] body .schedule-workflow .cohort-key[aria-pressed="true"] {
    background: color-mix(in srgb, var(--cohort-color) 33%, var(--workflow-raised)) !important;
}
html[data-theme="dark"] body .schedule-workflow .cohort-legend-hint,
html[data-theme="dark"] body .schedule-workflow .cohort-filter-status,
html[data-theme="dark"] body .schedule-workflow .request p,
html[data-theme="dark"] body .schedule-workflow .room-filter-status,
html[data-theme="dark"] body .schedule-workflow .week-room-details,
html[data-theme="dark"] body .schedule-workflow .week-room-count,
html[data-theme="dark"] body .schedule-workflow .week-room-empty,
html[data-theme="dark"] body .schedule-workflow .week-day-empty,
html[data-theme="dark"] body .schedule-workflow .empty-schedule {
    color: var(--workflow-muted) !important;
}
html[data-theme="dark"] body .schedule-workflow .request {
    color: var(--workflow-text) !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .room-filter-toolbar,
html[data-theme="dark"] body .schedule-workflow .week-room {
    color: var(--workflow-text) !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .room-filter-field,
html[data-theme="dark"] body .schedule-workflow .room-filter-occupied {
    color: var(--workflow-text) !important;
}
html[data-theme="dark"] body .schedule-workflow .room-filter-empty {
    color: #dce8fa !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .setup-links a {
    color: #dce8fa !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .setup-links a:hover {
    background: #1b2736 !important;
}
html[data-theme="dark"] body .schedule-workflow .button.secondary {
    color: #eaf1fa !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .button.secondary:hover:not(:disabled) {
    background: #1b2736 !important;
}
html[data-theme="dark"] body .schedule-workflow .week-day {
    background: var(--workflow-surface) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-room-heading,
html[data-theme="dark"] body .schedule-workflow .week-time-heading,
html[data-theme="dark"] body .schedule-workflow .week-hour-label {
    color: #eaf1fa !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-room-name {
    color: #eaf1fa !important;
}
html[data-theme="dark"] body .schedule-workflow .week-room-name .bi {
    color: #9bc3ff !important;
}
html[data-theme="dark"] body .schedule-workflow .week-room-type,
html[data-theme="dark"] body .schedule-workflow .week-room-capacity,
html[data-theme="dark"] body .schedule-workflow .week-room-count {
    color: #eaf1fa !important;
    background: #1a2431 !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-class {
    color: #f1f4f8 !important;
    background: color-mix(in srgb, var(--cohort-color) 28%, #161b24) !important;
    border-color: color-mix(in srgb, var(--cohort-color) 65%, #46505e) !important;
    box-shadow: none;
}
html[data-theme="dark"] body .schedule-workflow .week-class.is-highlighted {
    box-shadow: 0 0 0 3px var(--cohort-color);
}
html[data-theme="dark"] body .schedule-workflow .week-class :is(.week-class-code,.week-class-section,.week-class-instructor,.week-class-status) {
    color: #bdc9da !important;
}
html[data-theme="dark"] body .schedule-workflow .week-class a.workflow-clash-link {
    color: #ffadb8 !important;
    border-top-color: #46505e;
}
html[data-theme="dark"] body .schedule-workflow .week-day-timeline-scroll,
html[data-theme="dark"] body .schedule-workflow .week-day-timeline,
html[data-theme="dark"] body .schedule-workflow .week-room-track {
    background-color: var(--workflow-inset) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-room-track {
    --hour-line:var(--workflow-line);
    --slot-line:color-mix(in srgb,var(--workflow-line) 70%,transparent);
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-day-nav {
    background: rgba(8, 11, 16, .97) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-day-nav button:not([aria-selected="true"]) {
    color: #eaf1fa !important;
    background: var(--workflow-raised) !important;
    border-color: var(--workflow-line) !important;
}
html[data-theme="dark"] body .schedule-workflow .week-day-nav button:not([aria-selected="true"]):hover {
    background: #1b2736 !important;
}
html[data-theme="dark"] body .schedule-workflow .schedule-list summary {
    color: #dce8fa !important;
}
@media(prefers-reduced-motion:reduce){html[data-theme="dark"] body .schedule-workflow .week-day-nav button{transition:none}}
.schedule-workflow .notice.error a {
    text-decoration: underline;
    text-underline-offset: .15em;
}

html[data-theme="dark"] body .schedule-workflow .notice.error {
    background: #321c24;
    border: 1px solid #a76b7b;
    color: #ffd9df !important;
}

html[data-theme="dark"] body .schedule-workflow .notice.error strong {
    color: inherit !important;
}

html[data-theme="dark"] body .schedule-workflow .notice.error a {
    color: #ffb6c6 !important;
}

html[data-theme="dark"] body .schedule-workflow .notice.error a:focus-visible {
    outline: 2px solid #ffb6c6;
    outline-offset: 3px;
}
.schedule-workflow .workflow-clashes h3 {
    color: inherit !important;
    font-size: 1.125rem;
    margin-bottom: 6px;
}
.schedule-workflow .workflow-clashes {
    margin-bottom: 18px;
    padding: clamp(14px, 2vw, 22px);
    border: 1px solid var(--theme-border, #cbd9f0);
    border-radius: 12px;
    background: var(--theme-surface-raised, #f8faff);
}
.schedule-workflow .workflow-clash-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: baseline;
    gap: 6px 16px;
    margin-bottom: 16px;
}
.schedule-workflow .workflow-clash-header h3 { margin: 0; }
.schedule-workflow .workflow-bulk-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; }
.schedule-workflow .workflow-bulk-preview { scroll-margin-top: 96px; margin-bottom: 14px; }
.schedule-workflow .workflow-bulk-preview form { margin-top: 14px; }
.schedule-workflow .workflow-bulk-table { overflow-x: auto; }
.schedule-workflow :is(.workflow-bulk-loading, .workflow-scan-loading) { display: none; }
.schedule-workflow .workflow-clashes:has(#workflow-bulk-preview-form[data-pita-submitting="true"]) > .workflow-bulk-loading,
.schedule-workflow .review-section:has(#workflow-check-clashes-form[data-pita-submitting="true"]) > .workflow-scan-loading {
    display: block;
    margin: 0 0 14px;
    padding: 10px 14px;
    border: 1px solid var(--theme-border, #d6dce5);
    border-radius: 8px;
}
.schedule-workflow .workflow-bulk-loading .workflow-preview-loading {
    max-width: none;
    margin: 0;
    padding: 0;
}
.schedule-workflow .workflow-scan-loading {
    --scan-ink: #12447f;
    --scan-cell: #c4dcfa;
    --scan-glow: #2378d5;
    background: #eff6ff;
}
html[data-theme="dark"] .schedule-workflow .workflow-scan-loading {
    --scan-ink: #ddeeff;
    --scan-cell: #284563;
    --scan-glow: #82d6ff;
    background: #142335;
}
.schedule-workflow .workflow-scan-layout {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px 18px;
}
.schedule-workflow .workflow-scan-grid {
    position: relative;
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 4px;
    flex: 0 1 10rem;
    padding: 5px;
    overflow: hidden;
    border: 1px solid var(--scan-cell);
    border-radius: 6px;
}
.schedule-workflow .workflow-scan-grid i {
    height: 7px;
    border-radius: 2px;
    background: var(--scan-cell);
    animation: workflow-scan-cell 2.2s ease-out infinite;
    animation-delay: calc(var(--scan-column) * 160ms);
}
.schedule-workflow .workflow-scan-grid::after {
    position: absolute;
    inset: 0 auto 0 0;
    width: 24%;
    content: "";
    background: linear-gradient(90deg, transparent, var(--scan-glow));
    opacity: .55;
    animation: workflow-scan-beam 2.2s ease-in-out infinite;
}
.schedule-workflow .workflow-scan-copy { min-width: 0; color: var(--scan-ink); }
.schedule-workflow .workflow-scan-copy p { margin: 0; color: inherit; }
@keyframes workflow-scan-beam {
    0% { transform: translateX(-100%); }
    52%, 100% { transform: translateX(430%); }
}
@keyframes workflow-scan-cell {
    0%, 34%, 100% { background: var(--scan-cell); }
    12% { background: var(--scan-glow); }
}
@media (prefers-reduced-motion: reduce) {
    .schedule-workflow .workflow-scan-grid i,
    .schedule-workflow .workflow-scan-grid::after { animation: none; }
    .schedule-workflow .workflow-scan-grid::after { display: none; }
}
.schedule-workflow .workflow-clash-grid {
    display: grid;
    grid-template-columns: minmax(15rem, 1fr) minmax(0, 1.8fr);
    gap: 16px;
}
.schedule-workflow .workflow-clash-picker label { display: block; margin: 0 0 6px; }
.schedule-workflow .workflow-clash-picker .button { margin-top: 8px; }
.schedule-workflow .workflow-clash-picker .button[hidden] { display: none; }
.schedule-workflow .workflow-clash-reason {
    margin-top: 16px;
    padding: 12px;
    border: 1px solid var(--theme-border, #cbd9f0);
    border-radius: 8px;
    background: var(--theme-surface, #fff);
    color: var(--theme-text, #142b4c);
    overflow-wrap: anywhere;
}
.schedule-workflow .workflow-clash-reason h4 { margin: 0 0 6px; font-size: .95rem; }
.schedule-workflow .workflow-clash-reason ul { margin: 0; padding-inline-start: 1.25rem; }
.schedule-workflow .workflow-clash-reason li + li { margin-top: 6px; }
.schedule-workflow .workflow-clash-hours { margin: 12px 0 0; }
.schedule-workflow .workflow-clash-hours span { display: block; }
.schedule-workflow #clash-meeting {
    min-height: 44px;
    border-color: var(--theme-border, #cbd9f0);
    border-radius: 8px;
    padding-inline: 12px;
    cursor: pointer;
    text-overflow: ellipsis;
}
.schedule-workflow #clash-meeting:focus-visible {
    outline: 2px solid var(--theme-link, #1769d2);
    outline-offset: 2px;
    box-shadow: none;
}
@supports (appearance: base-select) and selector(::picker(select)) {
    .schedule-workflow #clash-meeting,
    .schedule-workflow #clash-meeting::picker(select) { appearance: base-select; }
    .schedule-workflow #clash-meeting::picker(select) {
        background: var(--theme-surface, #fff);
        color: var(--theme-text, #142b4c);
        border: 1px solid var(--theme-border, #cbd9f0);
        border-radius: 8px;
        padding: 4px;
        max-height: min(22rem, 55svh);
        overflow-y: auto;
    }
    .schedule-workflow #clash-meeting option {
        min-height: 36px;
        padding: 8px;
        border-radius: 5px;
        white-space: normal;
    }
    .schedule-workflow #clash-meeting option:is(:checked, :hover, :focus-visible) {
        background: var(--theme-surface-raised, #f0f5ff);
        color: var(--theme-link, #0750c0);
    }
}
.schedule-workflow .workflow-move {
    min-width: 0;
    padding: 16px;
    border: 1px solid var(--theme-border, #cbd9f0);
    border-radius: 10px;
    background: var(--theme-surface, #fff);
    scroll-margin-top: 96px;
}
.schedule-workflow .workflow-move h4 { margin: 0 0 6px; font-size: 1rem; }
.schedule-workflow .workflow-current { color: var(--theme-muted, #53657f); margin-bottom: 12px; }
.schedule-workflow .workflow-preview-loading {
    max-width: 32rem;
    padding-top: .375rem;
}
.schedule-workflow .workflow-preview-loading::after {
    content: "";
    display: block;
    height: .5rem;
    margin-top: .75rem;
    border-radius: 999px;
    background-color: #dbe7fa;
    background-image:
        linear-gradient(90deg, transparent, #1769d2 22%, #0076b9 64%, #69d6ff 86%, transparent),
        linear-gradient(90deg, transparent, #6799e3, transparent);
    background-size: 45% 100%, 24% 100%;
    background-repeat: no-repeat;
    animation: workflow-preview-sweep 1.45s ease-in-out infinite;
}
html[data-theme="dark"] .schedule-workflow .workflow-preview-loading::after {
    background-color: #25354b;
}
@keyframes workflow-preview-sweep {
    from { background-position: -85% 0, -45% 0; }
    to { background-position: 185% 0, 165% 0; }
}
@media (prefers-reduced-motion: reduce) {
    .schedule-workflow .workflow-preview-loading::after {
        animation: none;
        background-position: 50% 0, 15% 0;
    }
}
.schedule-workflow .workflow-move fieldset { padding: 0; border: 0; min-width: 0; }
.schedule-workflow .workflow-move legend { float: none; font-size: .875rem; font-weight: 700; }
.schedule-workflow .workflow-move-choice {
    position: relative;
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
    min-height: 44px;
    padding: 6px 10px;
    margin-bottom: 6px;
    border: 1px solid var(--theme-border, #cbd9f0);
    border-radius: 8px;
    cursor: pointer;
}
.schedule-workflow .workflow-move-choice:hover,
.schedule-workflow .workflow-move-choice:has(input:checked) {
    border-color: var(--theme-link, #1769d2);
}
.schedule-workflow .workflow-move-choice:has(input:checked) {
    background: color-mix(in srgb, var(--theme-link, #1769d2) 12%, transparent);
}
.schedule-workflow .workflow-move-choice:has(input:focus-visible) {
    outline: 2px solid var(--theme-link, #1769d2);
    outline-offset: 2px;
}
.schedule-workflow .workflow-move-choice input {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    cursor: pointer;
}
.schedule-workflow .workflow-move-mark {
    display: grid;
    place-items: center;
    width: 1.25rem;
    height: 1.25rem;
    border: 1px solid currentColor;
    border-radius: 5px;
    color: var(--theme-muted, #53657f);
}
.schedule-workflow .workflow-move-mark i { visibility: hidden; }
.schedule-workflow .workflow-move-choice input:checked + .workflow-move-mark {
    color: var(--theme-link, #1769d2);
}
.schedule-workflow .workflow-move-choice input:checked + .workflow-move-mark i { visibility: visible; }
.schedule-workflow .workflow-move form > .button { margin-top: 8px; }
@media (max-width: 740px) {
    .schedule-workflow .workflow-clash-grid { grid-template-columns: 1fr; }
}
</style>
    <link href="/css/ibm-plex-sans-v23.css" rel="stylesheet">
    <link href="../bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="../bootstrap-icons/bootstrap-icons.css" rel="stylesheet">
    <link href="../css/style.min.css" rel="stylesheet">
    <link rel="preload" as="image" href="/assets/img/pita-optimized.png">
    <link rel="preload" as="style" href="../css/style.min.css">
    <link href="../css/admin-theme.min.css?v=2" rel="stylesheet">
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main schedule-workflow">
<?php $futureTerms=array_filter($calendar,static fn($r)=>$r['start_date']>schoolDate() && $r['year_status']!=='CLOSED'); ?>
<?php if ($futureTerms): ?>
<form method="post" class="d-flex align-items-center gap-2 flex-wrap mb-3">
<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="select_term">
<label for="plan-term">Work on</label>
<select id="plan-term" name="planning_term" class="form-select w-auto" style="max-width:100%">
<option value="">Current semester (automatic)</option>
<?php foreach ($futureTerms as $upcoming): ?>
<option value="<?= calendarKey($upcoming) ?>" <?= $planning && calendarKey($working)===calendarKey($upcoming)?'selected':'' ?>><?= e($upcoming['academic_year'].' · '.$upcoming['semester_name'].' · Draft only') ?></option>
<?php endforeach; ?></select><button class="button secondary">Open term</button>
</form>
<?php endif; ?>
<?php if ($planning): ?><p class="alert alert-warning">Planning ahead. Publication opens on <?= e($working['start_date']) ?>. To leave, choose Current semester and Open term.</p><?php endif; ?>
  <div class="page-heading">
    <h1>Scheduling</h1>
    <p>Make and publish the school’s timetable.</p>
  </div>
  <?php if ($flashData): ?>
    <div class="notice <?= e($flashData['type'] === 'error' ? 'error' : 'success') ?>" role="status"><?= e($flashData['message']) ?></div>
  <?php endif; ?>

  <section class="schedule-hero" aria-labelledby="schedule-title">
    <div class="schedule-hero-layout">
      <div class="schedule-hero-copy">
        <h2 id="schedule-title">Timetable generator</h2>
        <p>Generate a weekly draft using faculty hours, subject preferences and available rooms.</p>
        <div class="current-period"><span>Schedule for</span><strong><?= e($selectedYearName ?: 'No school year selected') ?><?= $selectedSemesterName !== '' ? ' · ' . e($selectedSemesterName) : '' ?></strong></div>
        <p style="margin-top:16px"><a style="color:inherit;text-decoration:underline" href="academic-years">Set up a semester</a> · <a style="color:inherit;text-decoration:underline" href="instructor-availability.php">Set faculty hours</a></p>
      </div>
    <?php if ($schedules): ?>
      <div class="generate-panel"><a class="button generate" href="<?= $openConflicts > 0 ? '#fix-clashes' : '#review-title' ?>"><?= $openConflicts > 0 ? 'Fix clashes' : ($hasDraftToPublish ? 'Review draft' : 'View published schedule') ?></a>
        <?php if ($counts['APPROVED'] || $counts['PUBLISHED']): ?>
          <form method="post" class="add-missing-action">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="add_missing">
            <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>">
            <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
            <button class="button secondary" type="submit" data-loading-label="Finding time for missing classes…">Add missing classes</button>
          </form>
        <?php endif; ?>
        <?php if ($counts['DRAFT'] && !$counts['APPROVED'] && !$counts['PUBLISHED']): ?>
          <details class="period-change">
            <summary>Replace the draft</summary>
            <form method="post" data-loading-action="schedule">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="generate">
              <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
              <input type="hidden" name="replace_drafts" value="1">
              <input type="hidden" name="revision" value="<?= $revision ?>">
              <p class="hero-help">The saved draft stays until a complete replacement is found.</p>
              <button type="submit" class="button secondary">Regenerate draft</button>
            </form>
          </details>
        <?php endif; ?>
      </div>
    <?php elseif ($setup): ?>
      <div class="generate-panel"><a class="button generate" href="#before-generate-title">Finish setup</a></div>
    <?php else: ?>
    <form method="post" class="schedule-generate-form generate-panel" data-loading-action="schedule">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="generate">
      <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>">
      <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
      <button class="button generate" type="submit" data-loading-label="Building your schedule…">Generate schedule</button>
      <p class="generate-note" aria-live="polite"><?= (int)$readiness['course_count'] ?> courses for <?= (int)$readiness['section_count'] ?> sections. You can check the draft before publishing.</p>
    </form>
    <?php endif; ?>
    </div>
  </section>

  <div class="status-line" aria-label="Schedule progress">
    <span class="status-dot" aria-hidden="true"></span><strong><?= $counts['DRAFT'] ?> draft meetings</strong>
    <?php if ($counts['APPROVED']): ?><span>→</span><strong><?= $counts['APPROVED'] ?> approved</strong><?php endif; ?>
    <span>→</span><strong><?= $counts['PUBLISHED'] ?> published</strong>
    <?php if ($openConflicts > 0): ?><span>·</span><a href="#fix-clashes"><?= $openConflicts ?> <?= $openConflicts === 1 ? 'clash' : 'clashes' ?> to fix</a><?php endif; ?>
  </div>

  <section class="support-section" aria-labelledby="before-generate-title">
    <div><h2 id="before-generate-title">Before you start</h2><p>Check that these details are up to date. The schedule uses them to find a good fit.</p></div>
    <div>
      <?php if ($setup): ?>
        <ul><?php foreach ($setup as $route => $label): ?><li><a href="<?= e($route) ?>"><?= e($label) ?></a></li><?php endforeach; ?></ul>
      <?php endif; ?>
      <?php if ($missingHours): ?>
        <details<?= isset($setup['instructor-availability.php']) ? ' open' : '' ?>>
          <summary><?= count($missingHours) ?> <?= count($missingHours) === 1 ? 'instructor needs' : 'instructors need' ?> teaching hours</summary>
          <ul><?php foreach ($missingHours as $teacher): ?><li><a href="instructor-availability.php?instructor_id=<?= (int)$teacher['id'] ?>#add-availability"><?= e($teacher['first_name'] . ' ' . $teacher['last_name']) ?></a></li><?php endforeach; ?></ul>
        </details>
      <?php endif; ?>
    <nav class="setup-links" aria-label="Scheduling information">
      <a href="program-subjects.php">Curriculum</a>
      <a href="sections.php">Blocks</a>
      <a href="instructors.php">Faculty</a>
      <a href="instructor-availability.php">Faculty hours</a>
      <a href="faculty-preferences">Faculty Teaching Assignments</a>
      <a href="rooms.php">Rooms</a>
      <a href="term-timetables">View and print schedules</a>
    </nav>
    </div>
  </section>

  <section class="review-section" aria-labelledby="review-title">
    <div class="review-heading"><div><h2 id="review-title">Weekly timetable</h2>
      <?php if ($editable): ?><p>Drag a class by its time to preview a move. Choose <strong>Edit</strong> for other days and rooms.</p>
      <dialog id="drop-confirm" aria-label="Review class move"><h3></h3><section class="workflow-move" aria-live="polite"></section><button type="button" class="button secondary">Cancel</button></dialog>
      <?php elseif ($counts['PUBLISHED']): ?><p>Published timetable · Open the print view for a copy.</p><?php endif; ?>
    </div>
      <div class="actions">
      <a class="button secondary" href="term-timetables">View and print</a>
      </div>
    </div>
    <?php if ($unlistedScheduleCount > 0): ?><div class="notice error" role="alert"><?= $unlistedScheduleCount ?> class meetings still use unlisted room codes: <strong><?= e(implode(', ', $unlistedRoomCodes)) ?></strong>. Check <a href="rooms">room status</a> or move affected drafts to available rooms before publishing.</div><?php endif; ?>
    <?php if ($bulkPlan && $bulkPlan['year'] === $selectedYearId && $bulkPlan['semester'] === $selectedSemesterId): ?>
      <section class="workflow-clashes workflow-bulk-preview" id="bulk-clash-preview" aria-labelledby="bulk-clash-title">
        <h3 id="bulk-clash-title"><?= $bulkPlan['rebalance'] ?? false ? 'Rebalance preview' : 'Auto-fix preview' ?></h3>
        <p><?= count($bulkPlan['moves']) ?> proposed class moves · <?= count($bulkPlan['remaining']) ?> affected classes still need review.</p>
        <?php if ($bulkPlan['moves']): ?>
          <p>Instructors and class lengths stay the same. Applying moves to published classes updates the published timetable immediately.</p>
          <div class="workflow-bulk-table">
            <table class="table">
              <thead><tr><th scope="col">Class</th><th scope="col">Current meeting</th><th scope="col">Proposed meeting</th></tr></thead>
              <tbody>
              <?php foreach ($bulkPlan['moves'] as $id => $move): $current = $move['meeting']; $next = $move['option']; ?>
                <tr>
                  <th scope="row"><?= e(($meetingsById[$id]['subject_code'] ?? ('#' . $id)) . ' · ' . ($meetingsById[$id]['section_code'] ?? '')) ?></th>
                  <td><?= e(ucfirst(strtolower($current['day_of_week'])) . ' ' . scheduleTimeLabel($current['start_time']) . '–' . scheduleTimeLabel($current['end_time']) . ' · ' . ($meetingsById[$id]['room_code'] ?? '')) ?></td>
                  <td><?= e(ucfirst(strtolower($next['day_of_week'])) . ' ' . scheduleTimeLabel($next['start_time']) . '–' . scheduleTimeLabel($next['end_time']) . ' · ' . $next['room_code']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
        <?php if ($bulkPlan['remaining']): ?>
          <details>
            <summary>Classes that still need review</summary>
            <ul>
              <?php foreach ($bulkPlan['remaining'] as $id): $remaining = $meetingsById[$id] ?? null; ?>
                <li><?php if ($remaining): ?><a href="?<?= e($periodQuery) ?>&amp;preview_move=<?= (int)$id ?>#move-preview"><?= e($remaining['subject_code'] . ' · ' . $remaining['section_code'] . ' · ' . ucfirst(strtolower($remaining['day_of_week'])) . ' ' . scheduleTimeLabel($remaining['start_time'])) ?></a><?php else: ?>Meeting #<?= (int)$id ?><?php endif; ?></li>
              <?php endforeach; ?>
            </ul>
          </details>
        <?php endif; ?>
        <?php if ($bulkPlan['moves']): ?>
          <form method="post" data-loading-action="clash-move">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>">
            <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
            <input type="hidden" name="action" value="apply_bulk_clashes">
            <input type="hidden" name="bulk_plan_token" value="<?= e($bulkPlan['token']) ?>">
            <button class="button" type="submit" data-loading-label="Applying moves…">Apply proposed moves</button>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($openConflicts > 0): ?>
      <section class="workflow-clashes" id="fix-clashes" aria-labelledby="fix-clashes-title">
        <div class="workflow-clash-header">
          <h3 id="fix-clashes-title">Fix clashes <span class="badge"><?= $openConflicts ?> open</span></h3>
          <div class="workflow-bulk-actions">
            <form method="post" id="workflow-bulk-preview-form">
              <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
              <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>">
              <input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
              <input type="hidden" name="action" value="preview_bulk_clashes">
              <button class="button" type="submit" data-loading-label="Finding compatible moves…">Preview auto-fix</button>
            </form>

          </div>
        </div>
        <div class="workflow-bulk-loading" role="status">
          <p class="workflow-current workflow-preview-loading">Checking available times and rooms for compatible moves…</p>
        </div>
        <?php if ($affectedMeetings): ?>
          <div class="workflow-clash-grid">
            <form class="workflow-clash-picker" method="get" action="#move-preview">
              <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
              <label for="clash-meeting">Affected class</label>
              <select name="preview_move" id="clash-meeting" required>
                <option value="">Choose a class</option>
                <?php foreach ($affectedMeetings as $affected): ?>
                  <option value="<?= (int)$affected['id'] ?>" <?= $previewId === (int)$affected['id'] ? 'selected' : '' ?>><?= e($affected['subject_code'] . ' · ' . $affected['section_code'] . ' · ' . ucfirst(strtolower($affected['day_of_week'])) . ' ' . scheduleTimeLabel($affected['start_time'])) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="button secondary" type="submit">See suggested moves</button>
              <?php
              $renderClashReason = static function (int $id) use ($clashReasons, $clashHours): void {
                  if (!isset($clashHours[$id])) return;
              ?>
                <?php if (!empty($clashReasons[$id])): ?>
                  <h4>Why this class clashes</h4>
                  <ul><?php foreach ($clashReasons[$id] as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?></ul>
                <?php endif; ?>
                <p class="workflow-clash-hours"><strong>Recorded available hours on <?= e($clashHours[$id]['day']) ?></strong>
                  <span><?= e($clashHours[$id]['hours']) ?></span>
                </p>
              <?php }; ?>
              <div class="workflow-clash-reason" id="clash-reason" aria-live="polite" <?= isset($clashHours[$previewId]) ? '' : 'hidden' ?>>
                <?php $renderClashReason($previewId); ?>
              </div>
              <?php foreach (array_keys($affectedMeetings) as $affectedId): ?>
                <template id="clash-reasons-<?= (int)$affectedId ?>"><?php $renderClashReason((int)$affectedId); ?></template>
              <?php endforeach; ?>
            </form>
            <?php require __DIR__ . '/includes/schedule-move-preview.php'; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($selectedMeeting && !($openConflicts > 0 && $affectedMeetings)): ?>
      <section class="workflow-clashes"><?php require __DIR__ . '/includes/schedule-move-preview.php'; ?></section>
    <?php endif; ?>
    <?php if ($canPublish): ?>
      <details class="workflow-publish">
        <summary class="button">Publish schedule</summary>
        <p>Publish <?= $counts['DRAFT'] + $counts['APPROVED'] ?> class meetings for <strong><?= e($selectedYearName . ' · ' . $selectedSemesterName) ?></strong>? The final timetable will be available to print or save as a PDF.</p>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="approve_publish">
          <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
          <input type="hidden" name="revision" value="<?= $revision ?>">
          <button class="button" type="submit">Confirm publication</button>
        </form>
      </details>
    <?php endif; ?>
    <?php if ($schedules): ?>
      <div class="cohort-legend" aria-label="Year and block colors" id="cohort-legend">
        <p class="cohort-legend-hint cohort-filter-status" id="cohort-filter-status" aria-live="polite">Choose a block to highlight its classes. Choose it again to show all classes.</p>
        <?php foreach ($calendarCohortsByYear as $yearName => $yearCohorts): if (!$yearCohorts) continue; ?>
          <section class="cohort-year-group" role="group" aria-label="<?= e($yearName) ?> blocks">
            <h3 class="cohort-year-title"><?= e($yearName) ?></h3>
            <div class="cohort-blocks">
              <?php foreach ($yearCohorts as $block => $cohort): ?><button type="button" class="cohort-key" aria-pressed="false" aria-label="Highlight <?= e($cohort['label']) ?> classes" data-cohort-filter="<?= e($cohort['key']) ?>" data-cohort-count="<?= $calendarCohortCounts[$cohort['key']] ?>" style="--cohort-color:<?= e($cohort['color']) ?>;--cohort-bg:<?= e($cohort['bg']) ?>;--cohort-ink:<?= e($cohort['ink']) ?>"><i class="cohort-swatch" aria-hidden="true"></i><?= $block === 'Other' ? 'Other' : 'Block ' . e($block) ?></button><?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
      </div>
      <div class="room-filter-toolbar" role="group" aria-label="Filter the room schedule">
        <label class="room-filter-field" for="room-search">Find a room<input id="room-search" type="search" placeholder="Room number or name" autocomplete="off"></label>
        <label class="room-filter-field" for="room-type-filter">Room type<select id="room-type-filter"><option value="all">All room types</option><option value="classroom">Classrooms</option><option value="lab">Computer labs</option><option value="other">Other rooms</option></select></label>
        <label class="room-filter-occupied"><input id="occupied-rooms-only" type="checkbox"> Only rooms with classes</label>
        <p class="room-filter-status" id="room-filter-status" aria-live="polite">Showing <?= count($calendarRooms) ?> of <?= count($calendarRooms) ?> rooms</p>
      </div>
      <p class="room-filter-empty" id="room-filter-empty" hidden>No rooms match these filters. Change the search or room type.</p>
      <div class="week-calendar-wrap" role="region" aria-label="Weekly class schedule, with room rows aligned to a shared time axis.">
        <div class="week-calendar">
          <?php $firstVisibleDay = true; foreach ($weekDays as $day => $dayRooms):
            $dayCount = array_sum(array_map('count', $dayRooms));
            $dayOccupiedRoomCount = count(array_filter($dayRooms, static fn(array $roomSchedules): bool => count($roomSchedules) > 0));
          ?>
            <section class="week-day" id="day-panel-<?= e(strtolower($day)) ?>" role="tabpanel" tabindex="0" aria-labelledby="day-<?= e(strtolower($day)) ?>" data-week-panel="<?= e(strtolower($day)) ?>" <?= $firstVisibleDay ? '' : 'hidden' ?>>
              <?php if (!$firstVisibleDay): ?><template><?php endif; ?>
              <header class="week-day-heading"><h3 id="day-<?= e(strtolower($day)) ?>"><?= e(ucfirst(strtolower($day))) ?></h3><span class="week-day-count"><?= $dayCount ?> <?= $dayCount === 1 ? 'class' : 'classes' ?> · <?= $dayOccupiedRoomCount ?> of <?= count($dayRooms) ?> rooms used</span></header>
              <?php if (!$dayRooms): ?><p class="week-day-empty">No classes scheduled for this day.</p>
              <?php else: ?>
                <div class="week-day-timeline-scroll" role="region" aria-label="<?= e(ucfirst(strtolower($day))) ?> classes by time and room">
                  <div class="week-day-timeline" style="--per-hour:<?= $perHour ?>;--slot-count:<?= $calendarSlotCount ?>;grid-template-columns:220px repeat(<?= $calendarSlotCount ?>,minmax(0,1fr));grid-template-rows:<?= e($calendarRowTemplate) ?>;min-width:<?= 220 + ($calendarSlotCount * 124 / $perHour) ?>px">
                    <div class="week-time-heading" style="grid-column:1;grid-row:1">Room / time</div>
                    <?php for ($hour = $calendarStartHour; $hour < $calendarEndHour; $hour++): $hourOffset = ($hour - $calendarStartHour) * $perHour; ?>
                      <div class="week-hour-label" style="grid-column:<?= 2 + $hourOffset ?>/span <?= $perHour ?>;grid-row:1"><?= e(scheduleTimeLabel(sprintf('%02d:00:00', $hour))) ?></div>
                    <?php endfor; ?>
                    <?php foreach ($dayRooms as $roomCode => $roomSchedules):
                      $room = $calendarRoomByCode[$roomCode] ?? [];
                      $roomTypeValue = strtoupper((string)($room['room_type'] ?? 'OTHER'));
                      $roomKind = str_contains($roomTypeValue, 'LAB') ? 'lab' : (str_contains($roomTypeValue, 'CLASS') ? 'classroom' : 'other');
                      $roomTypeLabel = $roomKind === 'lab' ? 'Computer lab' : ($roomKind === 'classroom' ? 'Classroom' : ucwords(strtolower($roomTypeValue)));
                      $roomCapacity = (int)($room['capacity'] ?? 0);
                      $roomRow = $calendarRoomRows[$roomCode];
                      $roomSearchText = trim($roomCode . ' ' . (string)($room['room_name'] ?? '') . ' ' . (string)($room['building'] ?? '') . ' ' . (string)($room['floor'] ?? ''));
                      $roomStatus = strtoupper((string)($room['status'] ?? 'AVAILABLE'));
                      $roomStatusLabel = $roomStatus === 'AVAILABLE' ? '' : ucwords(strtolower(str_replace('_', ' ', $roomStatus)));
                    ?>
                      <?php if (isset($calendarFloorStarts[$roomCode])): $floorStart = $calendarFloorStarts[$roomCode]; ?>
                        <div class="week-floor-heading" data-floor-heading="<?= e($floorStart['label']) ?>" style="grid-column:1/-1;grid-row:<?= $floorStart['row'] ?>">
                          <span><i class="bi bi-building" aria-hidden="true"></i> <?= e($floorStart['label']) ?></span>
                        </div>
                      <?php endif; ?>
                      <div class="week-room-heading" data-room-code="<?= e($roomCode) ?>" data-room-kind="<?= e($roomKind) ?>" data-room-floor="<?= e(trim((string)$room['floor']) ?: 'Floor not assigned') ?>" data-room-search="<?= e($roomSearchText) ?>" data-room-occupied="<?= $roomSchedules ? '1' : '0' ?>" style="grid-column:1;grid-row:<?= $roomRow ?>">
                        <span class="week-room-name"><i class="bi bi-door-open" aria-hidden="true"></i><?= e($roomCode) ?></span>
                        <span class="week-room-details"><span class="week-room-type"><?= e($roomTypeLabel) ?></span><span class="week-room-capacity"><?= $roomCapacity > 0 ? e($roomCapacity . ' seats') : 'Capacity not set' ?></span><?php if ($roomStatusLabel !== ''): ?><span class="week-room-count"><?= e($roomStatusLabel) ?></span><?php endif; ?><span class="week-room-count"><?= count($roomSchedules) ?> <?= count($roomSchedules) === 1 ? 'class' : 'classes' ?></span></span>
                      </div>
                      <div class="week-room-track" data-day="<?= e($day) ?>" data-start="<?= $calendarStartHour * 60 ?>" data-count="<?= $calendarSlotCount ?>" data-step="<?= $gridMinutes ?>" data-room-code="<?= e($roomCode) ?>" aria-hidden="true" style="--slot-count:<?= $calendarSlotCount ?>;grid-column:2/span <?= $calendarSlotCount ?>;grid-row:<?= $roomRow ?>">
                        <?php if (!$roomSchedules): ?><span class="week-room-empty">No classes today</span><?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                    <?php foreach ($dayRooms as $roomCode => $roomSchedules): foreach ($roomSchedules as $schedule):
                      $cohort = $schedule['cohort'];
                      $startMinute = scheduleTimeMinutes($schedule['start_time']);
                      $endMinute = scheduleTimeMinutes($schedule['end_time']);
                      $startSlot = max(0, (int)floor(($startMinute - ($calendarStartHour * 60)) / $gridMinutes));
                      $durationSlots = max(1, (int)ceil(($endMinute - $startMinute) / $gridMinutes));
                      $roomRow = $calendarRoomRows[$roomCode];
                      $cardStart = str_replace(':00 ', ' ', scheduleTimeLabel($schedule['start_time']));
                      $cardEnd = str_replace(':00 ', ' ', scheduleTimeLabel($schedule['end_time']));
                      if (preg_match('/ (AM|PM)$/', $cardEnd, $meridiem) && str_ends_with($cardStart, $meridiem[0])) {
                          $cardStart = substr($cardStart, 0, -strlen($meridiem[0]));
                      }
                    ?>
                      <article class="week-class" <?php if (isset($editable[$schedule['id']])): ?>data-duration="<?= $endMinute-$startMinute ?>" data-meeting="<?= (int)$schedule['id'] ?>"<?php endif; ?> data-room-code="<?= e($roomCode) ?>" data-cohort="<?= e($cohort['key']) ?>" style="grid-column:<?= 2 + $startSlot ?>/span <?= $durationSlots ?>;grid-row:<?= $roomRow ?>;--cohort-color:<?= e($cohort['color']) ?>;--cohort-bg:<?= e($cohort['bg']) ?>;--cohort-ink:<?= e($cohort['ink']) ?>">
                        <div class="week-class-header">
                          <div class="week-class-time"><?= e($cardStart) ?>–<?= e($cardEnd) ?></div>
                          <span class="week-class-section" title="<?= e($cohort['label']) ?>" aria-label="<?= e($schedule['section_code'] . ' · ' . $cohort['label']) ?>"><?= e($schedule['section_code']) ?></span>
                        </div>
                        <div class="week-class-code"><?= e($schedule['subject_code']) ?></div>
                        <div class="week-class-subject"><?= e($schedule['subject_name']) ?></div>
                        <div class="week-class-instructor"><?= e($schedule['instructor_name']) ?></div>
                        <?php if (strtoupper((string)$schedule['status']) !== 'PUBLISHED'): ?><span class="week-class-status"><?= e($schedule['status']) ?></span><?php endif; ?>
                        <?php if (isset($clashMeetings[(int)$schedule['id']])): ?>
                          <a class="workflow-clash-link" href="?<?= e($periodQuery) ?>&amp;preview_move=<?= (int)$schedule['id'] ?>#move-preview" aria-label="Review clash for <?= e($schedule['subject_code'] . ' · ' . $schedule['section_code']) ?>"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>Fix clash</span><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                        <?php elseif (isset($editable[$schedule['id']])): ?>
                          <a class="edit-class" href="?<?= e($periodQuery) ?>&amp;preview_move=<?= (int)$schedule['id'] ?>#move-preview" aria-label="Edit <?= e($schedule['subject_code'].' '.$schedule['section_code']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i>Edit</a>
                        <?php endif; ?>
                      </article>
                    <?php endforeach; endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
              <?php if (!$firstVisibleDay): ?></template><?php endif; ?>
            </section>
            <?php $firstVisibleDay = false; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <nav class="week-day-nav" role="tablist" aria-label="Choose a weekday">
        <?php foreach ($weekDays as $day => $dayRooms):
            $dayCount = array_sum(array_map('count', $dayRooms));
            $dayKey = strtolower($day);
            $dayHasClash = false;
            foreach ($dayRooms as $meetings) {
                foreach ($meetings as $item) {
                    if (isset($clashMeetings[(int)$item['id']])) {
                        $dayHasClash = true;
                        break 2;
                    }
                }
            }
        ?>
          <button type="button" role="tab" <?= $dayHasClash ? 'aria-label="' . e(ucfirst($dayKey) . ', ' . $dayCount . ' classes, clashes to fix') . '"' : '' ?> id="day-tab-<?= e($dayKey) ?>" aria-controls="day-panel-<?= e($dayKey) ?>" aria-selected="<?= $dayKey === 'monday' ? 'true' : 'false' ?>" tabindex="<?= $dayKey === 'monday' ? '0' : '-1' ?>" data-week-tab="<?= e($dayKey) ?>">
            <?= e(ucfirst($dayKey)) ?><span class="day-tab-count"><?= $dayCount ?></span><?php if ($dayHasClash): ?><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><?php endif; ?>
          </button>
        <?php endforeach; ?>
      </nav>
      <details class="schedule-list">
        <summary>See the full schedule as a list</summary>
        <div class="table-wrap"><table><thead><tr><th>Class</th><th>Subject</th><th>Teacher</th><th>Room</th><th>Day and time</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($schedules as $schedule): ?>
          <tr><td><?= e($schedule['section_code']) ?></td><td><?= e($schedule['subject_code']) ?> · <?= e($schedule['subject_name']) ?></td><td><?= e($schedule['instructor_name']) ?></td><td><?= e($schedule['room_code']) ?></td><td><?= e(ucfirst(strtolower((string)$schedule['day_of_week']))) ?> <?= e(scheduleTimeLabel($schedule['start_time'])) ?>–<?= e(scheduleTimeLabel($schedule['end_time'])) ?></td><td><span class="badge <?= e(strtoupper((string)$schedule['status'])) ?>"><?= e($schedule['status']) ?></span></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </details>
    <?php else: ?>
      <div class="empty-schedule">No schedule yet. Press <strong>Generate schedule</strong> above to make the week.</div>
    <?php endif; ?>
  </section>

</main>
<footer id="footer" class="footer">
  <div class="copyright"><strong>Smart Class Scheduling and Conflict Detection System</strong></div>
  <div class="credits">Polytechnic Institute of Tabaco</div>
</footer>
<script src="../js/main.min.js?v=2"></script>
<script>
if (document.getElementById('drop-confirm')) {
const moveDialog = document.getElementById('drop-confirm');
const dropBody = moveDialog.querySelector('section');
let previewRequest;
moveDialog.querySelector('button').onclick = () => moveDialog.close();
moveDialog.addEventListener('close', () => previewRequest?.abort());
document.addEventListener('click', event => {
  const link = event.target.closest('a.edit-class');
  if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || !moveDialog.showModal) return;
  event.preventDefault();
  previewDrop(link.closest('[data-meeting]'));
});
async function previewDrop(card, target = null) {
  const query = new URLSearchParams({academic_year_id:<?= (int)$selectedYearId ?>, semester_id:<?= (int)$selectedSemesterId ?>,
    preview_move:card.dataset.meeting, preview_fragment:1});
  if (target) {
    query.set('drop_day', target.row.dataset.day);
    query.set('drop_room', target.row.dataset.roomCode);
    query.set('drop_minute', target.minute);
  }
  const request = previewRequest = new AbortController();
  moveDialog.querySelector('h3').textContent = target?.label ?? 'Available times and rooms';
  dropBody.textContent = 'Checking availability and conflicts…';
  moveDialog.showModal();
  try {
    const response = await fetch('?' + query, {signal:request.signal});
    const preview = new DOMParser().parseFromString(await response.text(),'text/html').querySelector('#move-preview');
    if (!response.ok || !preview || !preview.querySelector('h4, [role="alert"]')) throw Error();
    if (request.signal.aborted) return;
    const choice = preview.querySelector('[name="move_option"]');
    if (target && choice && !preview.querySelector('[data-alternatives]')) {
      choice.checked = true;
      preview.querySelector('legend').textContent = 'New time and room';
    }
    if (preview.querySelector('[data-alternatives]')) moveDialog.querySelector('h3').textContent='Choose another time or room';
    dropBody.replaceChildren(...preview.childNodes);
  } catch {
    if (!request.signal.aborted) dropBody.textContent = 'Could not check this move. Nothing changed. Refresh and try again.';
  }
}
const marker = document.createElement('div');
marker.className = 'drop-marker';
const hint = document.createElement('div');
hint.className = 'drop-hint';
document.body.append(hint);
const clockLabel = minutes => (Math.floor(minutes/60)%12 || 12) + ':' + String(minutes%60).padStart(2,'0') + (minutes>=720?' PM':' AM');
let drag;
function clearDrag() {
  if (!drag) return;
  const {card,id,frame} = drag;
  drag = null;
  cancelAnimationFrame(frame);
  card.classList.remove('moving');
  if (card.hasPointerCapture(id)) card.releasePointerCapture(id);
  marker.remove();
  hint.textContent = '';
}
function pointAtRoom() {
  const {card,x,y,offset} = drag;
  const layers = document.elementsFromPoint(x,y);
  const row = !layers.some(el=>el.matches('.week-room-heading')) &&
    layers.find(el=>el.matches('.week-room-track[data-day]'));
  drag.target = null;
  marker.remove();
  hint.style.left = Math.min(Math.max(8,x-95),innerWidth-245)+'px';
  hint.style.top = Math.max(8,y-62)+'px';
  if (!row) { hint.textContent='Drop on a room row'; return; }
  const bounds = row.getBoundingClientRect();
  const cell = bounds.width / Number(row.dataset.count);
  const index = Math.max(0,Math.round((x-offset-bounds.left)/cell));
  const minute = Number(row.dataset.start)+index*Number(row.dataset.step);
  const end = minute+Number(card.dataset.duration);
  if (end>=1440) { hint.textContent='Outside the day'; return; }
  const label = row.dataset.roomCode+' · '+clockLabel(minute)+' – '+clockLabel(end);
  hint.textContent = label;
  marker.style.left = (index*cell)+'px';
  marker.style.width = Math.min(bounds.width-index*cell,cell*Number(card.dataset.duration)/Number(row.dataset.step))+'px';
  row.append(marker);
  drag.target = {row,minute,label};
}
function scrollDrag() {
  const {scroller,x,y} = drag;
  const bounds = scroller.getBoundingClientRect();
  const left = scroller.scrollLeft, top = scrollY;
  const edge = Math.min(innerWidth,bounds.right);
  const direction = x<bounds.left+14 ? -1 : x>edge-14 ? 1 : 0;
  if (direction !== drag.direction) {
    drag.direction = direction;
    drag.edgeSince = performance.now();
  }
  if (direction && performance.now()-drag.edgeSince>350) scroller.scrollLeft+=direction*5;
  if (y<90 || y>innerHeight-65) window.scrollBy(0,y<90?-10:10);
  if (left!==scroller.scrollLeft || top!==scrollY) pointAtRoom();
  drag.frame=requestAnimationFrame(scrollDrag);
}
document.querySelectorAll('[data-meeting]').forEach(card=>{
  card.addEventListener('pointerdown',e=>{
    if (drag || !e.isPrimary || e.button!==0 || e.target.closest('a,button')) return;
    if (e.pointerType==='touch' && !e.target.closest('.week-class-header')) return;
    const rect=card.getBoundingClientRect();
    drag={card,id:e.pointerId,x:e.clientX,y:e.clientY,offset:e.clientX-rect.left+5,scroller:card.closest('.week-day-timeline-scroll')};
    card.setPointerCapture(e.pointerId);
  });
  card.addEventListener('pointermove',e=>{
    if (!drag || drag.id!==e.pointerId) return;
    if (!drag.frame && Math.hypot(e.clientX-drag.x,e.clientY-drag.y)<5) return;
    drag.x=e.clientX; drag.y=e.clientY;
    card.classList.add('moving');
    pointAtRoom();
    if (!drag.frame) drag.frame=requestAnimationFrame(scrollDrag);
  });
  card.addEventListener('pointerup',e=>{
    if (!drag || drag.id!==e.pointerId) return;
    if (drag.frame) {
      drag.x=e.clientX; drag.y=e.clientY;
      pointAtRoom();
    }
    const target=drag.target;
    clearDrag();
    if (target) previewDrop(card,target);
  });
  for (const name of ['pointercancel','lostpointercapture']) card.addEventListener(name,e=>{
    if (drag?.id===e.pointerId) clearDrag();
  });
});
window.addEventListener('blur',clearDrag);
document.addEventListener('keydown',e=>{if(e.key==='Escape') clearDrag();});
}
const clashMeetingPicker = document.getElementById('clash-meeting');
if (clashMeetingPicker) {
  const pickerForm = clashMeetingPicker.form;
  const fallbackButton = pickerForm.querySelector('button[type="submit"]');
  const reasonPanel = document.getElementById('clash-reason');
  const previewPanel = document.getElementById('move-preview');
  let pendingPreview;
  fallbackButton.hidden = true;

  function showPreviewStatus(message, loading = false) {
    const heading = document.createElement('h4');
    heading.textContent = 'Suggested moves';
    const status = document.createElement('p');
    status.className = 'workflow-current';
    status.classList.toggle('workflow-preview-loading', loading);
    status.textContent = message;
    previewPanel.replaceChildren(heading, status);
  }

  clashMeetingPicker.addEventListener('change', async () => {
    pendingPreview?.abort();
    fallbackButton.hidden = true;

    const id = clashMeetingPicker.value;
    const reasons = document.getElementById('clash-reasons-' + id);
    reasonPanel.replaceChildren();
    reasonPanel.hidden = !reasons;
    if (reasons) reasonPanel.append(reasons.content.cloneNode(true));

    if (!id) {
      showPreviewStatus('Choose an affected class to see available rooms and times.');
      return;
    }

    const request = new AbortController();
    pendingPreview = request;
    const url = new URL(pickerForm.action);
    url.search = new URLSearchParams(new FormData(pickerForm)).toString();
    url.searchParams.set('preview_fragment', '1');
    url.hash = '';
    showPreviewStatus('Finding suggested moves…', true);

    try {
      const response = await fetch(url, { signal: request.signal });
      if (!response.ok) throw new Error('Preview request failed');
      const html = new DOMParser().parseFromString(await response.text(), 'text/html');
      const contents = html.getElementById('move-preview');
      if (request.signal.aborted) return;
      if (!contents) throw new Error('Preview response missing');
      previewPanel.replaceChildren(...contents.childNodes);
    } catch (error) {
      if (request.signal.aborted) return;
      showPreviewStatus('Suggestions could not load. Select See suggested moves to try again.');
      fallbackButton.hidden = false;
    } finally {
      if (pendingPreview === request) {
        pendingPreview = null;
      }
    }
  });
}

const weekdayTabs = Array.from(document.querySelectorAll('[data-week-tab]'));
const weekdayPanels = Array.from(document.querySelectorAll('[data-week-panel]'));
const cohortLegend = document.querySelector('#cohort-legend');
const cohortFilters = Array.from(document.querySelectorAll('[data-cohort-filter]'));
const cohortFilterStatus = document.querySelector('#cohort-filter-status');
const roomSearchInput = document.querySelector('#room-search');
const roomTypeFilter = document.querySelector('#room-type-filter');
const occupiedRoomsOnly = document.querySelector('#occupied-rooms-only');
const roomFilterStatus = document.querySelector('#room-filter-status');
const roomFilterEmpty = document.querySelector('#room-filter-empty');
let activeCohort = null;

function applyCohortHighlight(animate = false) {
  const visiblePanel = document.querySelector('[data-week-panel]:not([hidden])');
  const visibleClasses = visiblePanel ? Array.from(visiblePanel.querySelectorAll('.week-class')) : [];
  const selectedFilter = cohortFilters.find(filter => filter.dataset.cohortFilter === activeCohort);
  const matchingCount = Number(selectedFilter?.dataset.cohortCount || 0);

  cohortFilters.forEach(filter => {
    const selected = filter.dataset.cohortFilter === activeCohort;
    filter.setAttribute('aria-pressed', selected ? 'true' : 'false');
  });
  cohortLegend?.classList.toggle('is-filtering', Boolean(activeCohort));

  visibleClasses.forEach(schedule => {
    const matches = Boolean(activeCohort) && schedule.dataset.cohort === activeCohort;
    schedule.classList.toggle('is-highlighted', matches);
    schedule.classList.toggle('is-dimmed', Boolean(activeCohort) && !matches);
    if (matches && animate) {
      schedule.classList.add('is-animating');
      schedule.addEventListener('animationend', () => schedule.classList.remove('is-animating'), { once: true });
    } else {
      schedule.classList.remove('is-animating');
    }
  });

  if (cohortFilterStatus) {
    cohortFilterStatus.textContent = activeCohort && selectedFilter
      ? `Highlighting ${matchingCount} ${matchingCount === 1 ? 'class' : 'classes'} for ${selectedFilter.getAttribute('aria-label').replace('Highlight ', '').replace(' classes', '')}.`
      : 'Choose a block to highlight its classes. Choose it again to show all classes.';
  }
}

cohortFilters.forEach(filter => {
  filter.addEventListener('click', () => {
    const nextCohort = filter.dataset.cohortFilter;
    activeCohort = activeCohort === nextCohort ? null : nextCohort;
    applyCohortHighlight(Boolean(activeCohort));
  });
});

function applyRoomFilters() {
  const visiblePanel = document.querySelector('[data-week-panel]:not([hidden])');
  const timeline = visiblePanel?.querySelector('.week-day-timeline');
  const roomHeadings = visiblePanel ? Array.from(visiblePanel.querySelectorAll('.week-room-heading[data-room-code]')) : [];
  if (!visiblePanel || !timeline || roomHeadings.length === 0) return;

  const search = (roomSearchInput?.value || '').trim().toLocaleLowerCase();
  const selectedType = roomTypeFilter?.value || 'all';
  const occupiedOnly = Boolean(occupiedRoomsOnly?.checked);
  const visibleRooms = new Set();

  roomHeadings.forEach(room => {
    const matchesSearch = (room.dataset.roomSearch || '').toLocaleLowerCase().includes(search);
    const matchesType = selectedType === 'all' || room.dataset.roomKind === selectedType;
    const matchesOccupancy = !occupiedOnly || room.dataset.roomOccupied === '1';
    if (matchesSearch && matchesType && matchesOccupancy) visibleRooms.add(room.dataset.roomCode);
  });

  visiblePanel.querySelectorAll('[data-room-code]').forEach(element => {
    element.hidden = !visibleRooms.has(element.dataset.roomCode);
  });
  const visibleFloors = new Set(roomHeadings.filter(room => visibleRooms.has(room.dataset.roomCode)).map(room => room.dataset.roomFloor));
  const tracks = ['52px'];
  timeline.querySelectorAll('[data-floor-heading], .week-room-heading').forEach(row => {
    if (row.hasAttribute('data-floor-heading')) {
      row.hidden = !visibleFloors.has(row.dataset.floorHeading);
      tracks.push(row.hidden ? '0px' : '36px');
    } else {
      tracks.push(row.hidden ? '0px' : 'minmax(112px,auto)');
    }
  });
  timeline.style.gridTemplateRows = tracks.join(' ');

  if (roomFilterStatus) {
    roomFilterStatus.textContent = `Showing ${visibleRooms.size} of ${roomHeadings.length} ${roomHeadings.length === 1 ? 'room' : 'rooms'}`;
  }
  if (roomFilterEmpty) roomFilterEmpty.hidden = visibleRooms.size > 0;
}

roomSearchInput?.addEventListener('input', applyRoomFilters);
roomTypeFilter?.addEventListener('change', applyRoomFilters);
occupiedRoomsOnly?.addEventListener('change', applyRoomFilters);

function activateWeekday(day, focusTab = false) {
  weekdayTabs.forEach(tab => {
    const selected = tab.dataset.weekTab === day;
    tab.setAttribute('aria-selected', selected ? 'true' : 'false');
    tab.tabIndex = selected ? 0 : -1;
    if (selected && focusTab) tab.focus();
  });
  weekdayPanels.forEach(panel => {
    const selected = panel.dataset.weekPanel === day;
    if (selected) {
      const template = panel.querySelector('template');
      if (template) template.replaceWith(template.content);
    }
    panel.hidden = !selected;
  });
  applyRoomFilters();
  applyCohortHighlight();
}
weekdayTabs.forEach((tab, index) => {
  tab.addEventListener('click', () => activateWeekday(tab.dataset.weekTab));
  tab.addEventListener('keydown', event => {
    let nextIndex = index;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % weekdayTabs.length;
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + weekdayTabs.length) % weekdayTabs.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = weekdayTabs.length - 1;
    else return;
    event.preventDefault();
    activateWeekday(weekdayTabs[nextIndex].dataset.weekTab, true);
  });
});
applyRoomFilters();
</script>
</body>
</html>
