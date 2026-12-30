<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/setup-helpers.php';
require_once __DIR__.'/../admin/schedule-example.php';
$bad=['academic_year'=>'2027-2028','status'=>'ACTIVE','start_date'=>'2026-12-25','end_date'=>'2026-12-26'];
if (nextAcademicYear([$bad])!==['academicYear'=>'2028-2029']) throw new Exception('Invalid dates carried forward');
$prior=['academic_year'=>'2026-2027','status'=>'CLOSED','start_date'=>'2026-08-01','end_date'=>'2027-06-30'];
if (nextAcademicYear([$bad,$prior])['endDate']!=='2029-06-30') throw new Exception('Invalid fallback');
foreach ([false,true] as $late) {
    $result=exampleTimetable($late);
    if (!$result['complete'] || count($result['placements'])!==14) throw new Exception('Incomplete example');
    foreach ($result['placements'] as $i=>$row) {
        if ($late && $row['instructor_id']===3 && scheduleTimeMinutes($row['start_time'])<780) throw new Exception('Lab too early');
        foreach (array_slice($result['placements'],0,$i) as $other) {
            foreach (['section_id','room_id','instructor_id'] as $resource) {
                if ($row[$resource]===$other[$resource] && scheduleIntervalsOverlap($row,$other)) throw new Exception('Resource overlap');
            }
        }
    }
}
echo "Schedule guidance tests passed".PHP_EOL;
