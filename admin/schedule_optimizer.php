<?php
declare(strict_types=1);

require_once __DIR__ . '/instructor_availability_scope.php';

/**
 * Bounded PHP constraint search for recurring weekly class meetings.
 * Inputs are normalized by schedule_optimizer_data.php; no database calls are
 * made from the search loop.
 */

function scheduleTimeMinutes(string $time): int
{
    [$hours, $minutes] = array_pad(array_map('intval', explode(':', $time)), 2, 0);
    return ($hours * 60) + $minutes;
}

function scheduleIntervalsOverlap(array $left, array $right): bool
{
    return strtoupper((string)$left['day_of_week']) === strtoupper((string)$right['day_of_week'])
        && scheduleTimeMinutes((string)$left['start_time']) < scheduleTimeMinutes((string)$right['end_time'])
        && scheduleTimeMinutes((string)$left['end_time']) > scheduleTimeMinutes((string)$right['start_time']);
}

function scheduleWindowContains(array $window, array $candidate): bool
{
    return scheduleTimeMinutes((string)$candidate['start_time']) >= scheduleTimeMinutes((string)$window['start_time'])
        && scheduleTimeMinutes((string)$candidate['end_time']) <= scheduleTimeMinutes((string)$window['end_time']);
}

function scheduleAvailabilityAllows(array $records, array $candidate, bool $requiresHours = false): bool
{
    if (!$records) {
        return !$requiresHours;
    }

    $day = strtoupper((string)$candidate['day_of_week']);
    $dayRecords = array_values(array_filter(
        $records,
        static fn(array $record): bool => strtoupper((string)($record['day_of_week'] ?? '')) === $day
    ));
    if (!$dayRecords) {
        return !$requiresHours;
    }

    $available = array_values(array_filter(
        $dayRecords,
        static fn(array $record): bool => strtoupper((string)($record['availability'] ?? 'AVAILABLE')) === 'AVAILABLE'
    ));
    foreach ($dayRecords as $record) {
        if (strtoupper((string)($record['availability'] ?? 'AVAILABLE')) === 'UNAVAILABLE'
            && scheduleIntervalsOverlap($candidate, $record)) {
            return false;
        }
    }

    if (!$available) {
        return !$requiresHours;
    }

    foreach ($available as $window) {
        if (scheduleWindowContains($window, $candidate)) {
            return true;
        }
    }
    if (count($available) < 2) return false;
    // Saved periods can arrive in any order. Only continuous coverage counts.
    usort($available, static fn($a,$b) => scheduleTimeMinutes($a['start_time']) <=> scheduleTimeMinutes($b['start_time']));
    $covered = scheduleTimeMinutes($candidate['start_time']);
    $end = scheduleTimeMinutes($candidate['end_time']);
    foreach ($available as $window) {
        if (scheduleTimeMinutes($window['start_time']) > $covered) break;
        $covered = max($covered, scheduleTimeMinutes($window['end_time']));
        if ($covered >= $end) return true;
    }
    return false;
}

function scheduleCandidateFits(array $candidate, array $state): bool
{
    return scheduleCandidateRejection($candidate, $state) === null;
}

