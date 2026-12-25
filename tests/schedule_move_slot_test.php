<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/schedule_optimizer.php';
require_once __DIR__.'/../admin/schedule_workflow_moves.php';

$pdo = new PDO('sqlite::memory:');
$pdo->exec('CREATE TABLE time_slots (id INTEGER PRIMARY KEY, day_of_week TEXT, start_time TEXT, end_time TEXT, status TEXT)');
$window = ['day_of_week'=>'THURSDAY','start_time'=>'17:23:00','end_time'=>'20:23:00'];
$input = ['slots'=>[$window]];
$key = workflowSlotKey($window);
$pdo->beginTransaction();
$first = workflowResolveSlot($pdo,$input,$key);
if ($first < 1 || workflowResolveSlot($pdo,$input,$key) !== $first) {
    throw new RuntimeException('An existing teaching window must be reused.');
}
$pdo->rollBack();
if ($pdo->query('SELECT COUNT(*) FROM time_slots')->fetchColumn() != 0) {
    throw new RuntimeException('A rejected move must not create a slot.');
}
try {
    workflowResolveSlot($pdo,['slots'=>[]],$key);
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(),'Teaching hours changed')) throw $e;
    echo "Schedule move window tests passed\n";
    return;
}
throw new RuntimeException('A withdrawn time must be rejected.');
