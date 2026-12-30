<?php
declare(strict_types=1);

require_once __DIR__ . '/schedule_optimizer.php';

/**
 * Turn normalized academic records into recurring meeting demands.
 * Pure transformation kept separate from SQL so it can be audited and tested.
 */
function buildScheduleOptimizationInput(array $records): array
{
    $sections = [];
    foreach ($records['sections'] ?? [] as $section) {
        $section['section_id'] = (int)$section['section_id'];
        $section['program_id'] = (int)$section['program_id'];
        $section['year_number'] = (int)$section['year_number'];
        $sections[$section['section_id']] = $section;
    }

    $coursesBySection = [];
    $coursesByProgramSubject = [];
    $preflight = [];
    foreach ($records['courses'] ?? [] as $course) {
        $course['section_id'] = (int)$course['section_id'];
        $course['program_id'] = (int)$course['program_id'];
        $course['subject_id'] = (int)$course['subject_id'];
        if (!isset($sections[$course['section_id']])) {
            $preflight[] = 'A curriculum offering references an inactive or missing section.';
            continue;
        }
        $coursesBySection[$course['section_id']][$course['subject_id']] = $course;
        $coursesByProgramSubject[$course['program_id']][$course['subject_id']][] = $course;
    }
    $coveredSectionIds = array_fill_keys(array_map('intval', array_keys($coursesBySection)), true);
    foreach ($sections as $sectionId => $section) {
        if (!isset($coveredSectionIds[$sectionId])) {
            $preflight[] = 'Active section ' . (string)$section['section_code'] . ' has no active curriculum subjects mapped for this semester.';
        }
    }

    $activeRegistrations = [];
    foreach ($records['registrations'] ?? [] as $registration) {
        if (!in_array(strtoupper((string)($registration['status'] ?? 'ACTIVE')), ['ACTIVE', 'APPROVED', 'ENROLLED'], true)) {
            continue;
        }
        $registration['registration_id'] = (int)$registration['registration_id'];
        $registration['student_id'] = (int)$registration['student_id'];
        $registration['program_id'] = (int)$registration['program_id'];
        $registration['section_id'] = $registration['section_id'] === null ? null : (int)$registration['section_id'];
        $registration['enrollment_type'] = strtoupper((string)($registration['enrollment_type'] ?? 'REGULAR'));
        $activeRegistrations[$registration['registration_id']] = $registration;
    }

    $courseAttendees = [];
    $activeStudentIds = array_fill_keys(array_map('intval', $records['active_student_ids'] ?? []), true);

    // Regular students are assigned the complete active curriculum for their section.
    foreach ($activeRegistrations as $registration) {
        if ($registration['enrollment_type'] !== 'REGULAR') {
            continue;
        }
        $sectionId = $registration['section_id'];
        if ($sectionId === null || !isset($sections[$sectionId])) {
            $preflight[] = 'Regular student ' . $registration['student_id'] . ' has no active section.';
            continue;
        }
        if ((int)$sections[$sectionId]['program_id'] !== $registration['program_id']) {
            $preflight[] = 'Regular student ' . $registration['student_id'] . ' is assigned to a section outside their program.';
            continue;
        }
        foreach ($coursesBySection[$sectionId] ?? [] as $subjectId => $_course) {
            $key = $sectionId . ':' . $subjectId;
            $courseAttendees[$key]['students'][$registration['student_id']] = true;
        }
    }

    // Irregular, transferee, and returnee students follow explicit course
    // enrollments and are placed into an eligible same-program subject offering.
    foreach ($records['student_enrollments'] ?? [] as $enrollment) {
        $registrationId = (int)($enrollment['registration_id'] ?? 0);
        $registration = $activeRegistrations[$registrationId] ?? null;
        if (!$registration || !in_array(strtoupper((string)($enrollment['status'] ?? 'ENROLLED')), ['ENROLLED', 'ACTIVE'], true)) {
            continue;
        }
        $studentId = (int)($enrollment['student_id'] ?? $registration['student_id']);
        if ($activeStudentIds && !isset($activeStudentIds[$studentId])) {
            continue;
        }
        $subjectId = (int)$enrollment['subject_id'];
        $eligible = $coursesByProgramSubject[$registration['program_id']][$subjectId] ?? [];
        if (!$eligible) {
            $preflight[] = 'Student ' . $studentId . ' is enrolled in subject ' . $subjectId . ' with no same-program offering this semester.';
            continue;
        }
        $target = null;
        foreach ($eligible as $offering) {
            if ($registration['section_id'] !== null && (int)$offering['section_id'] === $registration['section_id']) {
                $target = $offering;
                break;
            }
        }
        if ($target === null) {
            usort($eligible, static function (array $a, array $b) use ($records, $courseAttendees): int {
                $sectionA = (int)$a['section_id'];
                $sectionB = (int)$b['section_id'];
                $rosterA = (int)($records['section_rosters'][$sectionA] ?? count($courseAttendees[$sectionA . ':' . (int)$a['subject_id']]['students'] ?? []));
                $rosterB = (int)($records['section_rosters'][$sectionB] ?? count($courseAttendees[$sectionB . ':' . (int)$b['subject_id']]['students'] ?? []));
                return $rosterA <=> $rosterB ?: $sectionA <=> $sectionB;
            });
            $target = $eligible[0];
        }
        $key = (int)$target['section_id'] . ':' . $subjectId;
        $courseAttendees[$key]['students'][$studentId] = true;
        if (isset($enrollment['enrollment_id'])) {
            $courseAttendees[$key]['enrollments'][(int)$enrollment['enrollment_id']] = true;
        }
    }

    // Preserve explicit registration links for regular students when they exist.
    foreach ($records['student_enrollments'] ?? [] as $enrollment) {
        $registration = $activeRegistrations[(int)($enrollment['registration_id'] ?? 0)] ?? null;
        if (!$registration || $registration['enrollment_type'] !== 'REGULAR'
            || !in_array(strtoupper((string)($enrollment['status'] ?? 'ENROLLED')), ['ENROLLED', 'ACTIVE'], true)) {
            continue;
        }
        $sectionId = $registration['section_id'];
        $subjectId = (int)$enrollment['subject_id'];
        if ($sectionId !== null && isset($coursesBySection[$sectionId][$subjectId]) && isset($enrollment['enrollment_id'])) {
            $courseAttendees[$sectionId . ':' . $subjectId]['enrollments'][(int)$enrollment['enrollment_id']] = true;
        }
    }

    $demands = [];
    $capacityFallbackCount = 0;
    foreach ($coursesBySection as $sectionId => $sectionCourses) {
        $section = $sections[$sectionId];
        foreach ($sectionCourses as $subjectId => $course) {
            $key = $sectionId . ':' . $subjectId;
            $students = array_map('intval', array_keys($courseAttendees[$key]['students'] ?? []));
            $capacity = $students ? count($students) : (int)$section['capacity'];
            if (!$students) {
                $capacityFallbackCount++;
            }
            $lectureHours = max(0.0, (float)$course['lecture_hours']);
            $laboratoryHours = max(0.0, (float)$course['laboratory_hours']);
            $courseHours = $lectureHours + $laboratoryHours;
            $allowedDays = null;
            if (!empty($records['block_mode'])) {
                if ($capacity < 1) $preflight[] = 'Enter a headcount for '.$section['section_code'].'.';
                $meetingTypes = [];
                $pattern = scheduleSectionDays($section);
                $allowedDays = $pattern;
                $daysPerWeek = ($pattern[0] ?? '') === 'TUESDAY' ? 2 : 3;
                foreach ([['CLASS',$lectureHours,'CLASSROOM'],['LAB',$laboratoryHours,'LABORATORY']] as [$kind,$hours,$room]) {
                    $minutes = (int)round($hours * 60);
                    if (!$minutes) continue;
                    $repeat = $kind === 'LAB' ? 1 : min($daysPerWeek, max(1, intdiv($minutes,60)));
                    while ($repeat > 1 && $minutes % ($repeat * 30)) $repeat--;
                    for ($i=0; $i<$repeat; $i++) $meetingTypes[] = [$kind,intdiv($minutes,$repeat),$room];
                }
                if (!$meetingTypes) $preflight[] = 'Set weekly hours for '.$course['subject_code'].'.';
            } elseif ((int)$section['year_number'] === 4) {
                // Fourth-year records use workload-based blocks: lab courses
                // repeat twice weekly, while capstone-style lecture courses
                // take one longer weekly block (as in the provided sample).
                $meetingCount = $laboratoryHours > 0 && $courseHours >= 2 ? 2 : 1;
                $durationMinutes = $courseHours > 0 ? (int)round(($courseHours * 60) / $meetingCount) : 60;
                $roomType = $laboratoryHours > 0 || str_contains(strtoupper((string)$course['room_type']), 'LAB')
                    ? 'LABORATORY'
                    : 'CLASSROOM';
                $sessionType = $roomType === 'LABORATORY' ? 'LAB' : 'CLASS';
                $allowedDays = $laboratoryHours > 0
                    ? ['TUESDAY', 'THURSDAY', 'SATURDAY']
                    : ['MONDAY', 'WEDNESDAY', 'FRIDAY'];
                $meetingTypes = array_fill(0, $meetingCount, [$sessionType, $durationMinutes, $roomType]);
            } else {
                $meetingTypes = [];
                foreach ([['CLASS', (int)ceil($lectureHours), str_contains(strtoupper((string)$course['room_type']), 'LAB') ? 'LABORATORY' : 'CLASSROOM'], ['LAB', (int)ceil($laboratoryHours), 'LABORATORY']] as [$sessionType, $count, $roomType]) {
                    for ($i = 0; $i < $count; $i++) {
                        $meetingTypes[] = [$sessionType, 60, $roomType];
                    }
                }
                if (!$meetingTypes) {
                    $meetingTypes[] = ['CLASS', 60, 'CLASSROOM'];
                }
            }
            foreach ($meetingTypes as $index => [$sessionType, $durationMinutes, $roomType]) {
                $demands[] = [
                    'demand_id' => $sectionId . ':' . $subjectId . ':' . $sessionType . ':' . ($index + 1),
                    'block_course' => !empty($records['block_mode']) ? $key : '',
                    'recurrence_key' => empty($records['block_mode']) && (int)$section['year_number'] === 4 && count($meetingTypes) > 1 ? $sectionId . ':' . $subjectId . ':weekly' : '',
                    'section_id' => $sectionId,
                    'section_code' => (string)$section['section_code'],
                    'subject_id' => $subjectId,
                    'subject_code' => (string)$course['subject_code'],
                    'subject_name' => (string)$course['subject_name'],
                    'session_type' => $sessionType,
                    'duration_minutes' => $durationMinutes,
                    'required_capacity' => $capacity,
                    'required_room_type' => $roomType,
                    'allowed_days' => $allowedDays,
                    'student_ids' => $students,
                    'enrollment_ids' => array_map('intval', array_keys($courseAttendees[$key]['enrollments'] ?? [])),
                    'cohort_key' => 'section:' . $sectionId,
                    'department' => (string)($course['department'] ?? ''),
                ];
            }
        }
    }

    return [
        'demands' => $demands,
        'instructors' => $records['instructors'] ?? [],
        'rooms' => $records['rooms'] ?? [],
        'slots' => $records['slots'] ?? [],
        'section_day_groups' => [],
        'preflight_errors' => array_values(array_unique($preflight)),
        'summary' => [
            'section_count' => count($sections),
            'course_offering_count' => array_sum(array_map('count', $coursesBySection)),
            'meeting_count' => count($demands),
            'attendee_count' => count(array_unique(array_merge(...array_map(static fn(array $d): array => $d['student_ids'] ?? [], $demands ?: [[]])))),
            'capacity_fallback_offerings' => $capacityFallbackCount,
        ],
    ];
}