function scheduleCandidateRejection(array $candidate, array $state): ?string
{
    $roomCapacity = (int)($candidate['room_capacity'] ?? 0);
    $requiredCapacity = (int)($candidate['required_capacity'] ?? 0);
    if ($roomCapacity < $requiredCapacity) {
        return "The room does not have enough seats for this class.";
    }

    $requiredType = strtoupper((string)($candidate['required_room_type'] ?? 'CLASSROOM'));
    $roomType = strtoupper((string)($candidate['room_type'] ?? 'CLASSROOM'));
    $needsLab = str_contains($requiredType, 'LAB');
    if ($needsLab !== str_contains($roomType, 'LAB')) {
        return "The class needs a different room type.";
    }

    $start = scheduleTimeMinutes((string)$candidate['start_time']);
    $end = scheduleTimeMinutes((string)$candidate['end_time']);
    if ($end <= $start || (isset($candidate['duration_minutes']) && $end - $start !== (int)$candidate['duration_minutes'])) {
        return "The time slot does not match the class duration.";
    }

    $sectionGroup = $state['section_day_groups'][(int)$candidate['section_id']] ?? scheduleSectionDays($candidate);
    if (is_string($sectionGroup)) {
        $sectionGroup = scheduleSectionDays(['meeting_pattern'=>strtoupper($sectionGroup)]);
    }
    if (is_array($sectionGroup) && $sectionGroup
        && !in_array(strtoupper((string)$candidate['day_of_week']), array_map('strtoupper', $sectionGroup), true)) {
        return "The section is not scheduled to meet on that day.";
    }

    $instructorRecords = $state['instructor_availability'][(int)$candidate['instructor_id']] ?? [];
    [$instructorRecords, $requiresHours] = instructorAvailabilityForClass($instructorRecords, $candidate);
    if (!scheduleAvailabilityAllows($instructorRecords, $candidate, $requiresHours)) {
        return "The class falls outside the instructor's teaching hours.";
    }
    $roomRecords = $state['room_availability'][(int)$candidate['room_id']] ?? [];
    if (!scheduleAvailabilityAllows($roomRecords, $candidate)) {
        return "The room is unavailable at this time.";
    }

    $candidateStudents = array_fill_keys(array_map('intval', $candidate['student_ids'] ?? []), true);
    foreach ($state['placements'] ?? [] as $placed) {
        if (!empty($candidate['block_course']) && $candidate['block_course'] === ($placed['block_course'] ?? null)) {
            if ($candidate['instructor_id'] !== $placed['instructor_id']) return "This course must keep the same instructor for the section.";
            if ($candidate['session_type'] === $placed['session_type'] && $candidate['day_of_week'] === $placed['day_of_week']) return "The section already has this type of session for the course that day.";
        }
        if (!empty($candidate['recurrence_key']) && $candidate['recurrence_key'] === ($placed['recurrence_key'] ?? null)) {
            if (strtoupper((string)$candidate['day_of_week']) === strtoupper((string)$placed['day_of_week'])
                || (string)$candidate['start_time'] !== (string)$placed['start_time']
                || (string)$candidate['end_time'] !== (string)$placed['end_time']
                || (int)$candidate['instructor_id'] !== (int)$placed['instructor_id']
                || (int)$candidate['room_id'] !== (int)$placed['room_id']) {
                return "This recurring class must keep the same time, room, and instructor across its meetings.";
            }
        }
        if (!scheduleIntervalsOverlap($candidate, $placed)) {
            continue;
        }
        if ((int)$candidate['instructor_id'] === (int)$placed['instructor_id']) {
            return "The instructor already has another class at this time.";
        }
        if ((int)$candidate['room_id'] === (int)$placed['room_id']) {
            return "Another class is booked in this room at this time.";
        }
        if ((int)$candidate['section_id'] === (int)$placed['section_id']) {
            return "This section already has another class at this time.";
        }
        foreach ($placed['student_ids'] ?? [] as $studentId) {
            if (isset($candidateStudents[(int)$studentId])) {
                return "One or more enrolled students already have a class at this time.";
            }
        }
    }

    return null;
}

function scheduleSectionDays(array $demand): ?array
{
    if (!empty($demand['allowed_days']) && is_array($demand['allowed_days'])) {
        return array_map('strtoupper', $demand['allowed_days']);
    }
    return match ($demand['meeting_pattern'] ?? 'FLEX') {
        'MWF' => ['MONDAY','WEDNESDAY','FRIDAY'],
        'TTH' => ['TUESDAY','THURSDAY'],
        default => null,
    };
}

