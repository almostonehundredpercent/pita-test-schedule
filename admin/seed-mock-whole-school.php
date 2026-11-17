<?php
require_once __DIR__ . '/includes/require-admin.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/schedule_conflict_helper.php';

if (($_SERVER['HTTP_HOST'] ?? '') !== 'pita-scheduling-test.onrender.com') {
    http_response_code(404);
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function mockSeedEscape(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function mockSeedPeriod(PDO $pdo): array
{
    $year = $pdo->query("SELECT id, academic_year FROM academic_years WHERE status = 'ACTIVE' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $semester = $pdo->query("SELECT id, semester_name FROM semesters WHERE status = 'ACTIVE' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$year || !$semester) {
        throw new RuntimeException('Set an active academic year and semester first.');
    }
    return [$year, $semester];
}

function mockSeedSemesterCodes(string $name): array
{
    $name = strtoupper(trim($name));
    if (str_contains($name, '1') || str_contains($name, 'FIRST')) {
        return ['1ST', '1', 'FIRST', '1ST SEMESTER'];
    }
    if (str_contains($name, '2') || str_contains($name, 'SECOND')) {
        return ['2ND', '2', 'SECOND', '2ND SEMESTER'];
    }
    return ['SUMMER', '3', '3RD'];
}

function mockSeedCourses(PDO $pdo, int $semesterId, string $semesterName): array
{
    $codes = mockSeedSemesterCodes($semesterName);
    $marks = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("\n        SELECT DISTINCT sec.id AS section_id, sec.section_code, sec.capacity AS section_capacity,\n               sec.year_level_id, yl.year_number, yl.year_name, p.program_code, p.department,\n               sub.id AS subject_id, sub.subject_code, sub.subject_name, sub.lecture_hours,\n               sub.laboratory_hours, sub.room_type\n        FROM sections sec\n        INNER JOIN year_levels yl ON yl.id = sec.year_level_id\n        INNER JOIN programs p ON p.id = sec.program_id\n        INNER JOIN program_subjects ps ON ps.program_id = sec.program_id\n             AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)\n        INNER JOIN subjects sub ON sub.id = ps.subject_id\n        WHERE sec.status = 'ACTIVE' AND p.status = 'ACTIVE' AND sub.status = 'ACTIVE'\n          AND UPPER(COALESCE(ps.semester_number, '')) IN ($marks)\n        ORDER BY sec.section_code, sub.subject_code\n    ");
    $stmt->execute($codes);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function mockSeedActiveSections(PDO $pdo): array
{
    return $pdo->query("\n        SELECT sec.id AS section_id, sec.section_code, sec.capacity AS section_capacity,\n               sec.year_level_id, yl.year_number, yl.year_name, p.id AS program_id,\n               p.program_code, p.department\n        FROM sections sec\n        INNER JOIN year_levels yl ON yl.id = sec.year_level_id\n        INNER JOIN programs p ON p.id = sec.program_id\n        WHERE sec.status = 'ACTIVE' AND p.status = 'ACTIVE'\n        ORDER BY sec.section_code\n    ")->fetchAll(PDO::FETCH_ASSOC);
}

function mockSeedFallbackSubjects(PDO $pdo): array
{
    return $pdo->query("\n        SELECT DISTINCT p.id AS program_id, ps.year_level_id, sub.id AS subject_id,\n               sub.subject_code, sub.subject_name\n        FROM programs p\n        INNER JOIN program_subjects ps ON ps.program_id = p.id\n        INNER JOIN subjects sub ON sub.id = ps.subject_id\n        WHERE p.status = 'ACTIVE' AND sub.status = 'ACTIVE'\n          AND UPPER(COALESCE(sub.room_type, 'REGULAR')) NOT LIKE '%LAB%'\n        ORDER BY p.id, ps.year_level_id NULLS LAST, sub.subject_code\n    ")->fetchAll(PDO::FETCH_ASSOC);
}

function mockSeedSlot(PDO $pdo, string $day, string $start, string $end): int
{
    $find = $pdo->prepare('SELECT id FROM time_slots WHERE UPPER(day_of_week) = ? AND start_time = ? AND end_time = ? LIMIT 1');
    $find->execute([$day, $start, $end]);
    $id = $find->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
    $insertSql = "INSERT INTO time_slots (day_of_week, start_time, end_time, status) VALUES (?, ?, ?, 'AVAILABLE')";
    if ($isPostgres) {
        $insertSql .= ' RETURNING id';
    }
    $insert = $pdo->prepare($insertSql);
    $insert->execute([$day, $start, $end]);
    return $isPostgres ? (int)$insert->fetchColumn() : (int)$pdo->lastInsertId();
}

function mockSeedOverlap(array $a, array $b): bool
{
    return $a['day'] === $b['day'] && $a['start'] < $b['end'] && $a['end'] > $b['start'];
}

function mockSeedConflict(array $candidate, array $occupied): bool
{
    foreach ($occupied as $row) {
        if (mockSeedOverlap($candidate, $row)
            && ($candidate['section_id'] === $row['section_id']
                || $candidate['room_id'] === $row['room_id']
                || $candidate['instructor_id'] === $row['instructor_id'])) {
            return true;
        }
    }
    return false;
}

$message = '';
$error = '';
$summary = null;

try {
    [$year, $semester] = mockSeedPeriod($pdo);
    $courses = mockSeedCourses($pdo, (int)$semester['id'], (string)$semester['semester_name']);
    $activeSections = mockSeedActiveSections($pdo);
    $existing = $pdo->prepare('SELECT COUNT(*) FROM schedules WHERE academic_year_id = ? AND semester_id = ?');
    $existing->execute([(int)$year['id'], (int)$semester['id']]);
    $existingCount = (int)$existing->fetchColumn();
    $sectionCounts = $pdo->prepare("SELECT COUNT(DISTINCT section_id) FROM schedules WHERE academic_year_id = ? AND semester_id = ? AND status <> 'REJECTED'");
    $sectionCounts->execute([(int)$year['id'], (int)$semester['id']]);
    $coveredSectionCount = (int)$sectionCounts->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
            throw new RuntimeException('Your session expired. Refresh and try again.');
        }
        $publishedCount = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE academic_year_id = ? AND semester_id = ? AND status <> 'DRAFT' AND status <> 'REJECTED'");
        $publishedCount->execute([(int)$year['id'], (int)$semester['id']]);
        if ((int)$publishedCount->fetchColumn() > 0) {
            throw new RuntimeException('This active term already has approved or published schedules. The mock seeder will not change them.');
        }
        if (!$activeSections) {
            throw new RuntimeException('No active sections were found for the active programs.');
        }

        $pdo->beginTransaction();

        $instructorRows = $pdo->query("SELECT id, employee_number, department FROM instructors WHERE status = 'ACTIVE' AND employee_number LIKE 'MOCK-%' ORDER BY employee_number")->fetchAll(PDO::FETCH_ASSOC);
        $instructorsByDepartment = [];
        foreach ($instructorRows as $row) {
            $instructorsByDepartment[strtoupper(trim((string)$row['department']))][] = (int)$row['id'];
        }
        if (count($instructorRows) < 12) {
            throw new RuntimeException('At least 12 active MOCK instructors are required.');
        }

        $rooms = $pdo->query("SELECT id, room_code, room_type, capacity FROM rooms WHERE status = 'AVAILABLE' ORDER BY room_code")->fetchAll(PDO::FETCH_ASSOC);
        $classrooms = array_values(array_filter($rooms, static fn($room) => !str_contains(strtoupper((string)$room['room_type']), 'LAB')));
        $laboratories = array_values(array_filter($rooms, static fn($room) => str_contains(strtoupper((string)$room['room_type']), 'LAB')));
        if (count($classrooms) < 10 || count($laboratories) < 2) {
            throw new RuntimeException('The active inventory must include classrooms and two available laboratories.');
        }

        $existingSectionRows = $pdo->prepare("SELECT DISTINCT section_id FROM schedules WHERE academic_year_id = ? AND semester_id = ? AND status <> 'REJECTED'");
        $existingSectionRows->execute([(int)$year['id'], (int)$semester['id']]);
        $alreadyCovered = array_fill_keys(array_map('intval', $existingSectionRows->fetchAll(PDO::FETCH_COLUMN)), true);
        $coursesToSchedule = array_values(array_filter($courses, static fn($course) => !isset($alreadyCovered[(int)$course['section_id']])));
        $mappedSections = array_fill_keys(array_map(static fn($course) => (int)$course['section_id'], $courses), true);
        $fallbacks = mockSeedFallbackSubjects($pdo);
        $subjectsByProgramYear = [];
        $subjectsByProgram = [];
        foreach ($fallbacks as $fallback) {
            $programId = (int)$fallback['program_id'];
            $subjectsByProgram[$programId][] = $fallback;
            if ($fallback['year_level_id'] !== null) {
                $subjectsByProgramYear[$programId][(int)$fallback['year_level_id']][] = $fallback;
            }
        }
        $generalFallback = $pdo->query("SELECT id AS subject_id, subject_code, subject_name FROM subjects WHERE status = 'ACTIVE' AND UPPER(COALESCE(room_type, 'REGULAR')) NOT LIKE '%LAB%' ORDER BY subject_code")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($activeSections as $section) {
            $sectionId = (int)$section['section_id'];
            if (isset($alreadyCovered[$sectionId]) || isset($mappedSections[$sectionId])) {
                continue;
            }
            $programId = (int)$section['program_id'];
            $subjectPool = $subjectsByProgramYear[$programId][(int)$section['year_level_id']] ?? $subjectsByProgram[$programId] ?? $generalFallback;
            if (!$subjectPool) {
                throw new RuntimeException('No active non-laboratory subjects are available for mock meetings.');
            }
            $fallback = $subjectPool[$sectionId % count($subjectPool)];
            $coursesToSchedule[] = $section + [
                'subject_id' => (int)$fallback['subject_id'],
                'subject_code' => (string)$fallback['subject_code'],
                'subject_name' => (string)$fallback['subject_name'],
                'lecture_hours' => 1,
                'laboratory_hours' => 0,
                'room_type' => 'REGULAR',
                'mock_fallback' => true
            ];
        }
        if (!$coursesToSchedule) {
            $summary = ['year' => $year['academic_year'], 'semester' => $semester['semester_name'], 'sections' => $coveredSectionCount, 'courses' => count($courses), 'meetings' => 0, 'rooms' => count($rooms), 'instructors' => count($instructorRows)];
            $message = 'Every active section already has draft meetings for this term.';
            $pdo->commit();
        } else {

        $days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'];
        $oneHourStarts = ['07:30:00', '08:30:00', '09:30:00', '10:30:00', '13:00:00', '14:00:00', '15:00:00', '16:00:00'];
        $twoHourStarts = ['07:30:00', '09:30:00', '13:00:00', '15:00:00'];
        $timeSlots = [];
        foreach ($days as $day) {
            foreach ($oneHourStarts as $start) {
                $end = date('H:i:s', strtotime($start) + 3600);
                $timeSlots[] = ['id' => mockSeedSlot($pdo, $day, $start, $end), 'day' => $day, 'start' => $start, 'end' => $end, 'hours' => 1];
            }
            foreach ($twoHourStarts as $start) {
                $end = date('H:i:s', strtotime($start) + 7200);
                $timeSlots[] = ['id' => mockSeedSlot($pdo, $day, $start, $end), 'day' => $day, 'start' => $start, 'end' => $end, 'hours' => 2];
            }
        }

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $isPostgres = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $insertScheduleSql = "INSERT INTO schedules (academic_year_id, semester_id, section_id, subject_id, instructor_id, room_id, time_slot_id, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?)";
        if ($isPostgres) {
            $insertScheduleSql .= ' RETURNING id';
        }
        $insertSchedule = $pdo->prepare($insertScheduleSql);
        $insertHistory = $pdo->prepare('INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data) VALUES (?, ?, ?, ?, ?)');
        $occupiedStmt = $pdo->prepare("\n            SELECT s.section_id, s.instructor_id, s.room_id, ts.day_of_week AS day,\n                   ts.start_time AS start, ts.end_time AS end\n            FROM schedules s INNER JOIN time_slots ts ON ts.id = s.time_slot_id\n            WHERE s.academic_year_id = ? AND s.semester_id = ? AND s.status <> 'REJECTED'\n        ");
        $occupiedStmt->execute([(int)$year['id'], (int)$semester['id']]);
        $occupied = array_map(static fn($row) => [
            'section_id' => (int)$row['section_id'],
            'instructor_id' => (int)$row['instructor_id'],
            'room_id' => (int)$row['room_id'],
            'day' => strtoupper((string)$row['day']),
            'start' => (string)$row['start'],
            'end' => (string)$row['end']
        ], $occupiedStmt->fetchAll(PDO::FETCH_ASSOC));
        $inserted = 0;
        $sectionPatterns = ['TUESDAY' => ['TUESDAY', 'THURSDAY', 'SATURDAY'], 'MONDAY' => ['MONDAY', 'WEDNESDAY', 'FRIDAY']];

        foreach ($coursesToSchedule as $course) {
            $sectionId = (int)$course['section_id'];
            $subjectId = (int)$course['subject_id'];
            $yearNumber = (int)$course['year_number'];
            $durationHours = $yearNumber === 4 ? 2 : 1;
            $programCode = strtoupper((string)$course['program_code']);
            $department = match ($programCode) {
                'BSIT' => 'INFORMATION TECHNOLOGY',
                'BSBA' => 'BUSINESS ADMINISTRATION',
                'BSEE' => 'ELECTRICAL ENGINEERING',
                'BEED' => 'EDUCATION',
                default => strtoupper(trim((string)$course['department']))
            };
            $instructorPool = $instructorsByDepartment[$department] ?? $instructorRows;
            if (!$instructorPool) {
                throw new RuntimeException('No mock instructor is available for ' . $department . '.');
            }
            $instructorId = (int)$instructorPool[($sectionId + $subjectId) % count($instructorPool)];
            $dayGroup = $sectionId % 2 === 0 ? $sectionPatterns['TUESDAY'] : $sectionPatterns['MONDAY'];
            $lectureCount = max(0, (int)ceil((float)$course['lecture_hours']));
            $labCount = max(0, (int)ceil((float)$course['laboratory_hours']));
            $sessionTypes = array_merge(array_fill(0, $lectureCount, 'CLASS'), array_fill(0, $labCount, 'LAB'));
            if (!$sessionTypes) {
                $sessionTypes = ['CLASS'];
            }

            foreach ($sessionTypes as $sessionNumber => $sessionType) {
                $isLab = $sessionType === 'LAB' || str_contains(strtoupper((string)$course['room_type']), 'LAB');
                $roomOptions = array_values(array_filter($isLab ? $laboratories : $classrooms, static fn($room) => (int)$room['capacity'] >= (int)$course['section_capacity']));
                if (!$roomOptions) {
                    throw new RuntimeException('No matching room has enough capacity for ' . $course['section_code'] . ' / ' . $course['subject_code'] . '.');
                }

                $options = array_values(array_filter($timeSlots, static fn($slot) => $slot['hours'] === $durationHours && in_array($slot['day'], $dayGroup, true)));
                $offset = (int)(crc32($course['section_code'] . '|' . $course['subject_code'] . '|' . $sessionNumber) % max(1, count($options)));
                $placed = false;
                for ($step = 0; $step < count($options) && !$placed; $step++) {
                    $slot = $options[($offset + $step) % count($options)];
                    if (getInstructorAvailabilityConflicts($pdo, [
                        'instructor_id' => $instructorId,
                        'day_of_week' => $slot['day'],
                        'start_time' => $slot['start'],
                        'end_time' => $slot['end']
                    ])) {
                        continue;
                    }
                    foreach ($roomOptions as $room) {
                        $candidate = [
                            'section_id' => $sectionId,
                            'subject_id' => $subjectId,
                            'instructor_id' => $instructorId,
                            'room_id' => (int)$room['id'],
                            'time_slot_id' => (int)$slot['id'],
                            'day' => $slot['day'],
                            'start' => $slot['start'],
                            'end' => $slot['end']
                        ];
                        if (mockSeedConflict($candidate, $occupied)) {
                            continue;
                        }
                        $insertSchedule->execute([(int)$year['id'], (int)$semester['id'], $sectionId, $subjectId, $instructorId, (int)$room['id'], (int)$slot['id'], $userId ?: null]);
                        $scheduleId = $isPostgres ? (int)$insertSchedule->fetchColumn() : (int)$pdo->lastInsertId();
                        $historyData = json_encode($candidate + ['status' => 'DRAFT'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        $insertHistory->execute([$scheduleId, 'GENERATED', $userId ?: null, null, $historyData]);
                        $occupied[] = $candidate;
                        $inserted++;
                        $placed = true;
                        break;
                    }
                }
                if (!$placed) {
                    throw new RuntimeException('Could not place ' . $course['section_code'] . ' / ' . $course['subject_code'] . ' without an instructor, room, or section overlap.');
                }
            }
        }

        $pdo->commit();
        $totalCoverage = count(array_unique(array_merge(array_keys($alreadyCovered), array_column($activeSections, 'section_id'))));
        $existingCount += $inserted;
        $coveredSectionCount = $totalCoverage;
        $summary = ['year' => $year['academic_year'], 'semester' => $semester['semester_name'], 'sections' => $totalCoverage, 'courses' => $totalCoverage, 'meetings' => $existingCount, 'rooms' => count($rooms), 'instructors' => count($instructorRows)];
        $message = 'Whole-school mock timetable created as draft meetings.';
        }
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $error = $exception->getMessage();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Whole-school mock timetable</title>
    <link rel="stylesheet" href="../css/admin-theme.css">
</head>
<body>
<main style="max-width:900px;margin:4rem auto;padding:2rem;background:#fff;border-radius:1rem">
    <h1>Whole-school mock timetable</h1>
    <p>Active period: <?= mockSeedEscape($year['academic_year'] ?? '') ?> · <?= mockSeedEscape($semester['semester_name'] ?? '') ?></p>
    <p>Active curriculum courses: <?= count($courses ?? []) ?> · Active sections: <?= count($activeSections ?? []) ?> · Sections with schedule meetings: <?= (int)$coveredSectionCount ?> · Existing schedule meetings: <?= (int)$existingCount ?></p>
    <p>One-hour sessions for years 1–3, two-hour sessions for year 4. Odd-numbered section records meet Monday/Wednesday/Friday; even-numbered section records meet Tuesday/Thursday/Saturday.</p>
    <?php if ($message !== ''): ?><p role="status"><?= mockSeedEscape($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p role="alert"><?= mockSeedEscape($error) ?></p><?php endif; ?>
    <?php if ($summary !== null): ?>
        <ul>
            <li>Sections: <?= (int)$summary['sections'] ?></li>
            <li>Course assignments: <?= (int)$summary['courses'] ?></li>
            <li>Draft class meetings: <?= (int)$summary['meetings'] ?></li>
            <li>Rooms used: <?= (int)$summary['rooms'] ?></li>
            <li>Mock instructors: <?= (int)$summary['instructors'] ?></li>
        </ul>
    <?php elseif ($coveredSectionCount < count($activeSections ?? [])): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= mockSeedEscape($_SESSION['csrf_token']) ?>">
            <button type="submit" class="btn btn-primary">Complete mock draft schedule</button>
        </form>
    <?php else: ?>
        <p>Every active section already has draft meetings for this period. Existing schedule entries will be preserved.</p>
    <?php endif; ?>
</main>
</body>
</html>
