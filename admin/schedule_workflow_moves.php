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
function workflowMoveOptions(PDO $pdo, int $yearId, int $semesterId, int $meetingId, array $officialRooms, int $targetRoom = 0, int $targetSlot = 0, ?array $input = null, array $planned = [], int $limit = 5, bool $balanceDay = false, array &$cache = [], array $destination = []): array
{
    $meeting = $cache['meetings'][$meetingId] ?? adminSchedule($pdo, $meetingId);
    if (!$meeting || (int)$meeting['academic_year_id'] !== $yearId || (int)$meeting['semester_id'] !== $semesterId
        || !in_array($meeting['status'], ['DRAFT', 'APPROVED', 'PUBLISHED'], true)) {
        throw new RuntimeException('Choose a class from the selected term.');
    }

    $input ??= loadScheduleOptimizationInput($pdo, $yearId, $semesterId);
    $grid = !empty($destination['grid']);
    $result = ['meeting' => $meeting, 'options' => [], 'rejections' => [], 'grid' => [], 'time_rejections' => [], 'class_issue' => null];
    $instructorId = (int)$meeting['instructor_id'];
    $duration = scheduleTimeMinutes($meeting['end_time']) - scheduleTimeMinutes($meeting['start_time']);
    if (!isset($input['instructors'][$instructorId]['department'])
        || empty($input['instructors'][$instructorId]['availability'])) {
        $result['rejections'][] = 'The instructor has no recorded teaching hours for this term.';
        $result['class_issue'] = 'faculty_hours';
        return $result;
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
        $result['class_issue'] = 'curriculum';
        $course = $demands[$meeting['section_id']][$meeting['subject_id']] ?? [];
        $durations = array_keys($course);
        sort($durations, SORT_NUMERIC);
        if (!$durations) {
            $result['rejections'][] = 'No curriculum entry with teaching hours matches this class. Check the subject mapping for the program, year level, and semester, then verify its lecture or lab hours.';
        } elseif (!isset($course[$duration])) {
            $result['rejections'][] = sprintf(
                'This meeting is %d minutes long, but the curriculum allows %s minutes per meeting. Check the subject\'s lecture or lab hours and the meeting duration before moving it.',
                $duration,
                implode(' or ', $durations)
            );
        } else {
            $result['rejections'][] = 'More than one curriculum entry matches this meeting duration, and the current room type did not identify a unique lecture or lab requirement. Check the subject\'s lecture and lab settings and the current room type.';
        }
        return $result;
    }

    $result['qualification_missing'] = isset($requirement['instructor_ids']) &&
        !in_array($instructorId,$requirement['instructor_ids'],true);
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
    if (isset($destination['starts'])) {
        $day = $destination['day'];
        $slots = [];
        foreach ($destination['starts'] as $start) {
            $end = $start + $duration;
            if ($start < 0 || $end >= 1440) {
                $result['time_rejections'][$start] = 'The full class would extend past the end of the day.';
                continue;
            }
            $slots[] = [
                'id' => 0,
                'day_of_week' => $day,
                'start_time' => sprintf('%02d:%02d:00', intdiv($start, 60), $start % 60),
                'end_time' => sprintf('%02d:%02d:00', intdiv($end, 60), $end % 60),
            ];
        }
    } else {
        $slots = $cache['slots'] ??= $pdo->query("SELECT id, day_of_week, start_time, end_time FROM time_slots WHERE UPPER(status) = 'AVAILABLE' ORDER BY day_of_week, start_time, id")->fetchAll(PDO::FETCH_ASSOC);
    }
    if (!$destination && !$targetRoom && !$balanceDay && $limit>1) {
        $known=array_fill_keys(array_map('workflowSlotKey',$slots),true);
        foreach ($input['slots'] ?? [] as $window) {
            if (!isset($known[workflowSlotKey($window)])) $slots[]=['id'=>0]+$window;
        }
    }
    if (isset($destination['minute'])) {
        $start = $destination['minute'];
        $day = $destination['day'];
        $end = $start + $duration;
        if ($start < 0 || $end >= 1440 || !in_array($day, ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'], true)) {
            $result['rejections'][] = 'Choose a time that fits the full class on a scheduling day.';
            return $result;
        }
        $slots = array_values(array_filter($slots, static fn(array $slot): bool =>
            strtoupper($slot['day_of_week']) === $day
            && scheduleTimeMinutes($slot['start_time']) === $start
            && scheduleTimeMinutes($slot['end_time']) === $end
        ));
        if (!$slots) {
            // Preview the proposed interval without saving anything.
            $slots = [[
                'id' => 0,
                'day_of_week' => $day,
                'start_time' => sprintf('%02d:%02d:00', intdiv($start, 60), $start % 60),
                'end_time' => sprintf('%02d:%02d:00', intdiv($end, 60), $end % 60),
            ]];
        }
    }
    $currentSlot = (int)$meeting['time_slot_id'];
    $dailyCounts = scheduleDailyMeetingCounts($placements);
    $weekdayOrder = array_flip(['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY']);
    $slotRank = static function (array $slot) use ($currentSlot, $dailyCounts, $weekdayOrder): array {
        $day = strtoupper($slot['day_of_week']);
        return [(int)$slot['id'] === $currentSlot ? 0 : 1, $dailyCounts[$day] ?? 0,
            $weekdayOrder[$day] ?? 7, $slot['start_time'], (int)$slot['id']];
    };
    usort($slots, static fn(array $a, array $b): int => $slotRank($a) <=> $slotRank($b));
    $currentDay = strtoupper($meeting['day_of_week']);
    $sectionDays = scheduleSectionDays($requirement);
    // A room/time move retains the meeting's instructor. Eligibility for new
    // assignments is enforced by generation and publication, not by this move.
    foreach ($slots as $slot) {
        $day = strtoupper($slot['day_of_week']);
        $slotMinute = scheduleTimeMinutes($slot['start_time']);
        if ($destination) {
            if ($day !== $destination['day']) continue;
            if (isset($destination['period'])) {
                $slotPeriod = $slotMinute < 12 * 60 ? 'morning' : 'afternoon';
                if ($slotPeriod !== $destination['period']) continue;
            } elseif ($slotMinute !== $destination['minute']) {
                continue;
            }
        }
        foreach ($input['blocked_slots'][$day] ?? [] as $closed) {
            if (scheduleIntervalsOverlap($slot, $closed)) {
                $reason = 'The class overlaps a blocked scheduling period.';
                if ($grid) $result['time_rejections'][$slotMinute] = $reason;
                elseif ($destination) $result['rejections'][] = $reason;
                continue 2;
            }
        }
        if ($sectionDays !== null && !in_array($day, $sectionDays, true)) {
            $reason = 'The section is not scheduled to meet on that day.';
            if ($grid) $result['time_rejections'][$slotMinute] = $reason;
            elseif ($destination) $result['rejections'][] = $reason;
            continue;
        }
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
            if ($destination) $result['rejections'][] = 'The time slot does not match the class duration.';
            continue;
        }
        $sameTime = strcasecmp($slot['day_of_week'], $meeting['day_of_week']) === 0
            && $slot['start_time'] === $meeting['start_time'] && $slot['end_time'] === $meeting['end_time'];
        foreach ($rooms as $roomId => $room) {
            $roomCode = (string)($roomRows[$roomId]['room_code'] ?? '');
            if (isset($destination['room']) && $roomCode !== $destination['room']) continue;
            if ($targetRoom && $targetRoom !== $roomId) continue;
            if (!isset($officialRooms[strtoupper(trim($roomCode))]) || ($sameTime && $roomId === $currentRoom)) {
                $reason = $sameTime && $roomId === $currentRoom
                    ? 'The class is already in this room at this time.'
                    : 'This room is not available for class scheduling.';
                if ($grid) $result['grid'][$roomCode][$slotMinute] = $reason;
                elseif ($destination) $result['rejections'][] = $reason;
                continue;
            }
            $candidate = $slot + $requirement + [
                'subject_id' => (int)$meeting['subject_id'],
                'instructor_id' => $instructorId,
                'room_id' => $roomId,
                'room_type' => $room['type'],
                'room_capacity' => $room['capacity'],
            ];
            [$hours] = instructorAvailabilityForClass($state['instructor_availability'][$instructorId], $candidate);
            $rejection = scheduleAvailabilityAllows($hours, $candidate, true)
                ? scheduleCandidateRejection($candidate, $state)
                : "The class falls outside the instructor's teaching hours.";
            if ($grid) {
                // A null reason means this exact start can be previewed.
                $result['grid'][$roomCode][$slotMinute] = $rejection;
                continue;
            }
            if ($rejection === null) {
                $result['options'][] = $slot + ['room_id' => $roomId, 'room_code' => $roomCode];
                if ($targetRoom || count($result['options']) >= $limit) {
                    return $result;
                }
            } elseif ($destination) {
                $result['rejections'][] = $rejection;
            }
        }
    }
    return $result;
}

/** Plan compatible moves without writing to the timetable. */
function workflowBulkMovePlan(PDO $pdo, int $yearId, int $semesterId, array $officialRooms, bool $rebalance = false, ?array $liveConflicts = null): array
{
    if ($liveConflicts === null) {
        $stmt = $pdo->prepare("
            SELECT sc.schedule_id, sc.conflict_type, sc.description
            FROM schedule_conflicts sc JOIN schedules s ON s.id = sc.schedule_id
            WHERE s.academic_year_id = ? AND s.semester_id = ? AND sc.status = 'OPEN'
              AND s.status IN ('DRAFT', 'APPROVED', 'PUBLISHED')
            ORDER BY sc.id
        ");
        $stmt->execute([$yearId, $semesterId]);
        $liveConflicts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $groups = [];
    foreach ($liveConflicts as $conflict) {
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