function scheduleDemandCandidates(array $demand, array $input): array
{
    $instructors = $input['instructors'] ?? [];
    $rooms = $input['rooms'] ?? [];
    $sessionType = strtoupper((string)($demand['session_type'] ?? 'CLASS'));
    $instructorIds = array_map('intval', $demand['instructor_ids'] ?? array_keys($instructors));
    $preferredInstructorIds = array_fill_keys(array_map('intval', $demand['preferred_instructor_ids'] ?? []), true);
    $roomIds = array_map('intval', $demand['room_ids'] ?? array_keys($rooms));
    $days = scheduleSectionDays($demand);
    $studentIds = array_values(array_unique(array_map('intval', $demand['student_ids'] ?? [])));
    $enrollmentIds = array_values(array_unique(array_map('intval', $demand['enrollment_ids'] ?? [])));
    $candidates = [];
    $hoursByInstructor = [];
    foreach ($instructorIds as $instructorId) {
        $records = $instructors[$instructorId]['availability'] ?? [];
        $hoursByInstructor[$instructorId] = instructorAvailabilityForClass($records, $demand);
    }

    foreach ($input['slots'] ?? [] as $slotIndex => $slot) {
        $slotDay = strtoupper((string)$slot['day_of_week']);
        if ($days !== null && !in_array($slotDay, $days, true)) {
            continue;
        }
        if (scheduleTimeMinutes((string)$slot['end_time']) - scheduleTimeMinutes((string)$slot['start_time']) !== (int)$demand['duration_minutes']) {
            continue;
        }
        $slotCandidates = [];
        $validInstructors = [];
        foreach ($instructorIds as $instructorId) {
            $instructor = $instructors[$instructorId] ?? $instructors[(string)$instructorId] ?? null;
            if (!$instructor) {
                continue;
            }
            $instructorAvailability = $instructor['availability'] ?? [];
            [$subjectHours, $requiresHours] = $hoursByInstructor[$instructorId];
            if (!scheduleAvailabilityAllows($subjectHours, $slot, $requiresHours || !empty($instructor['require_hours']))) {
                continue;
            }
            $validInstructors[$instructorId] = [
                'preferred_subject' => $requiresHours || isset($instructor['preferences'][(int)($demand['subject_id'] ?? 0)]),
                'department_match' => isset($preferredInstructorIds[$instructorId])
                    || (!isset($demand['preferred_instructor_ids']) && !empty($instructor['department_match'])),
                'availability' => $instructorAvailability,
            ];
        }
        $validRooms = [];
        $requiredCapacity = (int)($demand['required_capacity'] ?? 0);
        $requiredType = strtoupper((string)($demand['required_room_type'] ?? ($sessionType === 'LAB' ? 'LABORATORY' : 'CLASSROOM')));
        foreach ($roomIds as $roomId) {
            $room = $rooms[$roomId] ?? $rooms[(string)$roomId] ?? null;
            if (!$room) {
                continue;
            }
            $roomCapacity = (int)($room['capacity'] ?? 0);
            $roomType = strtoupper((string)($room['type'] ?? $room['room_type'] ?? 'CLASSROOM'));
            if ($roomCapacity < $requiredCapacity
                || str_contains($roomType, 'LAB') !== str_contains($requiredType, 'LAB')
                || !scheduleAvailabilityAllows($room['availability'] ?? [], $slot)) {
                continue;
            }
            $validRooms[$roomId] = [
                'type' => (string)($room['type'] ?? $room['room_type'] ?? 'CLASSROOM'),
                'capacity' => $roomCapacity,
                'availability' => $room['availability'] ?? [],
            ];
        }

        uasort($validInstructors, static fn(array $a, array $b): int => [$b['preferred_subject'],$b['department_match']] <=> [$a['preferred_subject'],$a['department_match']]);
        uasort($validRooms, static fn(array $a, array $b): int => ($a['capacity'] - $requiredCapacity) <=> ($b['capacity'] - $requiredCapacity));
        $instructorKeys = array_keys($validInstructors);
        $roomKeys = array_keys($validRooms);
        $chosenInstructors = [];
        $chosenRooms = [];
        if ($instructorKeys && $roomKeys) {
            // Spread simultaneous blocks across rooms. Repeat meetings must
            // sample the same resources at the same time on different days.
            $windowSeed = !empty($demand['recurrence_key'])
                ? intdiv(scheduleTimeMinutes($slot['start_time']), 15)
                : (int)$slotIndex;
            $instructorOffset = $windowSeed % count($instructorKeys);
            $roomOffset = ($windowSeed + (int)$demand['section_id']) % count($roomKeys);
            $chosenInstructors = [
                $instructorKeys[0],
                $instructorKeys[$instructorOffset],
                $instructorKeys[($instructorOffset + 1) % count($instructorKeys)],
            ];
            $chosenRooms = [
                $roomKeys[$roomOffset],
                $roomKeys[($roomOffset + 1) % count($roomKeys)],
            ];
        }
        $pairs = [];
        foreach (array_unique($chosenInstructors) as $instructorId) {
            foreach (array_unique($chosenRooms) as $roomId) {
                $pairs[(int)$instructorId . ':' . (int)$roomId] = [(int)$instructorId, (int)$roomId];
            }
        }
        foreach ($pairs as [$instructorId, $roomId]) {
            $instructor = $validInstructors[$instructorId];
            $room = $validRooms[$roomId];
            $candidate = [
                'demand_id' => (string)$demand['demand_id'],
                'block_course' => $demand['block_course'] ?? '',
                'recurrence_key' => (string)($demand['recurrence_key'] ?? ''),
                'section_id' => (int)$demand['section_id'],
                'section_code' => (string)($demand['section_code'] ?? ''),
                'subject_id' => (int)($demand['subject_id'] ?? 0),
                'subject_code' => (string)($demand['subject_code'] ?? ''),
                'session_type' => $sessionType,
                'duration_minutes' => (int)$demand['duration_minutes'],
                'required_capacity' => $requiredCapacity,
                'required_room_type' => $requiredType,
                'student_ids' => $studentIds,
                'enrollment_ids' => $enrollmentIds,
                'cohort_key' => (string)($demand['cohort_key'] ?? ('section:' . (int)$demand['section_id'])),
                'instructor_id' => $instructorId,
                'preferred_subject' => $instructor['preferred_subject'],
                'instructor_department_match' => (bool)$instructor['department_match'],
                'instructor_availability' => $instructor['availability'],
                'room_id' => $roomId,
                'room_type' => $room['type'],
                'room_capacity' => (int)$room['capacity'],
                'room_availability' => $room['availability'],
                'time_slot_id' => (int)$slot['id'],
                'day_of_week' => $slotDay,
                'start_time' => (string)$slot['start_time'],
                'end_time' => (string)$slot['end_time'],
            ];
            if (scheduleCandidateFits($candidate, [
                'placements' => $input['existing'] ?? [],
                'section_day_groups' => $input['section_day_groups'] ?? [],
                'instructor_availability' => [(int)$instructorId => $candidate['instructor_availability']],
                'room_availability' => [(int)$roomId => $candidate['room_availability']],
            ])) {
                $slotCandidates[] = $candidate;
            }
        }
        usort($slotCandidates, static function (array $a, array $b): int {
            $aScore = ($a['preferred_subject'] ? 0 : 1000) + ($a['room_capacity'] - $a['required_capacity']) * 2 + ($a['instructor_department_match'] ? 0 : 250);
            $bScore = ($b['preferred_subject'] ? 0 : 1000) + ($b['room_capacity'] - $b['required_capacity']) * 2 + ($b['instructor_department_match'] ? 0 : 250);
            return $aScore <=> $bScore;
        });
        $candidates = array_merge($candidates, $slotCandidates);
    }

    // Bound the total domain per meeting so a whole-school request does not
    // retain every resource Cartesian product. Round-robin across time windows
    // keeps day and start-time variety while preserving room/instructor options.
    $candidateLimit = 96;
    if (count($candidates) > $candidateLimit) {
        $byWindow = [];
        foreach ($candidates as $candidate) {
            $key = strtoupper((string)$candidate['day_of_week']) . '|' . $candidate['start_time'] . '|' . $candidate['end_time'];
            $byWindow[$key][] = $candidate;
        }
        $limited = [];
        $round = 0;
        do {
            $found = false;
            foreach ($byWindow as $windowCandidates) {
                if (isset($windowCandidates[$round])) {
                    $limited[] = $windowCandidates[$round];
                    $found = true;
                    if (count($limited) >= $candidateLimit) {
                        break 2;
                    }
                }
            }
            $round++;
        } while ($found);
        $candidates = $limited;
    }
    return $candidates;
}

