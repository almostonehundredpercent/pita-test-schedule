<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/scheduling-term.php';

function calendarCheck(bool $pass, string $message): void {
    if (!$pass) throw new RuntimeException($message);
}
calendarCheck(semesterCodes('2nd Semester 2020-2021')[0]==='2ND','Ignore year digits in second semester');
calendarCheck(semesterCodes('AY 2026-2027 Third Semester')[0]==='SUMMER','Third semester with year');
calendarCheck(semesterCodes('AY 2026-2027')[0]==='__NO_TERM__','No semester inferred from year alone');
calendarCheck(semesterCodes('SEM2')[0]==='2ND' && semesterCodes('1STSEM')[0]==='1ST','Compact semester names');
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE academic_years(id INTEGER,academic_year TEXT,status TEXT);
CREATE TABLE semesters(id INTEGER,semester_name TEXT,status TEXT);
CREATE TABLE scheduling_calendar(academic_year_id INTEGER,semester_id INTEGER,curriculum_code TEXT,start_date TEXT,end_date TEXT);
INSERT INTO academic_years VALUES (1,'2026-2027','ACTIVE'),(2,'2027-2028','UPCOMING');
INSERT INTO semesters VALUES (1,'Autumn','ACTIVE'),(2,'Spring','INACTIVE');");
calendarCheck(calendarKey(currentSchedulingTerm($db,'2026-09-01'))==='1-1','Manual fallback before calendar setup');
$db->exec("INSERT INTO scheduling_calendar VALUES (1,1,'1ST','2026-08-01','2026-12-20'),
(1,2,'2ND','2027-01-04','2027-05-31'),(2,1,'1ST','2027-08-01','2027-12-20')");
foreach (['2026-07-31'=>'','2026-08-01'=>'1-1','2026-12-20'=>'1-1','2026-12-21'=>'',
    '2027-01-04'=>'1-2','2027-05-31'=>'1-2','2027-06-01'=>'','2027-08-01'=>'2-1'] as $date=>$expected) {
    calendarCheck(calendarKey(currentSchedulingTerm($db,$date))===$expected,'Wrong calendar term on '.$date);
}
calendarCheck(termCurriculum($db,1,2,'Spring')==='2ND','Curriculum must not depend on semester name');
$db->exec("UPDATE academic_years SET status='CLOSED' WHERE id=1");
calendarCheck(currentSchedulingTerm($db,'2026-08-15')===[],'Closed year cannot be current');
$db->exec("UPDATE scheduling_calendar SET start_date='2999-01-01',end_date='2999-05-01' WHERE academic_year_id=2");
$_SESSION['planning_term']='2-1';
calendarCheck(!empty(workingSchedulingTerm($db)['planning']),'Future planning must be scoped to the working session');
calendarCheck(currentSchedulingTerm($db)===[],'Planning cannot change the current term');
unset($_SESSION['planning_term']);
calendarCheck(workingSchedulingTerm($db)===[],'Leaving planning mode restores the calendar');
echo "Semester calendar tests passed\n";
