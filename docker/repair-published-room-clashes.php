<?php
declare(strict_types=1);

// One-time, idempotent repair for the two published Lab A collisions found on
// 2026-11-25. Run without --apply to review the proposed changes in logs.
function adminPreparedQuery(PDO $pdo, string $sql): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute();
    return $statement;
}

try {
    require __DIR__ . '/../config/database.php';
    require __DIR__ . '/../admin/schedule_conflict_helper.php';
    require __DIR__ . '/../admin/schedule_optimizer.php';

    $apply = in_array('--apply', $argv ?? [], true);
    $pdo->beginTransaction();
    $pdo->exec('LOCK TABLE schedules IN SHARE ROW EXCLUSIVE MODE');
    $rows = loadAllSchedulesForConflict($pdo);
    $byId = [];
    foreach ($rows as $row) $byId[(int)$row['id']] = $row;
    $targetPairs = [[28, 34], [27, 40]];
    $moveIds = [34, 40];
    $targetRoom = adminPreparedQuery($pdo, "SELECT id, room_code, capacity, room_type, status FROM rooms WHERE room_code = 'NR101' LIMIT 1")
        ->fetch(PDO::FETCH_ASSOC);
    if (!$targetRoom || strtoupper((string)$targetRoom['status']) !== 'AVAILABLE'
        || !str_contains(strtoupper((string)$targetRoom['room_type']), 'LAB')) {
        throw new RuntimeException('NR101 is not an available laboratory.');
    }
    $availabilityStmt = $pdo->prepare('SELECT day_of_week, start_time, end_time, availability FROM room_availability WHERE room_id = ?');
    $availabilityStmt->execute([(int)$targetRoom['id']]);
    $roomAvailability = $availabilityStmt->fetchAll(PDO::FETCH_ASSOC);
    $sectionStmt = $pdo->prepare('SELECT capacity FROM sections WHERE id = ?');
    $changes = [];
    foreach ($targetPairs as [$keepId, $moveId]) {
        $keep = $byId[$keepId] ?? null;
        $move = $byId[$moveId] ?? null;
        if (!$keep || !$move) throw new RuntimeException('An expected published meeting is missing.');
        if (strtoupper((string)$keep['status']) !== 'PUBLISHED'
            || strtoupper((string)$move['status']) !== 'PUBLISHED') {
            throw new RuntimeException('An expected meeting is no longer published.');
        }
        if ((int)$move['room_id'] === (int)$targetRoom['id']) continue;
        if (strtoupper((string)$keep['room_code']) !== 'LAB A'
            || strtoupper((string)$move['room_code']) !== 'LAB A'
            || !in_array('ROOM', getScheduleConflictTypes($keep, $move), true)) {
            throw new RuntimeException('The live collision differs from the reviewed audit.');
        }
        $sectionStmt->execute([(int)$move['section_id']]);
        $requiredCapacity = (int)$sectionStmt->fetchColumn();
        if ((int)$targetRoom['capacity'] < $requiredCapacity) {
            throw new RuntimeException('NR101 is too small for schedule ' . $moveId . '.');
        }
        if (!scheduleAvailabilityAllows($roomAvailability, $move)) {
            throw new RuntimeException('NR101 is unavailable for schedule ' . $moveId . '.');
        }
        $candidate = $move;
        $candidate['room_id'] = (int)$targetRoom['id'];
        $candidate['room_code'] = (string)$targetRoom['room_code'];
        foreach ($byId as $otherId => $other) {
            if ($otherId === $moveId) continue;
            if (getScheduleConflictTypes($candidate, $other)) {
                throw new RuntimeException('NR101 would clash with schedule ' . $otherId . '.');
            }
        }
        $changes[] = ['id' => $moveId, 'old' => $move, 'new' => $candidate];
        $byId[$moveId] = $candidate;
    }
    echo '[schedule-repair] ' . json_encode(['mode' => $apply ? 'apply' : 'preview',
        'moves' => array_map(static fn(array $c): array => [
            'id' => $c['id'], 'section' => $c['old']['section_code'],
            'from' => $c['old']['room_code'], 'to' => $c['new']['room_code'],
            'day' => $c['old']['day_of_week'], 'time' => $c['old']['start_time'],
        ], $changes)], JSON_UNESCAPED_SLASHES) . PHP_EOL;
    if (!$apply) {
        $pdo->rollBack();
        exit(0);
    }
    $update = $pdo->prepare("UPDATE schedules SET room_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND room_id = ? AND status = 'PUBLISHED'");
    $history = $pdo->prepare("INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data) VALUES (?, 'AUTO_CONFLICT_REPAIR', NULL, ?, ?)");
    foreach ($changes as $change) {
        $update->execute([(int)$targetRoom['id'], $change['id'], (int)$change['old']['room_id']]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Concurrent change to schedule ' . $change['id'] . '.');
        $history->execute([$change['id'], json_encode($change['old'], JSON_THROW_ON_ERROR), json_encode($change['new'], JSON_THROW_ON_ERROR)]);
    }
    $published = array_values(array_filter(loadAllSchedulesForConflict($pdo),
        static fn(array $row): bool => strtoupper((string)$row['status']) === 'PUBLISHED'));
    for ($i = 0, $count = count($published); $i < $count; $i++) {
        for ($j = $i + 1; $j < $count; $j++) {
            if (getScheduleConflictTypes($published[$i], $published[$j])) {
                throw new RuntimeException('Published conflict remains after repair.');
            }
        }
    }
    if ($changes) syncScheduleConflicts($pdo);
    $pdo->commit();
    echo '[schedule-repair] committed ' . count($changes) . ' moves; zero published overlaps' . PHP_EOL;
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[schedule-repair] failed: ' . $error->getMessage());
    exit(1);
}
