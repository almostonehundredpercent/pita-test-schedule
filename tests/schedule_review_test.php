<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/scheduling-term.php';
require_once __DIR__.'/../admin/schedule_optimizer.php';
require_once __DIR__.'/../admin/schedule_workflow_moves.php';

$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE sections(id,program_id,year_level_id,status);
CREATE TABLE programs(id,status);
CREATE TABLE program_subjects(program_id,subject_id,year_level_id,semester_number);
CREATE TABLE subjects(id,subject_code,subject_name,status);
CREATE TABLE schedules(academic_year_id INTEGER,semester_id INTEGER,subject_id,instructor_id,status);
INSERT INTO subjects VALUES (1,'GE 5','Readings in Philippine History','ACTIVE'),
 (2,'MATH 101','Mathematics','ACTIVE'),(3,'IT 102','Programming','ACTIVE');
INSERT INTO schedules VALUES (1,1,1,7,'PUBLISHED'),(1,1,2,8,'DRAFT'),(1,2,3,8,'PUBLISHED');
INSERT INTO programs VALUES (1,'ACTIVE');
INSERT INTO sections VALUES (1,1,1,'ACTIVE');
INSERT INTO program_subjects VALUES (1,2,1,'1ST');");
$term=['year_id'=>1,'semester_id'=>1,'semester_name'=>'1st'];
$a=facultyReviewSubjects($db,$term,7);
$b=facultyReviewSubjects($db,$term,8);
if (empty($a[1]['assigned']['PUBLISHED']) || empty($b[1]['schedule_only']) || isset($b[1]['assigned'])
    || isset($b[3]) || empty($b[2]['assigned']['DRAFT']) || count(currentTeachingSubjects($db,$term))!==1) {
    throw new Exception('Review subjects leaked across terms, instructors or curriculum.');
}
$cache=['rooms'=>[],'meetings'=>[1=>['academic_year_id'=>1,'semester_id'=>1,'section_id'=>1,
    'subject_id'=>2,'room_id'=>101,'instructor_id'=>8,'status'=>'DRAFT','start_time'=>'07:00','end_time'=>'08:00']]];
$input=['instructors'=>[8=>['department'=>'Math','availability'=>[]]],'demands'=>[]];
$missingHours=workflowMoveOptions($db,1,1,1,[],input:$input,cache:$cache);
if ($missingHours['options'] || $missingHours['class_issue']!=='faculty_hours') throw new Exception('Missing faculty hours');
$input['instructors'][8]['availability'][]=['day_of_week'=>'MONDAY','start_time'=>'07:00','end_time'=>'12:00'];
$missingCurriculum=workflowMoveOptions($db,1,1,1,[],input:$input,cache:$cache);
if ($missingCurriculum['options'] || $missingCurriculum['class_issue']!=='curriculum') throw new Exception('Curriculum mismatch');
echo "Schedule review tests passed\n";
