<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/semester-years.php';

$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE academic_years(id INTEGER PRIMARY KEY,academic_year TEXT,status TEXT);
CREATE TABLE semesters(id INTEGER PRIMARY KEY,semester_name TEXT UNIQUE,status TEXT);
INSERT INTO academic_years VALUES(1,'2026-2027','ACTIVE'),(2,'2027-2028','UPCOMING');
INSERT INTO semesters VALUES(1,'1ST SEMESTER','ACTIVE'),(2,'2ND SEMESTER','INACTIVE');");
foreach (['schedules','student_registrations','instructor_availability','faculty_subject_preferences'] as $table) {
    $db->exec("CREATE TABLE $table (academic_year_id INTEGER,semester_id INTEGER)");
}
function verifyTerm(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected semester state');
}
function readTerms(PDO $db): array {
    $map=[];
    foreach (semesterRecords($db) as $row) $map[$row['year_id'].'-'.$row['id']]=$row['status'];
    ksort($map);
    return $map;
}
function rejectTerm(PDO $db,array $form,string $reason): void {
    $before=readTerms($db);
    try {changeSemester($db,$form);}
    catch (RuntimeException $e) {
        verifyTerm(str_contains($e->getMessage(),$reason) && $before===readTerms($db));
        return;
    }
    throw new RuntimeException('Invalid change accepted');
}
verifyTerm(readTerms($db)===['-2'=>'INACTIVE','1-1'=>'ACTIVE']);
$add=['action'=>'save','semester_name'=>'1st Semester','academic_year_id'=>2,'status'=>'INACTIVE'];
rejectTerm($db,['academic_year_id'=>0]+$add,'Choose an academic year');
changeSemester($db,$add);
verifyTerm(readTerms($db)===['-2'=>'INACTIVE','1-1'=>'ACTIVE','2-1'=>'INACTIVE']);
rejectTerm($db,$add,'already exists');
rejectTerm($db,['id'=>1,'original_year'=>1]+$add,'another year');
$previous=beginTermChange($db);
$db->exec("UPDATE academic_years SET status=CASE WHEN id=2 THEN 'ACTIVE' ELSE 'CLOSED' END");
finishYearChange($db,$previous);
verifyTerm(readTerms($db)===['-2'=>'INACTIVE','1-1'=>'INACTIVE','2-1'=>'INACTIVE']);
changeSemester($db,['id'=>1,'original_year'=>2,'status'=>'ACTIVE']+$add);
changeSemester($db,['id'=>2,'original_year'=>0,'semester_name'=>'2ND SEMESTER']+$add);
verifyTerm(readTerms($db)===['1-1'=>'INACTIVE','2-1'=>'ACTIVE','2-2'=>'INACTIVE']);
$db->exec('INSERT INTO schedules VALUES(1,1)');
rejectTerm($db,['action'=>'delete','id'=>1,'original_year'=>1],'in use');
changeSemester($db,['action'=>'delete','id'=>1,'original_year'=>2]);
verifyTerm(readTerms($db)===['1-1'=>'INACTIVE','2-2'=>'INACTIVE']);
echo "Semester year regression tests passed\n";
