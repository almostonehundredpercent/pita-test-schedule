<?php

require_once __DIR__ . '/instructor_availability_scope.php';

function scheduleConflictFormatTime(?string $time): string
{
    if (!$time) {
        return '—';
    }

    $timestamp = strtotime($time);

    if ($timestamp === false) {
        return $time;
    }

    return date('g:i A', $timestamp);
}

function scheduleConflictFormatDay(?string $day): string
{
    if (!$day) {
        return '—';
    }

    return ucwords(
        strtolower(
            str_replace('_', ' ', $day)
        )
    );
}

function loadScheduleForConflict(PDO $pdo, int $scheduleId): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.academic_year_id,
            s.semester_id,
            s.section_id,
            s.subject_id,
            s.instructor_id,
            s.room_id,
            s.time_slot_id,
            s.status,

            ay.academic_year,
            sem.semester_name,

            sec.section_code,
            sec.section_name,

            sub.subject_code,
            sub.subject_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name <> ''
                    THEN CONCAT(LEFT(i.middle_name, 1), '. ')
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,
            r.room_name,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedules s

        LEFT JOIN academic_years ay
            ON ay.id = s.academic_year_id

        LEFT JOIN semesters sem
            ON sem.id = s.semester_id

        LEFT JOIN sections sec
            ON sec.id = s.section_id

        LEFT JOIN subjects sub
            ON sub.id = s.subject_id

        LEFT JOIN instructors i
            ON i.id = s.instructor_id

        LEFT JOIN rooms r
            ON r.id = s.room_id

        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id

        WHERE s.id = ?

        LIMIT 1
    ");

    $stmt->execute([$scheduleId]);

    $schedule = $stmt->fetch(PDO::FETCH_ASSOC);

    return $schedule ?: null;
}

