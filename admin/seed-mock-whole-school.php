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
    $existing = $pdo->prepare('SELECT COUNT(*) FROM schedules WHERE academic_year_id = ? AND semester_id = ?');
    $existing->execute([(int)$year['id'], (int)$semester['id']]);
    $existingCount = (int)$existing->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string)($_POST['csrf_token'] ?? '');
        if ($token === '' || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
            throw new RuntimeException('Your session expired. Refresh and try again.');
        }
        if ($existingCount > 0) {
            throw new RuntimeException('This active term already has schedule records. The mock seeder will not replace them.');
        }
        if (!$courses) {
            throw new RuntimeException('No active first-semester curriculum courses were found for active sections.');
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
        $occupied = [];
        $inserted = 0;
        $sectionPatterns = ['TUESDAY' => ['TUESDAY', 'THURSDAY', 'SATURDAY'], 'MONDAY' => ['MONDAY', 'WEDNESDAY', 'FRIDAY']];

        foreach ($courses as $course) {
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
        $summary = ['year' => $year['academic_year'], 'semester' => $semester['semester_name'], 'sections' => count(array_unique(array_column($courses, 'section_id'))), 'courses' => count($courses), 'meetings' => $inserted, 'rooms' => count($rooms), 'instructors' => count($instructorRows)];
        $existingCount = $inserted;
        $message = 'Whole-school mock timetable created as draft meetings.';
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
    <p>Active curriculum courses: <?= count($courses ?? []) ?> · Existing schedule meetings in this period: <?= (int)$existingCount ?></p>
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
    <?php elseif ($existingCount === 0): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= mockSeedEscape($_SESSION['csrf_token']) ?>">
            <button type="submit" class="btn btn-primary">Create mock draft schedule</button>
        </form>
    <?php else: ?>
        <p>Records already exist for this period, so the seeder is locked to prevent replacing them.</p>
    <?php endif; ?>
</main>
</body>
</html>
