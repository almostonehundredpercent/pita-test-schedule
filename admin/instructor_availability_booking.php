<?php
declare(strict_types=1);

require_once __DIR__ . '/schedule_conflict_helper.php';
require_once __DIR__ . '/schedule_optimizer.php';

function prepareAvailabilityBooking(
    PDO $pdo,
    int $sectionId,
    int $subjectId,
    string $semesterName
): array {
    $semester = strtoupper(trim($semesterName));
    $codes = match (true) {
        str_contains($semester, '1'), str_contains($semester, 'FIRST') => ['1ST', '1', 'FIRST', '1ST SEMESTER'],
        str_contains($semester, '2'), str_contains($semester, 'SECOND') => ['2ND', '2', 'SECOND', '2ND SEMESTER'],
        default => ['SUMMER', '3', '3RD'],
    };
    $selectedSemesterLabel = match (true) {
        str_contains($semester, '1'), str_contains($semester, 'FIRST') => '1st Semester',
        str_contains($semester, '2'), str_contains($semester, 'SECOND') => '2nd Semester',
        default => 'Summer',
    };

    $sectionStmt = $pdo->prepare("
        SELECT sec.id, sec.program_id, sec.year_level_id, sec.capacity, sec.section_code, sec.status,
               p.program_code, p.program_name, yl.year_number, yl.year_name
        FROM sections sec
        LEFT JOIN programs p ON p.id = sec.program_id
        LEFT JOIN year_levels yl ON yl.id = sec.year_level_id
        WHERE sec.id = ?
        LIMIT 1
    ");
    $sectionStmt->execute([$sectionId]);
    $section = $sectionStmt->fetch(PDO::FETCH_ASSOC);
    if (!$section) {
        throw new RuntimeException('The selected class section could not be found. Choose an existing section.');
    }
    if (strtoupper((string)$section['status']) !== 'ACTIVE') {
        throw new RuntimeException('Section ' . $section['section_code'] . ' is inactive. Activate it in Sections or choose an active section.');
    }

    $subjectStmt = $pdo->prepare("
        SELECT id, subject_code, subject_name, status, room_type
        FROM subjects
        WHERE id = ?
        LIMIT 1
    ");
    $subjectStmt->execute([$subjectId]);
    $subject = $subjectStmt->fetch(PDO::FETCH_ASSOC);
    if (!$subject) {
        throw new RuntimeException('The selected subject could not be found. Choose a subject from the list.');
    }
    $subjectLabel = trim((string)$subject['subject_code'] . ' · ' . (string)$subject['subject_name']);
    if (strtoupper((string)$subject['status']) !== 'ACTIVE') {
        throw new RuntimeException('Subject ' . $subjectLabel . ' is inactive. Reactivate it in Subjects before scheduling.');
    }

    $programLabel = trim((string)($section['program_code'] ?: $section['program_name'] ?: 'the selected program'));
    $yearLabel = trim((string)($section['year_name'] ?: 'Year ' . $section['year_number']));
    $sectionContext = $programLabel . ($yearLabel !== '' ? ' ' . $yearLabel : '');

    $assignmentStmt = $pdo->prepare("
        SELECT ps.program_id, ps.year_level_id, ps.semester_number,
               p.program_code, p.program_name, yl.year_number, yl.year_name
        FROM program_subjects ps
        LEFT JOIN programs p ON p.id = ps.program_id
        LEFT JOIN year_levels yl ON yl.id = ps.year_level_id
        WHERE ps.subject_id = ?
        ORDER BY p.program_code, yl.year_number, ps.semester_number
    ");
    $assignmentStmt->execute([$subjectId]);
    $assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

    $sectionAssignments = array_values(array_filter(
        $assignments,
        static fn(array $assignment): bool =>
            (int)$assignment['program_id'] === (int)$section['program_id'] &&
            ($assignment['year_level_id'] === null ||
                (int)$assignment['year_level_id'] === (int)$section['year_level_id'])
    ));
    $matchingSemester = array_values(array_filter(
        $sectionAssignments,
        static fn(array $assignment): bool =>
            ($assignment['semester_number'] === null || in_array(strtoupper(trim((string)$assignment['semester_number'])), $codes, true))
    ));

    if (!$matchingSemester) {
        if ($sectionAssignments) {
            $assignedTerms = array_values(array_unique(array_map(
                static function (array $assignment): string {
                    return match (strtoupper(trim((string)$assignment['semester_number']))) {
                        '1ST', '1', 'FIRST', '1ST SEMESTER' => '1st Semester',
                        '2ND', '2', 'SECOND', '2ND SEMESTER' => '2nd Semester',
                        'SUMMER', '3', '3RD' => 'Summer',
                        default => (string)($assignment['semester_number'] ?: 'an unspecified semester'),
                    };
                },
                $sectionAssignments
            )));
            throw new RuntimeException(
                'Subject ' . $subjectLabel . ' is assigned to ' . $sectionContext . ' for ' .
                implode(', ', $assignedTerms) . ', but ' . $selectedSemesterLabel .
                ' is selected. Check the Semester field or the subject assignment in Program Subjects.'
            );
        }

        if ($assignments) {
            $otherContexts = array_values(array_unique(array_map(
                static function (array $assignment): string {
                    $program = trim((string)($assignment['program_code'] ?: $assignment['program_name'] ?: 'Unknown program'));
                    $year = trim((string)($assignment['year_name'] ?: (
                        $assignment['year_number'] !== null ? 'Year ' . $assignment['year_number'] : 'all years'
                    )));
                    $term = match (strtoupper(trim((string)$assignment['semester_number']))) {
                        '1ST', '1', 'FIRST', '1ST SEMESTER' => '1st Semester',
                        '2ND', '2', 'SECOND', '2ND SEMESTER' => '2nd Semester',
                        'SUMMER', '3', '3RD' => 'Summer',
                        default => (string)($assignment['semester_number'] ?: 'unspecified semester'),
                    };
                    return $program . ' ' . $year . ', ' . $term;
                },
                $assignments
            )));
            throw new RuntimeException(
                'Subject ' . $subjectLabel . ' is not assigned to ' . $sectionContext .
                '. Its curriculum assignment is ' . implode('; ', $otherContexts) .
                '. Check the selected subject and section, or update the assignment in Program Subjects.'
            );
        }

        throw new RuntimeException(
            'Subject ' . $subjectLabel . ' has no curriculum assignment. Assign it to the correct program, year, and semester in Program Subjects before booking it.'
        );
    }

    return [
        'capacity' => $section['capacity'],
        'section_code' => $section['section_code'],
        'room_type' => $subject['room_type'],
    ];
}

function saveAvailabilityClass(PDO $pdo, array $class, array $section, int $userId): void
{
    $roomStmt = $pdo->prepare("
        SELECT room_code, capacity, room_type FROM rooms
        WHERE id = ? AND status = 'AVAILABLE'
          AND UPPER(room_type) IN ('CLASSROOM', 'REGULAR', 'LABORATORY', 'LAB')
    ");
    $roomStmt->execute([$class['room_id']]);
    $room = $roomStmt->fetch(PDO::FETCH_ASSOC);
    if (!$room) {
        throw new RuntimeException('Choose an available classroom or laboratory.');
    }

    $isLab = str_contains(strtoupper($room['room_type']), 'LAB');
    $needsLab = str_contains(strtoupper($section['room_type']), 'LAB');
    if ($isLab !== $needsLab || (int)$room['capacity'] < (int)$section['capacity']) {
        throw new RuntimeException('Room ' . $room['room_code'] . ' does not fit the class size or subject room type.');
    }

    $conflicts = getConflictsForProposedSchedule($pdo, $class);
    if ($conflicts) {
        throw new RuntimeException(buildScheduleConflictMessage($conflicts));
    }

    $roomHours = $pdo->prepare('SELECT day_of_week, start_time, end_time, availability FROM room_availability WHERE room_id = ?');
    $roomHours->execute([$class['room_id']]);
    if (!scheduleAvailabilityAllows($roomHours->fetchAll(PDO::FETCH_ASSOC), $class)) {
        throw new RuntimeException('Room ' . $room['room_code'] . ' is unavailable during the selected hours.');
    }

    $slotStmt = $pdo->prepare('SELECT id, status FROM time_slots
        WHERE UPPER(day_of_week) = ? AND start_time = ? AND end_time = ? ORDER BY id LIMIT 1');
    $slotTime = [$class['day_of_week'], $class['start_time'], $class['end_time']];
    $slotStmt->execute($slotTime);
    $slot = $slotStmt->fetch(PDO::FETCH_ASSOC);
    if ($slot) {
        if ($slot['status'] !== 'AVAILABLE') {
            throw new RuntimeException('The selected time slot is marked unavailable.');
        }
        $slotId = (int)$slot['id'];
    } else {
        $newSlot = $pdo->prepare("INSERT INTO time_slots (day_of_week, start_time, end_time, status)
            VALUES (?, ?, ?, 'AVAILABLE') RETURNING id");
        $newSlot->execute($slotTime);
        $slotId = (int)$newSlot->fetchColumn();
    }

    $insert = $pdo->prepare("INSERT INTO schedules
        (academic_year_id, semester_id, section_id, subject_id, instructor_id, room_id, time_slot_id, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?) RETURNING id");
    $insert->execute([
        $class['academic_year_id'], $class['semester_id'], $class['section_id'], $class['subject_id'],
        $class['instructor_id'], $class['room_id'], $slotId, $userId,
    ]);
    $scheduleId = (int)$insert->fetchColumn();
    $snapshot = loadScheduleForConflict($pdo, $scheduleId);
    if (!$snapshot) {
        throw new RuntimeException('The draft class could not be recorded.');
    }
    $history = $pdo->prepare("INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data)
        VALUES (?, 'CREATED', ?, NULL, ?)");
    $history->execute([$scheduleId, $userId, json_encode($snapshot, JSON_THROW_ON_ERROR)]);
}
