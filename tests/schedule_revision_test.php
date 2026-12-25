<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/schedule_workflow_persistence.php';

$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE schedules(id,status,section_id,subject_id,instructor_id,room_id,time_slot_id,academic_year_id INTEGER,semester_id INTEGER);
    CREATE TABLE time_slots(id,day_of_week,start_time,end_time);
    INSERT INTO time_slots VALUES (1,'MONDAY','09:00','10:00');
    INSERT INTO schedules VALUES (1,'DRAFT',5,6,7,8,1,1,1),(2,'DRAFT',8,7,6,5,1,1,1),(3,'DRAFT',5,6,7,8,1,1,2)");
$rows = $db->query('SELECT s.*,t.day_of_week,t.start_time,t.end_time FROM schedules s
    JOIN time_slots t ON t.id=s.time_slot_id WHERE semester_id=1 ORDER BY s.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$revision = timetableRevision($rows);
$db->exec('UPDATE schedules SET room_id=10 WHERE semester_id=2');
checkTimetableRevision($db,1,1,$revision);
foreach (['UPDATE schedules SET room_id=11 WHERE id=1', 'DELETE FROM schedules WHERE id=2',
    "UPDATE time_slots SET start_time='09:30'", "UPDATE schedules SET status='PUBLISHED' WHERE id=1"] as $edit) {
    $db->beginTransaction();
    $db->exec($edit);
    try {
        checkTimetableRevision($db,1,1,$revision);
        throw new Exception('Stale timetable accepted after '.$edit);
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(),'timetable changed')) throw $e;
    } finally {
        $db->rollBack();
    }
}
echo "Timetable revision tests passed\n";
