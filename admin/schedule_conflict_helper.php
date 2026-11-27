<?php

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

function instructorAvailabilityColumns(PDO $pdo, bool $refresh = false): array
{
    static $columns = null;
    if ($columns === null || $refresh) {
        $columns = $pdo->query('SHOW COLUMNS FROM instructor_availability')->fetchAll(PDO::FETCH_COLUMN);
    }
    return $columns;
}

function upgradeInstructorAvailability(PDO $pdo): void
{
    $migrations = [
        'semester_id' => '2026-11-25-instructor-availability-term-scope.sql',
        'subject_id' => '2026-11-27-instructor-availability-subject.sql'
    ];
    if (!array_diff(array_keys($migrations), instructorAvailabilityColumns($pdo))) {
        return;
    }
    if ((int)$pdo->query("SELECT GET_LOCK('pita_instructor_availability_schema', 10)")->fetchColumn() !== 1) {
        throw new RuntimeException('Availability setup is busy. Try again shortly.');
    }

    try {
        $columns = instructorAvailabilityColumns($pdo, true);
        foreach ($migrations as $column => $filename) {
            if (in_array($column, $columns, true)) {
                continue;
            }
            $sql = file_get_contents(__DIR__ . '/../database/migrations/' . $filename);
            if ($sql === false) {
                throw new RuntimeException('The availability database update is missing.');
            }
            $pdo->exec($sql);
        }
        instructorAvailabilityColumns($pdo, true);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('pita_instructor_availability_schema')")->closeCursor();
    }
}