function scheduleDailyMeetingCounts(array $placements): array
{
    return array_count_values(array_map('strtoupper', array_column($placements, 'day_of_week')));
}

function schedulePlacementCost(array $candidate, array $placements, array $dailyCounts): int
{
    $attendees = $candidate['student_ids'] ?: ['cohort:' . $candidate['cohort_key']];
    $cost = 0;
    foreach ($attendees as $attendee) {
        $sameDay = [];
        foreach ($placements as $placed) {
            // Existing timetable rows may only identify the section.
            $placedAttendees = ($placed['student_ids'] ?? [])
                ?: ['cohort:' . ($placed['cohort_key'] ?? 'section:' . (int)$placed['section_id'])];
            if (in_array($attendee, $placedAttendees, true)
                && strtoupper((string)$placed['day_of_week']) === strtoupper((string)$candidate['day_of_week'])) {
                $sameDay[] = $placed;
            }
        }
        if (!$sameDay) {
            $cost += 10000;
        } else {
            $intervals = array_merge($sameDay, [$candidate]);
            usort($intervals, static fn(array $a, array $b): int => scheduleTimeMinutes((string)$a['start_time']) <=> scheduleTimeMinutes((string)$b['start_time']));
            $occupied = 0;
            $spanStart = scheduleTimeMinutes((string)$intervals[0]['start_time']);
            $spanEnd = scheduleTimeMinutes((string)$intervals[0]['end_time']);
            foreach ($intervals as $interval) {
                $start = scheduleTimeMinutes((string)$interval['start_time']);
                $end = scheduleTimeMinutes((string)$interval['end_time']);
                $occupied += max(0, $end - $start);
                $spanStart = min($spanStart, $start);
                $spanEnd = max($spanEnd, $end);
            }
            $cost += max(0, $spanEnd - $spanStart - $occupied) * 25;
            if ($occupied > 480) {
                $cost += ($occupied - 480) * 100;
            }
        }
    }
    $cost = intdiv($cost, count($attendees));
    $cost += ($dailyCounts[strtoupper((string)$candidate['day_of_week'])] ?? 0) * 4000;
    $cost += max(0, $candidate['room_capacity'] - $candidate['required_capacity']) * 2;
    $cost += !empty($candidate['preferred_subject']) ? 0 : 1000;
    $cost += $candidate['instructor_department_match'] ? 0 : 250;
    $cost += count(array_filter($placements, static fn(array $p): bool => (int)$p['instructor_id'] === (int)$candidate['instructor_id'])) * 5;
    return $cost;
}