/** Build half-hour start choices for each required meeting length inside the
 * institution's continuous available-time windows. */
function buildScheduleTimeSlots(array $baseSlots, array $demands, array $boundaries = []): array
{
    $durationSet = [];
    foreach ($demands as $demand) {
        $durationSet[(int)$demand['duration_minutes']] = true;
    }
    $durationMinutes = array_map('intval', array_keys($durationSet));
    if (!$durationMinutes) {
        return [];
    }

    $byDay = [];
    $exactSlots = [];
    foreach ($baseSlots as $slot) {
        $day = strtoupper((string)$slot['day_of_week']);
        $start = scheduleTimeMinutes((string)$slot['start_time']);
        $end = scheduleTimeMinutes((string)$slot['end_time']);
        if ($end <= $start || strtoupper((string)($slot['status'] ?? 'AVAILABLE')) !== 'AVAILABLE') {
            continue;
        }
        $byDay[$day][] = [$start, $end];
        foreach ($durationMinutes as $duration) {
            if ($end - $start === $duration) {
                $exactSlots[$day . '|' . $start . '|' . $end] = (int)$slot['id'];
            }
        }
    }

    $result = [];
    $syntheticId = -1;
    foreach ($byDay as $day => $intervals) {
        usort($intervals, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $windows = [];
        foreach ($intervals as [$start, $end]) {
            $lastIndex = count($windows) - 1;
            if ($lastIndex >= 0 && $start <= $windows[$lastIndex][1]) {
                $windows[$lastIndex][1] = max($windows[$lastIndex][1], $end);
            } else {
                $windows[] = [$start, $end];
            }
        }
        foreach ($windows as [$windowStart, $windowEnd]) {
            // A later instructor may start at 08:15 inside a 07:00-17:00 window.
            // Merging coverage must not drop their exact start time.
            $starts = [];
            for ($t = $windowStart; $t < $windowEnd; $t += 30) $starts[$t] = true;
            foreach ($intervals as [$from, $until]) {
                if ($from < $windowStart || $from >= $windowEnd) continue;
                for ($t = $from; $t < $until; $t += 30) $starts[$t] = true;
            }
            // Fit a meeting directly after an opening or just before a closure.
            // Boundaries never extend the underlying faculty windows.
            foreach (array_keys($boundaries[$day] ?? []) as $minute) {
                if ($minute < $windowStart || $minute > $windowEnd) continue;
                if ($minute < $windowEnd) $starts[$minute] = true;
                foreach ($durationMinutes as $duration) {
                    if ($minute - $duration >= $windowStart) $starts[$minute - $duration] = true;
                }
            }
            ksort($starts);
            foreach (array_keys($starts) as $start) {
                foreach ($durationMinutes as $duration) {
                    $end = $start + $duration;
                    if ($end > $windowEnd) {
                        continue;
                    }
                    $key = $day . '|' . $start . '|' . $end;
                    $result[] = [
                        'id' => $exactSlots[$key] ?? $syntheticId--,
                        'day_of_week' => $day,
                        'start_time' => sprintf('%02d:%02d:00', intdiv($start, 60), $start % 60),
                        'end_time' => sprintf('%02d:%02d:00', intdiv($end, 60), $end % 60),
                        'synthetic' => !isset($exactSlots[$key]),
                    ];
                }
            }
        }
    }
    return $result;
}

/** Load a whole academic period in a small fixed number of queries. */
require_once __DIR__ . '/scheduling-term.php';

function loadScheduleOptimizationInput(PDO $pdo, int $yearId, int $semesterId): array
{
    $semesterStmt = $pdo->prepare('SELECT semester_name FROM semesters WHERE id = ?');
    $semesterStmt->execute([$semesterId]);
    $semesterName = (string)($semesterStmt->fetchColumn() ?: '');
    $semesterCodes = semesterCodes(termCurriculum($pdo,$yearId,$semesterId,$semesterName));

    $sections = adminPreparedQuery($pdo, "SELECT sec.id AS section_id, sec.program_id, sec.section_code, sec.capacity, sec.meeting_pattern, yl.year_number, p.department
        FROM sections sec JOIN year_levels yl ON yl.id = sec.year_level_id JOIN programs p ON p.id = sec.program_id AND p.status = 'ACTIVE'
        WHERE sec.status = 'ACTIVE' ORDER BY sec.section_code")->fetchAll(PDO::FETCH_ASSOC);
    $courseMarks = implode(',', array_fill(0, count($semesterCodes), '?'));
    $coursesStmt = $pdo->prepare("SELECT DISTINCT sec.id AS section_id, sec.program_id, sec.section_code, sec.capacity AS section_capacity,
        yl.year_number, p.department, sub.id AS subject_id, sub.subject_code, sub.subject_name,
        sub.lecture_hours, sub.laboratory_hours, sub.room_type
        FROM sections sec JOIN year_levels yl ON yl.id = sec.year_level_id JOIN programs p ON p.id = sec.program_id AND p.status = 'ACTIVE'
        JOIN program_subjects ps ON ps.program_id = sec.program_id AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
        JOIN subjects sub ON sub.id = ps.subject_id
        WHERE sec.status = 'ACTIVE' AND sub.status = 'ACTIVE' AND UPPER(TRIM(ps.semester_number)) IN ($courseMarks)
        ORDER BY sec.section_code, sub.subject_code");
    $coursesStmt->execute($semesterCodes);
    $courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

    // Timetables are sized by block, independent of student account data.
    $preferenceQuery = $pdo->prepare('SELECT instructor_id, subject_id FROM faculty_subject_preferences WHERE academic_year_id=? AND semester_id=?');
    $preferenceQuery->execute([$yearId, $semesterId]);
    $preferences = [];
    foreach ($preferenceQuery->fetchAll(PDO::FETCH_ASSOC) as $choice) {
        $preferences[(int)$choice['instructor_id']][(int)$choice['subject_id']] = true;
    }

    $instructors = [];
    foreach (adminPreparedQuery($pdo, "SELECT id, department FROM instructors WHERE UPPER(status) = 'ACTIVE'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $instructors[(int)$row['id']] = ['department' => (string)($row['department'] ?? ''), 'availability' => [], 'require_hours' => true, 'preferences' => $preferences[(int)$row['id']] ?? []];
    }
    $availability = $pdo->prepare('SELECT instructor_id, day_of_week, start_time, end_time, availability, subject_id, academic_year_id, semester_id
        FROM instructor_availability
        WHERE (academic_year_id IS NULL AND semester_id IS NULL)
           OR (academic_year_id = ? AND semester_id = ?)');
    $availability->execute([$yearId, $semesterId]);
    foreach ($availability->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $instructorId = (int)$row['instructor_id'];
        if (isset($instructors[$instructorId])) {
            $instructors[$instructorId]['availability'][] = $row;
        }
    }
    foreach ($instructors as &$instructor) {
        $instructor['department_match'] = false;
    }
    unset($instructor);

    $rooms = [];
    foreach (adminPreparedQuery($pdo, "SELECT id, room_type AS type, capacity FROM rooms WHERE UPPER(status) = 'AVAILABLE' AND UPPER(TRIM(room_code)) NOT IN ('AVR', 'LIBRARY')")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rooms[(int)$row['id']] = ['type' => (string)$row['type'], 'capacity' => (int)$row['capacity'], 'availability' => []];
    }
    foreach (adminPreparedQuery($pdo, 'SELECT room_id, day_of_week, start_time, end_time, availability FROM room_availability')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($rooms[(int)$row['room_id']])) {
            $rooms[(int)$row['room_id']]['availability'][] = $row;
        }
    }
    // Derive candidate starts from teaching windows, even on a fresh database.
    $baseSlots = [];
    foreach ($instructors as $person) {
        foreach ($person['availability'] as $window) {
            if (strtoupper($window['availability']) !== 'AVAILABLE') continue;
            $baseSlots[] = ['id'=>-1] + $window;
        }
    }

    $built = buildScheduleOptimizationInput([
        'sections' => $sections,
        'courses' => $courses,
        'block_mode' => true,
        'instructors' => $instructors,
        'rooms' => $rooms,
        'slots' => [],
    ]);
    $blocked = [];
    foreach (adminPreparedQuery($pdo, "SELECT day_of_week,start_time,end_time FROM time_slots WHERE UPPER(status)='UNAVAILABLE'")->fetchAll(PDO::FETCH_ASSOC) as $slot) {
        $blocked[strtoupper($slot['day_of_week'])][] = $slot;
    }
    $boundaries = [];
    foreach ([$blocked, array_column($rooms, 'availability'), array_column($instructors, 'availability')] as $groups) {
        foreach ($groups as $windows) {
            foreach ($windows as $window) {
                $day = strtoupper($window['day_of_week']);
                foreach (['start_time', 'end_time'] as $key) {
                    $boundaries[$day][scheduleTimeMinutes($window[$key])] = true;
                }
            }
        }
    }
    $slots = buildScheduleTimeSlots($baseSlots, $built['demands'], $boundaries);
    $slots = array_values(array_filter($slots, static function ($slot) use ($blocked) {
        foreach ($blocked[$slot['day_of_week']] ?? [] as $other) {
            if (scheduleIntervalsOverlap($slot,$other)) return false;
        }
        return true;
    }));
    $built['blocked_slots'] = $blocked;
    $eligible = [];
    foreach (adminPreparedQuery($pdo,'SELECT instructor_id, subject_id FROM faculty_qualifications')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $person = (int)$row['instructor_id'];
        if (isset($instructors[$person])) $eligible[(int)$row['subject_id']][] = $person;
    }
    foreach ($built['demands'] as &$demand) {
        $demand['instructor_ids'] = $eligible[$demand['subject_id']] ?? [];
        $dept = strtolower(trim((string)$demand['department']));
        if ($dept === '') {
            continue;
        }
        $preferred = [];
        foreach ($instructors as $id => $instructor) {
            if (strtolower(trim((string)$instructor['department'])) === $dept) {
                $preferred[] = (int)$id;
            }
        }
        $demand['preferred_instructor_ids'] = $preferred;
    }
    unset($demand);
    $built['instructors'] = $instructors;
    $built['rooms'] = $rooms;
    $built['slots'] = $slots;
    $built['summary']['instructor_count'] = count($instructors);
    $built['summary']['room_count'] = count($rooms);
    $built['summary']['time_slot_count'] = count($slots);
    return $built;
}

// Compare the exact meeting requirements, including repeated labs and lectures.
function missingTimetableMeetings(array $schedules,array $demands): array
{
    $coverage = [];
    $missingMeetings = [];
    foreach ($schedules as $meeting) {
        if (!in_array($meeting['status'],['DRAFT','APPROVED','PUBLISHED'],true)) continue;
        $kind = stripos($meeting['room_type'] ?? '', 'LAB') !== false ? 'LABORATORY' : 'CLASSROOM';
        $duration = scheduleTimeMinutes($meeting['end_time'])-scheduleTimeMinutes($meeting['start_time']);
        $key = implode(':',[$meeting['section_id'],$meeting['subject_id'],$kind,$duration]);
        $coverage[$key]=($coverage[$key] ?? 0)+1;
    }
    foreach ($demands as $demand) {
        $key=implode(':',[$demand['section_id'],$demand['subject_id'],$demand['required_room_type'],$demand['duration_minutes']]);
        if (!empty($coverage[$key])) { $coverage[$key]--; continue; }
        $missingMeetings[]=$demand['section_code'].' / '.$demand['subject_code'].' ('.$demand['duration_minutes'].' min)';
    }
    return $missingMeetings;
}