function getInstructorAvailabilityRecords(
    PDO $pdo,
    int $instructorId,
    string $dayOfWeek,
    int $academicYearId,
    int $semesterId
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === '' ||
        $academicYearId <= 0 ||
        $semesterId <= 0
    ) {
        return [];
    }

    $columns = instructorAvailabilityColumns($pdo);
    $hasTerm = in_array('semester_id', $columns, true);
    $subjectColumn = in_array('subject_id', $columns, true) ? 'subject_id' : 'NULL AS subject_id';
    $termFilter = $hasTerm ? 'AND academic_year_id = ? AND semester_id = ?' : '';
    $stmt = $pdo->prepare("
        SELECT
            id,
            instructor_id,
            {$subjectColumn},
            day_of_week,
            start_time,
            end_time,
            availability
        FROM instructor_availability
        WHERE
            instructor_id = ?
            {$termFilter}
            AND UPPER(day_of_week) = UPPER(?)
        ORDER BY
            start_time ASC,
            id ASC
    ");

    $params = $hasTerm ? [$instructorId, $academicYearId, $semesterId] : [$instructorId];
    $params[] = $dayOfWeek;
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getInstructorUnavailablePeriods(
    PDO $pdo,
    int $instructorId,
    string $dayOfWeek,
    string $startTime,
    string $endTime,
    int $academicYearId,
    int $semesterId
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === '' ||
        trim($startTime) === '' ||
        trim($endTime) === '' ||
        $academicYearId <= 0 ||
        $semesterId <= 0
    ) {
        return [];
    }

    $records = getInstructorAvailabilityRecords(
        $pdo,
        $instructorId,
        $dayOfWeek,
        $academicYearId,
        $semesterId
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
    string $dayOfWeek,
    int $academicYearId,
    int $semesterId
): array {

    if (
        $instructorId <= 0 ||
        trim($dayOfWeek) === '' ||
        $academicYearId <= 0 ||
        $semesterId <= 0
    ) {
        return [];
    }

    $records = getInstructorAvailabilityRecords(
        $pdo,
        $instructorId,
        $dayOfWeek,
        $academicYearId,
        $semesterId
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
    array $schedule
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
    $academicYearId = (int)($schedule['academic_year_id'] ?? 0);
    $semesterId = (int)($schedule['semester_id'] ?? 0);
    $subjectId = (int)($schedule['subject_id'] ?? 0);

    $conflicts = [];

    $unavailablePeriods =
        getInstructorUnavailablePeriods(
            $pdo,
            $instructorId,
            $dayOfWeek,
            (string)$schedule['start_time'],
            (string)$schedule['end_time'],
            $academicYearId,
            $semesterId
        );

    foreach ($unavailablePeriods as $availability) {

        $conflicts[] = [
            'mode' => 'UNAVAILABLE',
            'availability' => $availability
        ];
    }

    $allAvailability =
        getInstructorAvailabilityRecords(
            $pdo,
            $instructorId,
            $dayOfWeek,
            $academicYearId,
            $semesterId
        );

    $availablePeriods = [];

    foreach ($allAvailability as $record) {

        if (
            strtoupper(
                trim($record['availability'] ?? '')
            ) === 'AVAILABLE' &&
            ($record['subject_id'] === null || (int)$record['subject_id'] === $subjectId)
        ) {
            $availablePeriods[] = $record;
        }
    }

    if (empty($availablePeriods)) {

        if (empty($unavailablePeriods) && in_array('semester_id', instructorAvailabilityColumns($pdo), true)) {
            $conflicts[] = [
                'mode' => 'NO_AVAILABILITY',
                'availability' => [
                    'id' => 0,
                    'instructor_id' => $instructorId,
                    'academic_year_id' => $academicYearId,
                    'semester_id' => $semesterId,
                    'day_of_week' => $dayOfWeek,
                    'start_time' => '',
                    'end_time' => '',
                    'availability' => 'AVAILABLE'
                ]
            ];
        }

    } else {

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
                    'academic_year_id' => $academicYearId,
                    'semester_id' => $semesterId,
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
                    'The instructor does not have an available period for this subject covering the entire requested schedule on ' .
                    $day .
                    ' from ' .
                    $scheduleStart .
                    ' to ' .
                    $scheduleEnd .
                    ' in the selected academic year and semester' .
                    '.';

                continue;
            }

            if ($mode === 'NO_AVAILABILITY') {
                $messages[] =
                    'No availability has been entered for this instructor and subject on ' .
                    $day .
                    ' for the selected academic year and semester. Add an available period before scheduling this class.';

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

                $instructor = trim(
                    (string)($existing['instructor_name'] ?? '')
                );

                if ($instructor === '') {
                    $instructor = 'an instructor';
                }

                $section = trim(
                    ($existing['section_code'] ?? '') .
                    (
                        !empty($existing['section_name'])
                            ? ' - ' . $existing['section_name']
                            : ''
                    )
                );

                if ($section === '') {
                    $section = 'the selected class';
                }

                $messages[] =
                    'Room ' .
                    $room .
                    ' is already occupied by Instructor ' .
                    $instructor .
                    ' for ' .
                    $subject .
                    ' (' .
                    $section .
                    ') on ' .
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

    if ($mode === 'NO_AVAILABILITY') {

        $academicTerm = trim(
            ($schedule['academic_year'] ?? '') .
            (
                !empty($schedule['semester_name'])
                    ? ' ' . $schedule['semester_name']
                    : ''
            )
        );

        return
            'Instructor availability conflict: Instructor ' .
            $instructor .
            ' has no AVAILABLE period recorded on ' .
            $day .
            (
                $academicTerm !== ''
                    ? ' for ' . $academicTerm
                    : ''
            ) .
            '. Enter an availability period before assigning ' .
            $subject .
            ' (Schedule #' .
            $schedule['id'] .
            ').';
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
    $schedules =
        loadAllSchedulesForConflict($pdo);

    $validKeys = [];

    $changes = 0;

    /*
     * FIX:
     * Do not start a second transaction if the caller
     * already has one active.
     */
    $startedTransaction = false;

    if (!$pdo->inTransaction()) {

        $pdo->beginTransaction();

        $startedTransaction = true;
    }

    try {

        $existingStmt = $pdo->query("
            SELECT
                id,
                schedule_id,
                conflict_type,
                description,
                status
            FROM schedule_conflicts
        ");

        $existingRows =
            $existingStmt->fetchAll(
                PDO::FETCH_ASSOC
            );

        $existingMap = [];

        foreach ($existingRows as $row) {

            $ids = [];

            /*
             * FIX:
             * Correct regex:
             * /Schedule #(\d+)/
             */
            if (
                preg_match_all(
                    '/Schedule #(\d+)/',
                    $row['description'] ?? '',
                    $matches
                )
            ) {

                foreach ($matches[1] as $scheduleId) {

                    $ids[] =
                        (int)$scheduleId;
                }
            }

            $ids =
                array_values(
                    array_unique($ids)
                );

            $scheduleId =
                (int)$row['schedule_id'];

            $otherScheduleId = null;

            foreach ($ids as $candidateId) {

                if (
                    $candidateId !==
                    $scheduleId
                ) {

                    $otherScheduleId =
                        $candidateId;

                    break;
                }
            }

            /*
             * Instructor availability conflicts
             * are unique per schedule.
             */
            if (
                $row['conflict_type'] ===
                'INSTRUCTOR_AVAILABILITY' ||
                (
                    $row['conflict_type'] === 'INSTRUCTOR' &&
                    strpos($row['description'] ?? '', 'Instructor availability conflict:') === 0
                )
            ) {

                $key =
                    $scheduleId .
                    '|INSTRUCTOR_AVAILABILITY|AVAILABILITY';

                if (!isset($existingMap[$key])) {

                    $existingMap[$key] =
                        $row;

                } else {

                    /*
                     * Remove duplicate existing
                     * conflict record.
                     */
                    $duplicateDelete =
                        $pdo->prepare("
                            DELETE FROM schedule_conflicts
                            WHERE id = ?
                        ");

                    $duplicateDelete->execute([
                        $row['id']
                    ]);

                    $changes++;
                }

                continue;
            }

            if (!$otherScheduleId) {
                continue;
            }

            $key =
                $scheduleId .
                '|' .
                $row['conflict_type'] .
                '|' .
                $otherScheduleId;

            if (!isset($existingMap[$key])) {

                $existingMap[$key] =
                    $row;

            } else {

                /*
                 * Remove duplicate existing
                 * conflict record.
                 */
                $duplicateDelete =
                    $pdo->prepare("
                        DELETE FROM schedule_conflicts
                        WHERE id = ?
                    ");

                $duplicateDelete->execute([
                    $row['id']
                ]);

                $changes++;
            }
        }

        /*
         * Prepared statements used for inserting
         * and updating conflict records.
         */
        $insert = $pdo->prepare("
            INSERT INTO schedule_conflicts (
                schedule_id,
                conflict_type,
                severity,
                description,
                status
            )
            VALUES (
                ?,
                ?,
                'CRITICAL',
                ?,
                'OPEN'
            )
        ");

        $update = $pdo->prepare("
            UPDATE schedule_conflicts
            SET
                severity = 'CRITICAL',
                description = ?
            WHERE id = ?
        ");

        /*
         * Compare every schedule against every other
         * schedule.
         */
        for (
            $i = 0;
            $i < count($schedules);
            $i++
        ) {

            $a = $schedules[$i];

            for (
                $j = $i + 1;
                $j < count($schedules);
                $j++
            ) {

                $b = $schedules[$j];

                $types =
                    getScheduleConflictTypes(
                        $a,
                        $b
                    );

                foreach ($types as $type) {

                    /*
                     * Conflict record for schedule A.
                     */
                    $descriptionA =
                        buildScheduleConflictDescription(
                            $a,
                            $b,
                            $type
                        );

                    $keyA =
                        $a['id'] .
                        '|' .
                        $type .
                        '|' .
                        $b['id'];

                    $validKeys[$keyA] = true;

                    if (
                        isset(
                            $existingMap[$keyA]
                        )
                    ) {

                        $update->execute([
                            $descriptionA,
                            $existingMap[$keyA]['id']
                        ]);

                    } else {

                        $insert->execute([
                            $a['id'],
                            $type,
                            $descriptionA
                        ]);

                        $changes++;
                    }

                    /*
                     * Conflict record for schedule B.
                     */
                    $descriptionB =
                        buildScheduleConflictDescription(
                            $b,
                            $a,
                            $type
                        );

                    $keyB =
                        $b['id'] .
                        '|' .
                        $type .
                        '|' .
                        $a['id'];

                    $validKeys[$keyB] = true;

                    if (
                        isset(
                            $existingMap[$keyB]
                        )
                    ) {

                        $update->execute([
                            $descriptionB,
                            $existingMap[$keyB]['id']
                        ]);

                    } else {

                        $insert->execute([
                            $b['id'],
                            $type,
                            $descriptionB
                        ]);

                        $changes++;
                    }
                }
            }
        }

        /*
         * Check instructor availability conflicts.
         */
        foreach ($schedules as $schedule) {

            $availabilityConflicts =
                getInstructorAvailabilityConflicts(
                    $pdo,
                    $schedule
                );

            foreach (
                $availabilityConflicts
                as $availabilityConflict
            ) {

                $scheduleId =
                    (int)$schedule['id'];

                $mode =
                    $availabilityConflict['mode']
                    ??
                    'UNAVAILABLE';

                $availability =
                    $availabilityConflict['availability']
                    ??
                    [];

                $key =
                    $scheduleId .
                    '|INSTRUCTOR_AVAILABILITY|AVAILABILITY';

                $validKeys[$key] = true;

                $description =
                    buildInstructorAvailabilityConflictDescription(
                        $schedule,
                        $availability,
                        $mode
                    );

                if (
                    isset(
                        $existingMap[$key]
                    )
                ) {

                    $update->execute([
                        $description,
                        $existingMap[$key]['id']
                    ]);

                } else {

                    $insert->execute([
                        $scheduleId,
                        'INSTRUCTOR',
                        $description
                    ]);

                    $changes++;
                }
            }
        }

 
        $delete = $pdo->prepare("
            DELETE FROM schedule_conflicts
            WHERE id = ?
        ");

        foreach (
            $existingMap as $key => $row
        ) {

            if (
                !isset(
                    $validKeys[$key]
                )
            ) {

                $delete->execute([
                    $row['id']
                ]);

                $changes++;
            }
        }


        if (
            $startedTransaction &&
            $pdo->inTransaction()
        ) {

            $pdo->commit();
        }

        return $changes;

    } catch (Throwable $e) {

        if (
            $startedTransaction &&
            $pdo->inTransaction()
        ) {

            $pdo->rollBack();
        }

        throw $e;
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