function loadAllSchedulesForConflict(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            s.id,
            s.academic_year_id,
            s.semester_id,
            s.section_id,
            s.subject_id,
            s.instructor_id,
            s.room_id,
            s.time_slot_id,
            s.status,

            ay.academic_year,
            sem.semester_name,

            sec.section_code,
            sec.section_name,

            sub.subject_code,
            sub.subject_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name <> ''
                    THEN CONCAT(LEFT(i.middle_name, 1), '. ')
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,
            r.room_name,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedules s

        LEFT JOIN academic_years ay
            ON ay.id = s.academic_year_id

        LEFT JOIN semesters sem
            ON sem.id = s.semester_id

        LEFT JOIN sections sec
            ON sec.id = s.section_id

        LEFT JOIN subjects sub
            ON sub.id = s.subject_id

        LEFT JOIN instructors i
            ON i.id = s.instructor_id

        LEFT JOIN rooms r
            ON r.id = s.room_id

        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id

        ORDER BY s.id ASC
    ");

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function schedulesTimeOverlap(array $a, array $b): bool
{
    if (
        empty($a['day_of_week']) ||
        empty($b['day_of_week'])
    ) {
        return false;
    }

    if (
        strtoupper(trim($a['day_of_week'])) !==
        strtoupper(trim($b['day_of_week']))
    ) {
        return false;
    }

    if (
        empty($a['start_time']) ||
        empty($a['end_time']) ||
        empty($b['start_time']) ||
        empty($b['end_time'])
    ) {
        return false;
    }

    $aStart = strtotime($a['start_time']);
    $aEnd = strtotime($a['end_time']);

    $bStart = strtotime($b['start_time']);
    $bEnd = strtotime($b['end_time']);

    if (
        $aStart === false ||
        $aEnd === false ||
        $bStart === false ||
        $bEnd === false
    ) {
        return false;
    }

    if (
        $aEnd <= $aStart ||
        $bEnd <= $bStart
    ) {
        return false;
    }

    return (
        $aStart < $bEnd &&
        $bStart < $aEnd
    );
}

function schedulesSameAcademicPeriod(array $a, array $b): bool
{
    return (
        (int)$a['academic_year_id'] ===
        (int)$b['academic_year_id']

        &&

        (int)$a['semester_id'] ===
        (int)$b['semester_id']
    );
}

function getScheduleConflictTypes(array $a, array $b): array
{
    if (
        (int)$a['id'] ===
        (int)$b['id']
    ) {
        return [];
    }

    if (!schedulesSameAcademicPeriod($a, $b)) {
        return [];
    }

    if (!schedulesTimeOverlap($a, $b)) {
        return [];
    }

    $types = [];

    if (
        (int)$a['instructor_id'] > 0 &&
        (int)$a['instructor_id'] ===
        (int)$b['instructor_id']
    ) {
        $types[] = 'INSTRUCTOR';
    }

    if (
        (int)$a['room_id'] > 0 &&
        (int)$a['room_id'] ===
        (int)$b['room_id']
    ) {
        $types[] = 'ROOM';
    }

    if (
        (int)$a['section_id'] > 0 &&
        (int)$a['section_id'] ===
        (int)$b['section_id']
    ) {
        $types[] = 'SECTION';
    }

    return $types;
}

function getInstructorAvailabilityRecords(
    PDO $pdo,
    int $instructorId,
    string $dayOfWeek
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === ''
    ) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
            instructor_id,
            day_of_week,
            start_time,
            end_time,
            availability
        FROM instructor_availability
        WHERE
            instructor_id = ?
            AND UPPER(day_of_week) = UPPER(?)
        ORDER BY
            start_time ASC,
            id ASC
    ");

    $stmt->execute([
        $instructorId,
        $dayOfWeek
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getInstructorUnavailablePeriods(
    PDO $pdo,
    int $instructorId,
    string $dayOfWeek,
    string $startTime,
    string $endTime,
    ?array $availabilityRecords = null
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === '' ||
        trim($startTime) === '' ||
        trim($endTime) === ''
    ) {
        return [];
    }

    $records = $availabilityRecords ?? getInstructorAvailabilityRecords(
        $pdo,
        $instructorId,
        $dayOfWeek
    );

    $conflicts = [];

    $proposedStart = strtotime($startTime);
    $proposedEnd = strtotime($endTime);

    if (
        $proposedStart === false ||
        $proposedEnd === false ||
        $proposedEnd <= $proposedStart
    ) {
        return [];
    }

    foreach ($records as $record) {

        if (
            strtoupper(
                trim($record['availability'] ?? '')
            ) !== 'UNAVAILABLE'
        ) {
            continue;
        }

        $availabilityStart = strtotime(
            $record['start_time'] ?? ''
        );

        $availabilityEnd = strtotime(
            $record['end_time'] ?? ''
        );

        if (
            $availabilityStart === false ||
            $availabilityEnd === false ||
            $availabilityEnd <= $availabilityStart
        ) {
            continue;
        }

        if (
            $proposedStart < $availabilityEnd &&
            $availabilityStart < $proposedEnd
        ) {
            $conflicts[] = $record;
        }
    }

    return $conflicts;
}

function getInstructorAvailablePeriods(
    PDO $pdo,
    int $instructorId,
    string $dayOfWeek
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === ''
    ) {
        return [];
    }

    $records = getInstructorAvailabilityRecords(
        $pdo,
        $instructorId,
        $dayOfWeek
    );

    $available = [];

    foreach ($records as $record) {

        if (
            strtoupper(
                trim($record['availability'] ?? '')
            ) === 'AVAILABLE'
        ) {
            $available[] = $record;
        }
    }

    return $available;
}

function instructorScheduleFitsAvailablePeriod(
    array $schedule,
    array $availability
): bool {

    $scheduleStart = strtotime(
        $schedule['start_time'] ?? ''
    );

    $scheduleEnd = strtotime(
        $schedule['end_time'] ?? ''
    );

    $availabilityStart = strtotime(
        $availability['start_time'] ?? ''
    );

    $availabilityEnd = strtotime(
        $availability['end_time'] ?? ''
    );

    if (
        $scheduleStart === false ||
        $scheduleEnd === false ||
        $availabilityStart === false ||
        $availabilityEnd === false
    ) {
        return false;
    }

    if (
        $scheduleEnd <= $scheduleStart ||
        $availabilityEnd <= $availabilityStart
    ) {
        return false;
    }

    return (
        $scheduleStart >= $availabilityStart &&
        $scheduleEnd <= $availabilityEnd
    );
}

function getInstructorAvailabilityConflicts(
    PDO $pdo,
    array $schedule,
    ?array $availabilityByInstructor = null
): array {

    if (
        (int)($schedule['instructor_id'] ?? 0) <= 0 ||
        empty($schedule['day_of_week']) ||
        empty($schedule['start_time']) ||
        empty($schedule['end_time'])
    ) {
        return [];
    }

    $instructorId = (int)$schedule['instructor_id'];

    $dayOfWeek = (string)$schedule['day_of_week'];

    if ($availabilityByInstructor === null) {
        $stmt = $pdo->prepare('SELECT * FROM instructor_availability WHERE instructor_id = ?');
        $stmt->execute([$instructorId]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $records = $availabilityByInstructor[$instructorId] ?? [];
    }
    [$records, $requiresSubjectHours] = instructorAvailabilityForClass($records, $schedule);
    $allAvailability = array_filter($records, static fn(array $record): bool =>
        strtoupper((string)$record['day_of_week']) === strtoupper($dayOfWeek)
    );

    $conflicts = [];

    $unavailablePeriods =
        getInstructorUnavailablePeriods(
            $pdo,
            $instructorId,
            $dayOfWeek,
            (string)$schedule['start_time'],
            (string)$schedule['end_time'],
            $allAvailability
        );

    foreach ($unavailablePeriods as $availability) {

        $conflicts[] = [
            'mode' => 'UNAVAILABLE',
            'availability' => $availability
        ];
    }

    $availablePeriods = [];

    foreach ($allAvailability as $record) {

        if (
            strtoupper(
                trim($record['availability'] ?? '')
            ) === 'AVAILABLE'
        ) {
            $availablePeriods[] = $record;
        }
    }

    if ($availablePeriods || $requiresSubjectHours) {

        $fitsAvailablePeriod = false;

        foreach ($availablePeriods as $availability) {

            if (
                instructorScheduleFitsAvailablePeriod(
                    $schedule,
                    $availability
                )
            ) {
                $fitsAvailablePeriod = true;
                break;
            }
        }

        if (!$fitsAvailablePeriod) {

            $conflicts[] = [
                'mode' => 'OUTSIDE_AVAILABLE',
                'availability' => [
                    'id' => 0,
                    'instructor_id' => $instructorId,
                    'day_of_week' => $dayOfWeek,
                    'start_time' => $schedule['start_time'],
                    'end_time' => $schedule['end_time'],
                    'availability' => 'AVAILABLE'
                ]
            ];
        }
    }

    return $conflicts;
}

function findDuplicateSchedule(
    PDO $pdo,
    int $academicYearId,
    int $semesterId,
    int $sectionId,
    int $subjectId,
    int $instructorId,
    int $roomId,
    int $timeSlotId,
    int $excludeId = 0
): ?array {

    $sql = "
        SELECT
            s.id,

            sub.subject_code,
            sub.subject_name,

            sec.section_code,
            sec.section_name,

            CONCAT(
                i.first_name,
                ' ',
                CASE
                    WHEN i.middle_name IS NOT NULL
                    AND i.middle_name <> ''
                    THEN CONCAT(LEFT(i.middle_name, 1), '. ')
                    ELSE ''
                END,
                i.last_name
            ) AS instructor_name,

            r.room_code,

            ts.day_of_week,
            ts.start_time,
            ts.end_time

        FROM schedules s

        LEFT JOIN subjects sub
            ON sub.id = s.subject_id

        LEFT JOIN sections sec
            ON sec.id = s.section_id

        LEFT JOIN instructors i
            ON i.id = s.instructor_id

        LEFT JOIN rooms r
            ON r.id = s.room_id

        LEFT JOIN time_slots ts
            ON ts.id = s.time_slot_id

        WHERE
            s.academic_year_id = ?
            AND s.semester_id = ?
            AND s.section_id = ?
            AND s.subject_id = ?
            AND s.instructor_id = ?
            AND s.room_id = ?
            AND s.time_slot_id = ?
    ";

    $params = [
        $academicYearId,
        $semesterId,
        $sectionId,
        $subjectId,
        $instructorId,
        $roomId,
        $timeSlotId
    ];

    if ($excludeId > 0) {

        $sql .= " AND s.id <> ?";

        $params[] = $excludeId;
    }

    $sql .= " ORDER BY s.id ASC LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $duplicate = $stmt->fetch(PDO::FETCH_ASSOC);

    return $duplicate ?: null;
}

function getConflictsForProposedSchedule(
    PDO $pdo,
    array $proposed,
    int $excludeId = 0
): array {

    $schedules =
        loadAllSchedulesForConflict($pdo);

    $conflicts = [];

    foreach ($schedules as $existing) {

        if (
            $excludeId > 0 &&
            (int)$existing['id'] === $excludeId
        ) {
            continue;
        }

        $types =
            getScheduleConflictTypes(
                $proposed,
                $existing
            );

        foreach ($types as $type) {

            $conflicts[] = [
                'type' => $type,
                'existing' => $existing
            ];
        }
    }

    $availabilityConflicts =
        getInstructorAvailabilityConflicts(
            $pdo,
            $proposed
        );

    foreach ($availabilityConflicts as $availabilityConflict) {

        $conflicts[] = [
            'type' => 'INSTRUCTOR_AVAILABILITY',
            'mode' =>
                $availabilityConflict['mode']
                ?? 'UNAVAILABLE',

            'availability' =>
                $availabilityConflict['availability']
                ?? [],

            'existing' => $proposed
        ];
    }

    return $conflicts;
}

function buildScheduleConflictMessage(
    array $conflicts
): string {

    if (empty($conflicts)) {
        return '';
    }

    $messages = [];

    foreach ($conflicts as $conflict) {

        $type = $conflict['type'] ?? '';

        if ($type === 'INSTRUCTOR_AVAILABILITY') {

            $availability =
                $conflict['availability'] ?? [];

            $mode =
                $conflict['mode'] ?? 'UNAVAILABLE';

            $day =
                scheduleConflictFormatDay(
                    $availability['day_of_week']
                    ??
                    ($conflict['existing']['day_of_week'] ?? '')
                );

            $start =
                scheduleConflictFormatTime(
                    $availability['start_time'] ?? ''
                );

            $end =
                scheduleConflictFormatTime(
                    $availability['end_time'] ?? ''
                );

            if ($mode === 'OUTSIDE_AVAILABLE') {

                $scheduleStart =
                    scheduleConflictFormatTime(
                        $conflict['existing']['start_time'] ?? ''
                    );

                $scheduleEnd =
                    scheduleConflictFormatTime(
                        $conflict['existing']['end_time'] ?? ''
                    );

                $messages[] =
                    'The instructor does not have an available period covering the entire requested schedule on ' .
                    $day .
                    ' from ' .
                    $scheduleStart .
                    ' to ' .
                    $scheduleEnd .
                    '.';

                continue;
            }

            $messages[] =
                'The instructor is unavailable on ' .
                $day .
                ' from ' .
                $start .
                ' to ' .
                $end .
                '.';

            continue;
        }

        $existing =
            $conflict['existing'] ?? [];

        $subject =
            trim(
                ($existing['subject_code'] ?? '') .
                (
                    !empty($existing['subject_name'])
                        ? ' - ' . $existing['subject_name']
                        : ''
                )
            );

        if ($subject === '') {

            $subject =
                'Schedule #' .
                ($existing['id'] ?? '');
        }

        $day =
            scheduleConflictFormatDay(
                $existing['day_of_week'] ?? ''
            );

        $start =
            scheduleConflictFormatTime(
                $existing['start_time'] ?? ''
            );

        $end =
            scheduleConflictFormatTime(
                $existing['end_time'] ?? ''
            );

        switch ($type) {

            case 'INSTRUCTOR':

                $instructor =
                    $existing['instructor_name']
                    ?? 'the same instructor';

                if (trim($instructor) === '') {
                    $instructor =
                        'the same instructor';
                }

                $messages[] =
                    'Instructor ' .
                    $instructor .
                    ' is already assigned to ' .
                    $subject .
                    ' on ' .
                    $day .
                    ' from ' .
                    $start .
                    ' to ' .
                    $end .
                    '.';

                break;

            case 'ROOM':

                $room =
                    $existing['room_code']
                    ?? 'the same room';

                if (trim($room) === '') {
                    $room = 'the same room';
                }

                $occupant = trim((string)($existing['instructor_name'] ?? '')) ?: 'the assigned instructor';
                $class = trim((string)($existing['section_code'] ?? ''));
                if ($class === '') {
                    $class = trim((string)($existing['section_name'] ?? ''));
                }

                $messages[] =
                    'Room ' .
                    $room .
                    ' is already occupied by ' .
                    $occupant .
                    ' teaching ' .
                    $subject .
                    ($class !== '' ? ' for ' . $class : '') .
                    ' on ' .
                    $day .
                    ' from ' .
                    $start .
                    ' to ' .
                    $end .
                    '.';

                break;

            case 'SECTION':

                $section =
                    $existing['section_code']
                    ?? 'the same section';

                if (trim($section) === '') {
                    $section =
                        'the same section';
                }

                $messages[] =
                    'Section ' .
                    $section .
                    ' already has ' .
                    $subject .
                    ' on ' .
                    $day .
                    ' from ' .
                    $start .
                    ' to ' .
                    $end .
                    '.';

                break;
        }
    }

    $messages =
        array_values(
            array_unique($messages)
        );

    if (empty($messages)) {
        return 'The schedule conflicts with an existing schedule.';
    }

    if (count($messages) === 1) {

        return
            'Cannot save schedule: ' .
            $messages[0];
    }

    return
        'Cannot save schedule because multiple conflicts were detected: ' .
        implode(' ', $messages);
}

function buildScheduleConflictDescription(
    array $a,
    array $b,
    string $type
): string {

    $aSubject =
        $a['subject_code'] ??
        'Schedule #' . $a['id'];

    $bSubject =
        $b['subject_code'] ??
        'Schedule #' . $b['id'];

    $day =
        scheduleConflictFormatDay(
            $a['day_of_week'] ?? ''
        );

    $aStart =
        scheduleConflictFormatTime(
            $a['start_time'] ?? ''
        );

    $aEnd =
        scheduleConflictFormatTime(
            $a['end_time'] ?? ''
        );

    $bStart =
        scheduleConflictFormatTime(
            $b['start_time'] ?? ''
        );

    $bEnd =
        scheduleConflictFormatTime(
            $b['end_time'] ?? ''
        );

    switch ($type) {

        case 'INSTRUCTOR':

            return
                'Instructor conflict: ' .
                $aSubject .
                ' (Schedule #' .
                $a['id'] .
                ') and ' .
                $bSubject .
                ' (Schedule #' .
                $b['id'] .
                ') use the same instructor on ' .
                $day .
                '. Time: ' .
                $aStart .
                ' - ' .
                $aEnd .
                ' / ' .
                $bStart .
                ' - ' .
                $bEnd .
                '.';

        case 'ROOM':

            return
                'Room conflict: ' .
                $aSubject .
                ' (Schedule #' .
                $a['id'] .
                ') and ' .
                $bSubject .
                ' (Schedule #' .
                $b['id'] .
                ') use the same room on ' .
                $day .
                '. Time: ' .
                $aStart .
                ' - ' .
                $aEnd .
                ' / ' .
                $bStart .
                ' - ' .
                $bEnd .
                '.';

        case 'SECTION':

            return
                'Section conflict: ' .
                $aSubject .
                ' (Schedule #' .
                $a['id'] .
                ') and ' .
                $bSubject .
                ' (Schedule #' .
                $b['id'] .
                ') use the same section on ' .
                $day .
                '. Time: ' .
                $aStart .
                ' - ' .
                $aEnd .
                ' / ' .
                $bStart .
                ' - ' .
                $bEnd .
                '.';

        default:

            return
                'Schedule #' .
                $a['id'] .
                ' conflicts with Schedule #' .
                $b['id'] .
                '.';
    }
}

function buildInstructorAvailabilityConflictDescription(
    array $schedule,
    array $availability,
    string $mode = 'UNAVAILABLE'
): string {

    $subject =
        !empty($schedule['subject_code'])
            ? $schedule['subject_code']
            : 'Schedule #' . $schedule['id'];

    if (!empty($schedule['subject_name'])) {

        $subject .=
            ' - ' .
            $schedule['subject_name'];
    }

    $day =
        scheduleConflictFormatDay(
            $schedule['day_of_week']
            ??
            $availability['day_of_week']
            ??
            ''
        );

    $scheduleStart =
        scheduleConflictFormatTime(
            $schedule['start_time'] ?? ''
        );

    $scheduleEnd =
        scheduleConflictFormatTime(
            $schedule['end_time'] ?? ''
        );

    $availabilityStart =
        scheduleConflictFormatTime(
            $availability['start_time'] ?? ''
        );

    $availabilityEnd =
        scheduleConflictFormatTime(
            $availability['end_time'] ?? ''
        );

    $instructor =
        $schedule['instructor_name']
        ??
        'the assigned instructor';

    if (trim($instructor) === '') {

        $instructor =
            'the assigned instructor';
    }

    if ($mode === 'OUTSIDE_AVAILABLE') {

        return
            'Instructor availability conflict: ' .
            $subject .
            ' (Schedule #' .
            $schedule['id'] .
            ') assigns Instructor ' .
            $instructor .
            ' on ' .
            $day .
            ' from ' .
            $scheduleStart .
            ' to ' .
            $scheduleEnd .
            ', but no single AVAILABLE period covers the entire requested schedule.';
    }

    return
        'Instructor availability conflict: ' .
        $subject .
        ' (Schedule #' .
        $schedule['id'] .
        ') assigns Instructor ' .
        $instructor .
        ' on ' .
        $day .
        ' from ' .
        $scheduleStart .
        ' to ' .
        $scheduleEnd .
        ', but the instructor is marked UNAVAILABLE from ' .
        $availabilityStart .
        ' to ' .
        $availabilityEnd .
        '.';
}

/**
 * Synchronize the schedule_conflicts table.
 *
 * IMPORTANT:
 * This function is transaction-aware.
 *
 * If schedules.php has already started a transaction,
 * this function will NOT start another transaction.
 *
 * If this function is called by itself without an active
 * transaction, it will start and manage its own transaction.
 */
function syncScheduleConflicts(PDO $pdo): int
{
    $startedTransaction = !$pdo->inTransaction();
    if ($startedTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $schedules = loadAllSchedulesForConflict($pdo);
        $availabilityByInstructor = [];
        if ($schedules) {
            $availabilityRows = $pdo->query("
                SELECT instructor_id, day_of_week, start_time, end_time, availability, id, academic_year_id, semester_id, subject_id
                FROM instructor_availability
                ORDER BY instructor_id, day_of_week, start_time, id
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($availabilityRows as $row) {
                $availabilityByInstructor[(int)$row['instructor_id']][] = $row;
            }
        }

        $existingRows = $pdo->query("
            SELECT id, schedule_id, conflict_type, severity, description
            FROM schedule_conflicts ORDER BY id
        ")->fetchAll(PDO::FETCH_ASSOC);

        $existing = [];
        $deleteIds = [];
        foreach ($existingRows as $row) {
            $scheduleId = (int)$row['schedule_id'];
            $type = $row['conflict_type'];
            $other = 'AVAILABILITY';

            if ($type !== 'INSTRUCTOR_AVAILABILITY') {
                preg_match_all('/Schedule #(\d+)/', (string)$row['description'], $matches);
                $other = null;
                foreach ($matches[1] as $id) {
                    if ((int)$id !== $scheduleId) {
                        $other = (int)$id;
                        break;
                    }
                }
                if (!$other) {
                    continue;
                }
            }

            $key = $scheduleId . '|' . $type . '|' . $other;
            if (isset($existing[$key])) {
                $deleteIds[] = (int)$row['id'];
            } else {
                $existing[$key] = $row;
            }
        }

        $desired = [];
        $periodDayKey = static fn(array $schedule): string => (int)$schedule['academic_year_id']
            . '|' . (int)$schedule['semester_id'] . '|' . strtoupper(trim((string)$schedule['day_of_week']));
        $byPeriodDay = [];
        foreach ($schedules as $schedule) {
            if (!empty($schedule['day_of_week'])) {
                $byPeriodDay[$periodDayKey($schedule)][] = $schedule;
            }
        }

        foreach ($schedules as $a) {
            foreach ($byPeriodDay[$periodDayKey($a)] ?? [] as $b) {
                if ((int)$b['id'] <= (int)$a['id']) {
                    continue;
                }
                foreach (getScheduleConflictTypes($a, $b) as $type) {
                    $desired[$a['id'] . '|' . $type . '|' . $b['id']] = [
                        $a['id'], $type, buildScheduleConflictDescription($a, $b, $type),
                    ];
                    $desired[$b['id'] . '|' . $type . '|' . $a['id']] = [
                        $b['id'], $type, buildScheduleConflictDescription($b, $a, $type),
                    ];
                }
            }
        }

        foreach ($schedules as $schedule) {
            $id = (int)$schedule['id'];
            foreach (getInstructorAvailabilityConflicts($pdo, $schedule, $availabilityByInstructor) as $conflict) {
                // A schedule has one availability record. Preserve the last explanation
                // the original scan used when several unavailable windows overlapped.
                $desired[$id . '|INSTRUCTOR_AVAILABILITY|AVAILABILITY'] = [
                    $id,
                    'INSTRUCTOR_AVAILABILITY',
                    buildInstructorAvailabilityConflictDescription(
                        $schedule, $conflict['availability'] ?? [], $conflict['mode'] ?? 'UNAVAILABLE'
                    ),
                ];
            }
        }

        $inserts = [];
        $updates = [];
        foreach ($desired as $key => $record) {
            if (!isset($existing[$key])) {
                $inserts[] = $record;
            } elseif ($existing[$key]['severity'] !== 'CRITICAL' || $existing[$key]['description'] !== $record[2]) {
                $updates[(int)$existing[$key]['id']] = $record[2];
            }
        }
        foreach (array_diff_key($existing, $desired) as $row) {
            $deleteIds[] = (int)$row['id'];
        }

        foreach (array_chunk($deleteIds, 200) as $ids) {
            $parameters = implode(', ', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM schedule_conflicts WHERE id IN ($parameters)")->execute($ids);
        }
        foreach (array_chunk($inserts, 200) as $records) {
            $values = implode(', ', array_fill(0, count($records), "(?, ?, 'CRITICAL', ?, 'OPEN')"));
            $pdo->prepare("
                INSERT INTO schedule_conflicts (schedule_id, conflict_type, severity, description, status)
                VALUES $values
            ")->execute(array_merge(...$records));
        }
        foreach (array_chunk($updates, 200, true) as $records) {
            $cases = [];
            $parameters = [];
            foreach ($records as $id => $description) {
                $cases[] = 'WHEN ? THEN ?';
                array_push($parameters, $id, $description);
            }
            $caseSql = implode(' ', $cases);
            $ids = array_keys($records);
            $idSql = implode(', ', array_fill(0, count($ids), '?'));
            $pdo->prepare("
                UPDATE schedule_conflicts
                SET severity = 'CRITICAL', description = CASE id $caseSql ELSE description END
                WHERE id IN ($idSql)
            ")->execute(array_merge($parameters, $ids));
        }

        if ($startedTransaction) {
            $pdo->commit();
        }
        return count($deleteIds) + count($inserts);
    } catch (Throwable $error) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function deleteScheduleConflictRecords(
    PDO $pdo,
    int $scheduleId
): void {

    $stmt = $pdo->prepare("
        DELETE FROM schedule_conflicts
        WHERE
            schedule_id = ?
            OR description LIKE ?
    ");

    $stmt->execute([
        $scheduleId,
        '%Schedule #' . $scheduleId . '%'
    ]);
}

?>