/** @return array{complete:bool,placements:array,unplaced:array,score:int,summary:array} */
function optimizeSchedule(array $input, int $budgetMs = 2500): array
{
    $startedAt = microtime(true);
    $budgetMs = max(50, min(10000, $budgetMs));
    $demands = array_values($input['demands'] ?? []);
    $existing = array_values($input['existing'] ?? []);
    $baseState = [
        'placements' => $existing,
        'section_day_groups' => $input['section_day_groups'] ?? [],
        'instructor_availability' => [],
        'room_availability' => [],
    ];
    foreach ($input['instructors'] ?? [] as $id => $instructor) {
        $baseState['instructor_availability'][(int)$id] = $instructor['availability'] ?? [];
    }
    foreach ($input['rooms'] ?? [] as $id => $room) {
        $baseState['room_availability'][(int)$id] = $room['availability'] ?? [];
    }

    $domains = [];
    $unplaced = [];
    $allowPartial = !empty($input['allow_partial']);
    foreach ($demands as $demand) {
        if (((microtime(true) - $startedAt) * 1000) >= $budgetMs) {
            $timeout = [
                'complete' => false,
                'placements' => [],
                'unplaced' => [[
                    'demand_id' => (string)($demand['demand_id'] ?? ''),
                    'section_code' => (string)($demand['section_code'] ?? ''),
                    'subject_code' => (string)($demand['subject_code'] ?? ''),
                    'session_type' => (string)($demand['session_type'] ?? 'CLASS'),
                    'reason' => 'The time budget expired while preparing the whole-school candidate schedule. Reduce demand or narrow instructor, room, and availability data, then retry.',
                ]],
                'score' => PHP_INT_MAX,
                'summary' => ['search_nodes' => 0, 'search_ms' => (int)((microtime(true) - $startedAt) * 1000)],
            ];
            if (!$allowPartial) {
                return $timeout;
            }
            $unplaced[] = $timeout['unplaced'][0];
            continue;
        }
        $candidates = scheduleDemandCandidates($demand, $input);
        if (!$candidates) {
            $unplaced[] = [
                'demand_id' => (string)($demand['demand_id'] ?? ''),
                'section_code' => (string)($demand['section_code'] ?? ''),
                'subject_code' => (string)($demand['subject_code'] ?? ''),
                'session_type' => (string)($demand['session_type'] ?? 'CLASS'),
                'reason' => ($demand['instructor_ids'] ?? null) === []
                    ? 'No active instructor is qualified. Update Faculty Teaching Assignments.'
                    : sprintf('No matching %s with %d seats and %d continuous minutes fits faculty hours on %s.',
                    strtolower($demand['required_room_type'] ?? 'classroom'), $demand['required_capacity'] ?? 0,
                    $demand['duration_minutes'], implode(', ', scheduleSectionDays($demand) ?? ['available days'])),
            ];
        }
        $domains[] = ['demand' => $demand, 'candidates' => $candidates];
    }
    if ($unplaced && !$allowPartial) {
        return ['complete' => false, 'placements' => [], 'unplaced' => $unplaced, 'score' => PHP_INT_MAX, 'summary' => ['search_nodes' => 0, 'search_ms' => (int)((microtime(true) - $startedAt) * 1000)]];
    }

    usort($domains, static fn(array $a, array $b): int => count($a['candidates']) <=> count($b['candidates']));
    if ($allowPartial) {
        $state = $baseState;
        $groups = [];
        foreach ($domains as $domain) {
            $demand = $domain['demand'];
            $groups[$demand['recurrence_key'] ?: $demand['demand_id']][] = $domain;
        }
        $failedRecurrences = [];
        foreach ($unplaced as $item) {
            $failedRecurrences[$item['demand_id']] = true;
        }
        foreach ($groups as $key => $group) {
            $trial = $state;
            foreach ($group as $domain) {
                $fit = null;
                $counts = scheduleDailyMeetingCounts($trial['placements']);
                $score = PHP_INT_MAX;
                foreach ($domain['candidates'] as $candidate) {
                    if (!scheduleCandidateFits($candidate, $trial)) {
                        continue;
                    }
                    $cost = schedulePlacementCost($candidate, $trial['placements'], $counts);
                    if ($cost < $score) {
                        $fit = $candidate;
                        $score = $cost;
                    }
                }
                if ($fit === null) {
                    break;
                }
                $trial['placements'][] = $fit;
            }
            // A greedy choice can block the next meeting of the same course.
            // Retry that group with backtracking, keeping saved classes fixed.
            $remaining = $budgetMs - (int)((microtime(true) - $startedAt) * 1000);
            if (count($group)>1 && count($trial['placements']) < count($state['placements'])+count($group)
                && $remaining >= 50 && !in_array([],array_column($group,'candidates'),true)) {
                $retry=$input;
                $retry['allow_partial']=false;
                $retry['demands']=array_column($group,'demand');
                $retry['existing']=$state['placements'];
                $alternative=optimizeSchedule($retry,min(500,$remaining));
                if ($alternative['complete']) {
                    $trial=$state;
                    array_push($trial['placements'],...$alternative['placements']);
                }
            }
            $incompleteGroup = count($trial['placements']) - count($state['placements']) !== count($group);
            foreach ($demands as $demand) {
                if (($demand['recurrence_key'] ?? '') === $key && isset($failedRecurrences[$demand['demand_id']])) {
                    $incompleteGroup = true;
                    break;
                }
            }
            if (!$incompleteGroup) {
                $state = $trial;
                continue;
            }
            foreach ($group as $domain) {
                $demand = $domain['demand'];
                if (!isset($failedRecurrences[$demand['demand_id']])) {
                    $unplaced[] = $demand + ['reason' => 'No compatible opening remained around the existing bookings.'];
                }
            }
        }
        return [
            'complete' => !$unplaced,
            'placements' => array_slice($state['placements'], count($existing)),
            'unplaced' => $unplaced,
            'score' => 0,
            'summary' => ['search_nodes' => 0, 'search_ms' => (int)((microtime(true) - $startedAt) * 1000)],
        ];
    }
    $nodeLimit = 12000;
    $nodes = 0;
    $best = null;
    $furthestDemandIndex = 0;
    $bestScore = PHP_INT_MAX;
    $placements = $existing;

    $search = function (int $index, int $score) use (&$search, &$nodes, &$best, &$bestScore, &$placements, &$furthestDemandIndex, $domains, $baseState, $startedAt, $budgetMs, $nodeLimit): bool {
        if ($nodes >= $nodeLimit || ((microtime(true) - $startedAt) * 1000) >= $budgetMs || $score >= $bestScore) {
            return false;
        }
        if ($index >= count($domains)) {
            $best = array_slice($placements, count($baseState['placements']));
            $bestScore = $score;
            return true;
        }
        $nodes++;
        $furthestDemandIndex = max($furthestDemandIndex, $index);
        $domain = $domains[$index];
        $state = $baseState;
        $state['placements'] = $placements;
        $available = array_values(array_filter($domain['candidates'], static fn(array $candidate): bool => scheduleCandidateFits($candidate, $state)));
        $dailyCounts = scheduleDailyMeetingCounts($placements);
        $ranked = array_map(static fn(array $candidate): array => [
            'candidate' => $candidate,
            'cost' => schedulePlacementCost($candidate, $placements, $dailyCounts),
        ], $available);
        usort($ranked, static fn(array $a, array $b): int => $a['cost'] <=> $b['cost']);
        foreach ($ranked as $choice) {
            $placements[] = $choice['candidate'];
            $complete = $search($index + 1, $score + $choice['cost']);
            array_pop($placements);
            // Candidate order already favors compact student days, suitable
            // rooms and teaching matches. Stop once all meetings fit instead
            // of spending the full budget searching for marginal score gains.
            if ($complete) {
                return true;
            }
        }
        return false;
    };

    $search(0, 0);
    $elapsed = (int)((microtime(true) - $startedAt) * 1000);
    if ($best === null) {
        $blocked = $domains[$furthestDemandIndex]['demand'] ?? [];
        return [
            'complete' => false,
            'placements' => [],
            'unplaced' => [[
                'demand_id' => (string)($blocked['demand_id'] ?? ''),
                'section_code' => (string)($blocked['section_code'] ?? ''),
                'subject_code' => (string)($blocked['subject_code'] ?? ''),
                'session_type' => (string)($blocked['session_type'] ?? ''),
                'reason' => $nodes >= $nodeLimit || $elapsed >= $budgetMs
                    ? 'The search reached its time or attempt limit. Check faculty hours and room capacity before retrying.'
                    : 'No complete schedule was found with the combinations tried. Check qualified faculty hours, meeting days and room availability.',
            ]],
            'score' => PHP_INT_MAX,
            'summary' => ['search_nodes' => $nodes, 'search_ms' => $elapsed],
        ];
    }

    return [
        'complete' => true,
        'placements' => $best,
        'unplaced' => [],
        'score' => $bestScore,
        'summary' => ['search_nodes' => $nodes, 'search_ms' => $elapsed],
    ];
}

