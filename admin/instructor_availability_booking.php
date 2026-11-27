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
    $marks = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("
        SELECT sec.capacity, sec.section_code, sub.room_type
        FROM sections sec
        JOIN program_subjects ps ON ps.program_id = sec.program_id
          AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
        JOIN subjects sub ON sub.id = ps.subject_id
        WHERE sec.id = ? AND sub.id = ?
          AND sec.status = 'ACTIVE' AND sub.status = 'ACTIVE'
          AND UPPER(COALESCE(ps.semester_number, '')) IN ($marks)
        LIMIT 1
    ");
    $stmt->execute(array_merge([$sectionId, $subjectId], $codes));
    $section = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$section) {
        throw new RuntimeException('Choose an active class section with this subject in its curriculum for the selected semester.');
    }

    return $section;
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
