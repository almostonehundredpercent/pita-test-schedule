<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/schedule_reuse.php';

function checkReuse(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected faculty hour reuse.');
}
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE instructors(id INTEGER, first_name TEXT,last_name TEXT,status TEXT);
    CREATE TABLE semesters(id INTEGER,semester_name TEXT);
    CREATE TABLE academic_years(id INTEGER,academic_year TEXT,start_date TEXT,end_date TEXT);
    CREATE TABLE instructor_availability(id INTEGER PRIMARY KEY,academic_year_id INTEGER,semester_id INTEGER,
        instructor_id INTEGER,subject_id INTEGER,day_of_week TEXT,start_time TEXT,end_time TEXT,availability TEXT);
    INSERT INTO instructors VALUES(1,'A','Test','ACTIVE'),(2,'B','Test','ACTIVE'),(3,'C','Test','INACTIVE');
    INSERT INTO semesters VALUES(1,'1st Semester'),(2,'2nd Semester');
    INSERT INTO academic_years VALUES(1,'2025','2025-01-01','2025-12-31'),(2,'2026','2026-01-01','2026-12-31');
    INSERT INTO instructor_availability VALUES
    (1,1,1,1,NULL,'MONDAY','08:00','16:00','AVAILABLE'),
    (2,1,1,1,3,'MONDAY','09:00','10:00','UNAVAILABLE'),
    (3,1,1,2,NULL,'MONDAY','08:00','12:00','AVAILABLE'),
    (4,1,2,2,NULL,'FRIDAY','09:00','11:00','AVAILABLE'),
    (5,1,1,3,NULL,'MONDAY','08:00','12:00','AVAILABLE')");
$term=['year_id'=>1,'semester_id'=>2,'academic_year'=>'2025','semester_name'=>'2nd Semester'];
$list=reusableHours($db,$term,[]);
checkReuse(array_keys($list)===[1] && count($list[1]['hours'])===2);
$snapshot=hash('sha256',serialize($list));
$db->beginTransaction();
checkReuse(copyDraftHours($db,$term,$snapshot)===1);
checkReuse(!reusableHours($db,$term,[]));
checkReuse((int)$db->query("SELECT COUNT(*) FROM instructor_availability WHERE semester_id=2 AND subject_id=3 AND availability='UNAVAILABLE'")->fetchColumn()===1);
$db->rollBack();
checkReuse(reusableHours($db,$term,[])===$list);
$db->beginTransaction();
$db->exec("UPDATE instructor_availability SET end_time='15:00' WHERE id=1");
try {
    copyDraftHours($db,$term,$snapshot);
    throw new LogicException('Stale snapshot accepted');
} catch (RuntimeException $e) {
    checkReuse(str_contains($e->getMessage(),'changed'));
}
$db->rollBack();
$next=['year_id'=>2,'semester_id'=>1,'academic_year'=>'2026','semester_name'=>'1st Semester'];
checkReuse(array_keys(reusableHours($db,$next,[]))===[2]);
echo "Faculty hour reuse tests passed".PHP_EOL;
