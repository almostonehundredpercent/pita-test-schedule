<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/semester-years.php';
require_once __DIR__.'/../admin/scheduling-term.php';
require_once __DIR__.'/../admin/setup-helpers.php';
function setupExpect(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$years=[['academic_year'=>'2026-2027','status'=>'ACTIVE','start_date'=>'2026-08-01','end_date'=>'2027-07-31'],
    ['academic_year'=>'2030-2031','status'=>'UPCOMING']];
setupExpect(nextAcademicYear($years)===['academicYear'=>'2027-2028','startDate'=>'2027-08-01','endDate'=>'2028-07-31'],'Fill the next gap');
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE semesters(id INTEGER PRIMARY KEY,semester_name TEXT,status TEXT);
    CREATE TABLE semester_year_links(academic_year_id INT,semester_id INT);
    INSERT INTO semesters VALUES(8,'First Semester','ACTIVE')");
linkRegularSemesters($db,1);
linkRegularSemesters($db,1);
setupExpect((int)$db->query('SELECT COUNT(*) FROM semester_year_links')->fetchColumn()===2,'Duplicate semester links');
setupExpect((int)$db->query("SELECT id FROM semesters WHERE status='ACTIVE'")->fetchColumn()===8,'Current term changed');
$existing=[['section_name'=>'A','capacity'=>30,'status'=>'ACTIVE'],['section_name'=>'C','capacity'=>30,'status'=>'INACTIVE']];
setupExpect(planBlocks(95,35,$existing,'IT-1')===[['B','IT-1B',33],['D','IT-1D',32]],'Balance remaining enrollment without reusing block codes');
setupExpect(planBlocks(30,35,$existing,'IT-1')===[],'Existing enrollment double counted');
echo "Academic setup tests passed".PHP_EOL;
