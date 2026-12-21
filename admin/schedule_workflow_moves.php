<?php
declare(strict_types=1);

function workflowSlotKey(array $slot): string
{
    return strtoupper($slot['day_of_week']).':'.scheduleTimeMinutes($slot['start_time']).':'.scheduleTimeMinutes($slot['end_time']);
}

// An edit preview is read-only. Resolve new teaching windows only on confirmation,
// under the schedule write lock, using the current term's recomputed candidates.
function workflowResolveSlot(PDO $pdo, array $input, string $key): int
{
    foreach ($input['slots'] as $slot) {
        if (workflowSlotKey($slot) !== $key) continue;
        $values = [$slot['day_of_week'], $slot['start_time'], $slot['end_time']];
        $find = $pdo->prepare("SELECT id FROM time_slots WHERE UPPER(day_of_week)=? AND start_time=? AND end_time=? AND UPPER(status)='AVAILABLE' ORDER BY id LIMIT 1");
        $find->execute($values);
        if ($id = $find->fetchColumn()) return (int)$id;
        $insert = $pdo->prepare("INSERT INTO time_slots (day_of_week,start_time,end_time,status) VALUES (?,?,?,'AVAILABLE') RETURNING id");
        $insert->execute($values);
        return (int)$insert->fetchColumn();
    }
    throw new RuntimeException('Teaching hours changed. Open the class again to see available times.');
}

