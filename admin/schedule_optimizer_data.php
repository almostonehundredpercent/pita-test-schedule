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

    // Explicit course enrollments can be irregular or regular. Irregular students
    // are placed into a same-program offering of that subject, favoring their
    // registered section when it is one of the eligible offerings.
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
            foreach ([['CLASS', (int)ceil((float)$course['lecture_hours'])], ['LAB', (int)ceil((float)$course['laboratory_hours'])]] as [$sessionType, $count]) {
                for ($i = 1; $i <= $count; $i++) {
                    $demands[] = [
                        'demand_id' => $sectionId . ':' . $subjectId . ':' . $sessionType . ':' . $i,
                        'section_id' => $sectionId,
                        'section_code' => (string)$section['section_code'],
                        'subject_id' => $subjectId,
                        'subject_code' => (string)$course['subject_code'],
                        'subject_name' => (string)$course['subject_name'],
                        'session_type' => $sessionType,
                        'duration_minutes' => (int)$section['year_number'] === 4 ? 120 : 60,
                        'required_capacity' => $capacity,
                        'required_room_type' => $sessionType === 'LAB' ? 'LABORATORY' : (str_contains(strtoupper((string)$course['room_type']), 'LAB') ? 'LABORATORY' : 'CLASSROOM'),
                        'student_ids' => $students,
                        'enrollment_ids' => array_map('intval', array_keys($courseAttendees[$key]['enrollments'] ?? [])),
                        'cohort_key' => 'section:' . $sectionId,
                        'department' => (string)($course['department'] ?? ''),
                    ];
                }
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

/** Load a whole academic period in a small fixed number of queries. */
function loadScheduleOptimizationInput(PDO $pdo, int $yearId, int $semesterId): array
{
    $semesterStmt = $pdo->prepare('SELECT semester_name FROM semesters WHERE id = ?');
    $semesterStmt->execute([$semesterId]);
    $semesterName = (string)($semesterStmt->fetchColumn() ?: '');
    $semester = strtoupper($semesterName);
    $semesterCodes = str_contains($semester, 'SUMMER')
        ? ['SUMMER', '3', '3RD']
        : (str_contains($semester, '2') || str_contains($semester, 'SECOND')
            ? ['2ND', '2', 'SECOND', '2ND SEMESTER']
            : ['1ST', '1', 'FIRST', '1ST SEMESTER']);

    $sections = $pdo->query("SELECT sec.id AS section_id, sec.program_id, sec.section_code, sec.capacity, yl.year_number, p.department
        FROM sections sec JOIN year_levels yl ON yl.id = sec.year_level_id JOIN programs p ON p.id = sec.program_id
        WHERE sec.status = 'ACTIVE' ORDER BY sec.section_code")->fetchAll(PDO::FETCH_ASSOC);
    $courseMarks = implode(',', array_fill(0, count($semesterCodes), '?'));
    $coursesStmt = $pdo->prepare("SELECT sec.id AS section_id, sec.program_id, sec.section_code, sec.capacity AS section_capacity,
        yl.year_number, p.department, sub.id AS subject_id, sub.subject_code, sub.subject_name,
        sub.lecture_hours, sub.laboratory_hours, sub.room_type
        FROM sections sec JOIN year_levels yl ON yl.id = sec.year_level_id JOIN programs p ON p.id = sec.program_id
        JOIN program_subjects ps ON ps.program_id = sec.program_id AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
        JOIN subjects sub ON sub.id = ps.subject_id
        WHERE sec.status = 'ACTIVE' AND sub.status = 'ACTIVE' AND UPPER(COALESCE(ps.semester_number,'')) IN ($courseMarks)
        ORDER BY sec.section_code, sub.subject_code");
    $coursesStmt->execute($semesterCodes);
    $courses = $coursesStmt->fetchAll(PDO::FETCH_ASSOC);

    $registrationStmt = $pdo->prepare("SELECT sr.id AS registration_id, sr.student_id, sr.program_id, sr.year_level_id, sr.section_id,
        sr.enrollment_type, sr.status
        FROM student_registrations sr JOIN students st ON st.id = sr.student_id
        WHERE sr.academic_year_id = ? AND sr.semester_id = ? AND UPPER(st.status) = 'ACTIVE'");
    $registrationStmt->execute([$yearId, $semesterId]);
    $registrations = $registrationStmt->fetchAll(PDO::FETCH_ASSOC);

    $enrollmentStmt = $pdo->prepare("SELECT sse.id AS enrollment_id, sse.registration_id, sr.student_id, sr.program_id, sr.section_id,
        sr.enrollment_type, sse.subject_id, sse.enrollment_status AS status
        FROM student_subject_enrollments sse JOIN student_registrations sr ON sr.id = sse.registration_id
        JOIN students st ON st.id = sr.student_id
        WHERE sr.academic_year_id = ? AND sr.semester_id = ? AND UPPER(st.status) = 'ACTIVE'");
    $enrollmentStmt->execute([$yearId, $semesterId]);
    $studentEnrollments = $enrollmentStmt->fetchAll(PDO::FETCH_ASSOC);

    $instructors = [];
    foreach ($pdo->query("SELECT id, department FROM instructors WHERE UPPER(status) = 'ACTIVE'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $instructors[(int)$row['id']] = ['department' => (string)($row['department'] ?? ''), 'availability' => []];
    }
    foreach ($pdo->query('SELECT instructor_id, day_of_week, start_time, end_time, availability FROM instructor_availability')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $instructors[(int)$row['instructor_id']]['availability'][] = $row;
    }
    foreach ($instructors as &$instructor) {
        $instructor['department_match'] = false;
    }
    unset($instructor);

    $rooms = [];
    foreach ($pdo->query("SELECT id, room_type AS type, capacity FROM rooms WHERE UPPER(status) = 'AVAILABLE'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rooms[(int)$row['id']] = ['type' => (string)$row['type'], 'capacity' => (int)$row['capacity'], 'availability' => []];
    }
    foreach ($pdo->query('SELECT room_id, day_of_week, start_time, end_time, availability FROM room_availability')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($rooms[(int)$row['room_id']])) {
            $rooms[(int)$row['room_id']]['availability'][] = $row;
        }
    }
    $slots = $pdo->query("SELECT id, day_of_week, start_time, end_time FROM time_slots WHERE UPPER(status) = 'AVAILABLE' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    // A fourth-year meeting is two hours. Compose those windows from adjacent
    // available slots so the generator works with the existing one-hour grid.
    $slotComposites = [];
    $byDay = [];
    foreach ($slots as $slot) {
        $byDay[strtoupper((string)$slot['day_of_week'])][] = $slot;
    }
    foreach ($byDay as $day => $daySlots) {
        usort($daySlots, static fn(array $a, array $b): int => strcmp((string)$a['start_time'], (string)$b['start_time']));
        for ($index = 0; $index + 1 < count($daySlots); $index++) {
            if ((string)$daySlots[$index]['end_time'] !== (string)$daySlots[$index + 1]['start_time']) {
                continue;
            }
            $slotComposites[] = [
                'id' => -1 * (count($slotComposites) + 1),
                'day_of_week' => $day,
                'start_time' => (string)$daySlots[$index]['start_time'],
                'end_time' => (string)$daySlots[$index + 1]['end_time'],
                'synthetic' => true,
            ];
        }
    }
    $slots = array_merge($slots, $slotComposites);

    $built = buildScheduleOptimizationInput([
        'sections' => $sections,
        'courses' => $courses,
        'registrations' => $registrations,
        'student_enrollments' => $studentEnrollments,
        'active_student_ids' => array_map(static fn(array $r): int => (int)$r['student_id'], $registrations),
        'instructors' => $instructors,
        'rooms' => $rooms,
        'slots' => $slots,
    ]);
    foreach ($built['demands'] as &$demand) {
        $dept = mb_strtolower(trim((string)$demand['department']));
        if ($dept === '') {
            continue;
        }
        $preferred = [];
        foreach ($instructors as $id => $instructor) {
            if (mb_strtolower(trim((string)$instructor['department'])) === $dept) {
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
