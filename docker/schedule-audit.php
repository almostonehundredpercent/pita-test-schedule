<?php
declare(strict_types=1);

try {
    require __DIR__ . '/../config/database.php';
    function adminPreparedQuery(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->prepare($sql);
        $statement->execute();
        return $statement;
    }
    require __DIR__ . '/../admin/schedule_conflict_helper.php';

    $schedules = array_values(array_filter(
        loadAllSchedulesForConflict($pdo),
        static fn(array $row): bool => strtoupper((string)$row['status']) === 'PUBLISHED'
    ));
    $pairs = [];
    $types = [];
    for ($i = 0, $count = count($schedules); $i < $count; $i++) {
        for ($j = $i + 1; $j < $count; $j++) {
            $reasons = getScheduleConflictTypes($schedules[$i], $schedules[$j]);
            if (!$reasons) continue;
            foreach ($reasons as $reason) $types[$reason] = ($types[$reason] ?? 0) + 1;
            $pairs[] = [
                'ids' => [(int)$schedules[$i]['id'], (int)$schedules[$j]['id']],
                'period' => [(int)$schedules[$i]['academic_year_id'], (int)$schedules[$i]['semester_id']],
                'sections' => [$schedules[$i]['section_code'], $schedules[$j]['section_code']],
                'rooms' => [$schedules[$i]['room_code'], $schedules[$j]['room_code']],
                'instructors' => [(int)$schedules[$i]['instructor_id'], (int)$schedules[$j]['instructor_id']],
                'days' => [$schedules[$i]['day_of_week'], $schedules[$j]['day_of_week']],
                'times' => [[$schedules[$i]['start_time'], $schedules[$i]['end_time']], [$schedules[$j]['start_time'], $schedules[$j]['end_time']]],
                'types' => $reasons,
            ];
        }
    }
    echo '[schedule-audit] ' . json_encode([
        'published' => count($schedules),
        'pair_count' => count($pairs),
        'types' => $types,
        'pairs' => array_slice($pairs, 0, 30),
    ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $error) {
    error_log('[schedule-audit] failed: ' . $error->getMessage());
}