/** Find bounded alternatives for one meeting without changing its instructor or duration. */
function workflowMoveOptions(PDO $pdo, int $yearId, int $semesterId, int $meetingId, array $officialRooms, int $targetRoom = 0, int $targetSlot = 0, ?array $input = null, array $planned = [], int $limit = 5, bool $balanceDay = false, array &$cache = [], array $destination = [], bool $includeNewHours = false): array
{
    $meeting = $cache['meetings'][$meetingId] ?? adminSchedule($pdo, $meetingId);
    if (!$meeting || (int)$meeting['academic_year_id'] !== $yearId || (int)$meeting['semester_id'] !== $semesterId
        || !in_array($meeting['status'], ['DRAFT', 'APPROVED', 'PUBLISHED'], true)) {
        throw new RuntimeException('Choose a class from the selected term.');
    }

    $input ??= loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
    $result = ['meeting' => $meeting, 'options' => []];
    $instructorId = (int)$meeting['instructor_id'];
    $duration = scheduleTimeMinutes($meeting['end_time']) - scheduleTimeMinutes($meeting['start_time']);
    if (!isset($input['instructors'][$instructorId])) {
        return $result + ['reason'=>'The assigned instructor is not active. Review the faculty record.'];
    }

    $demands = [];
    foreach ($input['demands'] as $demand) {
        $demands[$demand['section_id']][$demand['subject_id']][$demand['duration_minutes']][$demand['required_room_type']] = $demand;
    }
    $roomRows = $cache['rooms'] ??= $pdo->query('SELECT id, room_code, room_type FROM rooms')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $requirementFor = static function (array $class) use ($demands, $roomRows): ?array {
        $minutes = scheduleTimeMinutes($class['end_time']) - scheduleTimeMinutes($class['start_time']);
        $matches = $demands[$class['section_id']][$class['subject_id']][$minutes] ?? [];
        if (count($matches) === 1) {
            return reset($matches);
        }
        $isLab = str_contains(strtoupper((string)($roomRows[$class['room_id']]['room_type'] ?? '')), 'LAB');
        $matches = array_filter($matches, static fn(array $demand): bool =>
            str_contains(strtoupper($demand['required_room_type']), 'LAB') === $isLab
        );
        return count($matches) === 1 ? reset($matches) : null;
    };
    if ($duration <= 0) {
        return $result;
    }
    $requirement = $requirementFor($meeting);
    if (!$requirement) {
        return $result + ['reason'=>empty($demands[$meeting['section_id']][$meeting['subject_id']])
            ? 'No matching class in the active curriculum for this block and semester. Check the subject, block and curriculum.'
            : 'The meeting length or room type does not match the current curriculum. Review the subject hours and room type.'];
    }
    if (isset($requirement['instructor_ids']) && !in_array($instructorId,$requirement['instructor_ids'],true)) {
        return $result + ['reason'=>'The assigned instructor has no recorded qualification for this subject. Review eligibility before moving the class.'];
    }
    [$teachingHours] = instructorAvailabilityForClass($input['instructors'][$instructorId]['availability'] ?? [],$requirement);
    if (!array_filter($teachingHours,static fn($h)=>strtoupper($h['availability'] ?? 'AVAILABLE')==='AVAILABLE')) {
        return $result + ['reason'=>'No available teaching hours are recorded for this instructor and subject this semester.'];
    }

    if (!isset($cache['students'])) {
        $linkedStudents = $pdo->prepare("
            SELECT sa.schedule_id, sr.student_id
            FROM schedules s
            JOIN schedule_enrollment_assignments sa ON sa.schedule_id = s.id
            JOIN student_subject_enrollments se ON se.id = sa.enrollment_id
            JOIN student_registrations sr ON sr.id = se.registration_id
            WHERE s.academic_year_id = ? AND s.semester_id = ?
        ");
        $linkedStudents->execute([$yearId, $semesterId]);
        $cache['students'] = $linkedStudents->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);
    }
    $studentsByMeeting = $cache['students'];
    $requirement['student_ids'] = array_merge($requirement['student_ids'] ?? [], $studentsByMeeting[$meetingId] ?? []);

    if (!isset($cache['placements'])) {
        $other = $pdo->prepare("
            SELECT s.id, s.section_id, s.subject_id, s.room_id, s.instructor_id, ts.day_of_week, ts.start_time, ts.end_time
            FROM schedules s JOIN time_slots ts ON ts.id = s.time_slot_id
            WHERE s.academic_year_id = ? AND s.semester_id = ? AND s.status <> 'REJECTED'
        ");
        $other->execute([$yearId, $semesterId]);
        $cache['placements'] = $other->fetchAll(PDO::FETCH_ASSOC);
    }
    $placements = [];
    foreach ($cache['placements'] as $class) {
        if ((int)$class['id'] === $meetingId) continue;
        $class = array_replace($class, $planned[(int)$class['id']] ?? []);
        $otherRequirement = $requirementFor($class);
        // Include attendees even when an existing manual meeting has a different duration.
        $course = $demands[$class['section_id']][$class['subject_id']] ?? [];
        if ($otherRequirement === null && $course) {
            $otherRequirement = reset($course);
            $otherRequirement = reset($otherRequirement);
        }
        $placements[] = $class + [
            'block_course' => $otherRequirement['block_course'] ?? '',
            'session_type' => $otherRequirement['session_type'] ?? '',
            'student_ids' => array_merge($otherRequirement['student_ids'] ?? [], $studentsByMeeting[$class['id']] ?? []),
            'recurrence_key' => $otherRequirement['recurrence_key'] ?? '',
        ];
    }

    $state = [
        'placements' => $placements,
        'instructor_availability' => [$instructorId => $input['instructors'][$instructorId]['availability']],
        'room_availability' => array_map(static fn(array $room): array => $room['availability'], $input['rooms']),
    ];
    $rooms = $input['rooms'];
    $currentRoom = (int)$meeting['room_id'];
    if (isset($rooms[$currentRoom])) {
        $rooms = [$currentRoom => $rooms[$currentRoom]] + $rooms;
    }
    $slots = $cache['slots'] ??= $pdo->query("SELECT id, day_of_week, start_time, end_time FROM time_slots WHERE UPPER(status) = 'AVAILABLE' ORDER BY day_of_week, start_time, id")->fetchAll(PDO::FETCH_ASSOC);
    if ($includeNewHours) {
        $known = array_fill_keys(array_map('workflowSlotKey', $slots), true);
        foreach ($input['slots'] as $slot) {
            if (!isset($known[workflowSlotKey($slot)])) $slots[] = ['id'=>0] + $slot;
        }
    }
    $currentSlot = (int)$meeting['time_slot_id'];
    $dailyCounts = scheduleDailyMeetingCounts($placements);
    $weekdayOrder = array_flip(['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY']);
    $slotRank = static function (array $slot) use ($currentSlot, $dailyCounts, $weekdayOrder): array {
        $day = strtoupper($slot['day_of_week']);
        return [(int)$slot['id'] === $currentSlot ? 0 : (empty($slot['id']) ? 1 : 2), $dailyCounts[$day] ?? 0,
            $weekdayOrder[$day] ?? 7, $slot['start_time'], (int)$slot['id']];
    };
    usort($slots, static fn(array $a, array $b): int => $slotRank($a) <=> $slotRank($b));
    $currentDay = strtoupper($meeting['day_of_week']);
    $sectionDays = scheduleSectionDays($requirement);
    $otherRooms = [];
    foreach ($slots as $slot) {
        $offeredTime = false;
        $day = strtoupper($slot['day_of_week']);
        foreach ($input['blocked_slots'][$day] ?? [] as $closed) {
            if (scheduleIntervalsOverlap($slot, $closed)) continue 2;
        }
        if ($sectionDays !== null && !in_array($day, $sectionDays, true)) continue;
        if ($destination && ($day !== $destination['day'] || scheduleTimeMinutes($slot['start_time']) !== $destination['minute'])) continue;
        if ($balanceDay && ($day === $currentDay
            || ($dailyCounts[$currentDay] ?? 0) <= ($dailyCounts[$day] ?? 0)
            || ($sectionDays !== null && !in_array($day, $sectionDays, true)))) {
            continue;
        }
        $slotId = (int)$slot['id'];
        if ($targetSlot && $targetSlot !== $slotId) {
            continue;
        }
        if (scheduleTimeMinutes($slot['end_time']) - scheduleTimeMinutes($slot['start_time']) !== $duration) {
            continue;
        }
        $sameTime = strcasecmp($slot['day_of_week'], $meeting['day_of_week']) === 0
            && $slot['start_time'] === $meeting['start_time'] && $slot['end_time'] === $meeting['end_time'];
        foreach ($rooms as $roomId => $room) {
            $roomCode = (string)($roomRows[$roomId]['room_code'] ?? '');
            if ($destination && $roomCode !== $destination['room']) continue;
            if (($targetRoom && $targetRoom !== $roomId) || !isset($officialRooms[strtoupper(trim($roomCode))])
                || ($sameTime && $roomId === $currentRoom)) {
                continue;
            }
            $candidate = $slot + $requirement + [
                'subject_id' => (int)$meeting['subject_id'],
                'instructor_id' => $instructorId,
                'room_id' => $roomId,
                'room_type' => $room['type'],
                'room_capacity' => $room['capacity'],
            ];
            if (scheduleAvailabilityAllows($teachingHours, $candidate, true) && scheduleCandidateFits($candidate, $state)) {
                $option = $slot + ['room_id' => $roomId, 'room_code' => $roomCode];
                // Give the editor distinct start times before filling it with alternate rooms.
                if ($includeNewHours && $offeredTime) {
                    if (count($otherRooms) < $limit) $otherRooms[] = $option;
                    if (count($otherRooms) >= $limit) break;
                    continue;
                }
                $result['options'][] = $option;
                $offeredTime = true;
                if ($targetRoom || count($result['options']) >= $limit) {
                    return $result;
                }
            }
        }
    }
    $result['options'] = array_slice(array_merge($result['options'], $otherRooms), 0, $limit);
    return $result;
}

/** Plan compatible moves without writing to the timetable. */
function workflowBulkMovePlan(PDO $pdo, int $yearId, int $semesterId, array $officialRooms, bool $rebalance = false): array
{
    $stmt = $pdo->prepare("
        SELECT sc.schedule_id, sc.conflict_type, sc.description
        FROM schedule_conflicts sc JOIN schedules s ON s.id = sc.schedule_id
        WHERE s.academic_year_id = ? AND s.semester_id = ? AND sc.status = 'OPEN'
          AND s.status IN ('DRAFT', 'APPROVED', 'PUBLISHED')
        ORDER BY sc.id
    ");
    $stmt->execute([$yearId, $semesterId]);
    $groups = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $conflict) {
        $ids = [(int)$conflict['schedule_id']];
        if ($conflict['conflict_type'] !== 'INSTRUCTOR_AVAILABILITY') {
            preg_match_all('/Schedule #(\d+)/', (string)$conflict['description'], $references);
            $ids = array_unique(array_merge($ids, array_map('intval', $references[1])));
        }
        $groups[] = $ids;
    }

    $affected = array_count_values(array_merge([], ...$groups));
    arsort($affected);
    $input = loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
    $moves = $placements = [];
    $cache = ['meetings' => array_column(adminScheduleRows($pdo, $yearId, $semesterId), null, 'id')];
    foreach (array_keys($affected) as $id) {
        $groupsForMeeting = array_filter($groups, static fn(array $ids): bool => in_array($id, $ids, true));
        if (!$groupsForMeeting) {
            continue;
        }
        $meeting = $cache['meetings'][$id] ?? null;
        if (!$meeting || (int)$meeting['academic_year_id'] !== $yearId || (int)$meeting['semester_id'] !== $semesterId
            || !in_array($meeting['status'], ['DRAFT', 'APPROVED', 'PUBLISHED'], true)) {
            continue;
        }
        $preview = workflowMoveOptions($pdo, $yearId, $semesterId, $id, $officialRooms, 0, 0, $input, $placements, 1, false, $cache);
        if (!$preview['options']) {
            continue;
        }
        $option = $preview['options'][0];
        $placements[$id] = array_intersect_key($option, array_flip(['room_id', 'day_of_week', 'start_time', 'end_time']));
        $moves[$id] = ['meeting' => $preview['meeting'], 'option' => $option];
        $groups = array_diff_key($groups, $groupsForMeeting);
    }

    if ($rebalance) {
        $stmt = $pdo->prepare("
            SELECT s.id, ts.day_of_week FROM schedules s JOIN time_slots ts ON ts.id = s.time_slot_id
            WHERE s.academic_year_id = ? AND s.semester_id = ? AND s.status IN ('DRAFT', 'APPROVED', 'PUBLISHED')
            ORDER BY s.id
        ");
        $stmt->execute([$yearId, $semesterId]);
        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $dayCounts = scheduleDailyMeetingCounts($meetings);
        foreach ($placements as $id => $placement) {
            foreach ($meetings as $meeting) {
                if ((int)$meeting['id'] === $id) {
                    $dayCounts[$meeting['day_of_week']]--;
                    $day = $placement['day_of_week'];
                    $dayCounts[$day] = ($dayCounts[$day] ?? 0) + 1;
                    break;
                }
            }
        }
        usort($meetings, static fn(array $a, array $b): int => $dayCounts[$b['day_of_week']] <=> $dayCounts[$a['day_of_week']]);
        foreach ($meetings as $meeting) {
            $id = (int)$meeting['id'];
            if (isset($moves[$id]) || isset($affected[$id]) || count($moves) >= 96) {
                continue;
            }
            $preview = workflowMoveOptions($pdo, $yearId, $semesterId, $id, $officialRooms, 0, 0, $input, $placements, 1, true, $cache);
            if (!$preview['options']) {
                continue;
            }
            $option = $preview['options'][0];
            $placements[$id] = array_intersect_key($option, array_flip(['room_id', 'day_of_week', 'start_time', 'end_time']));
            $moves[$id] = ['meeting' => $preview['meeting'], 'option' => $option, 'balance_day' => true];
        }
    }

    return ['moves' => $moves, 'remaining' => array_values(array_unique(array_merge([], ...$groups)))];
}
