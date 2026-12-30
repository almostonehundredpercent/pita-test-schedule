<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/schedule_optimizer_data.php';
$lecture=['section_id'=>1,'subject_id'=>2,'section_code'=>'A','subject_code'=>'QA',
          'required_room_type'=>'CLASSROOM','duration_minutes'=>60];
$lab=array_replace($lecture,['required_room_type'=>'LABORATORY','duration_minutes'=>120]);
$row=['section_id'=>1,'subject_id'=>2,'status'=>'DRAFT','room_type'=>'CLASSROOM',
      'start_time'=>'08:00','end_time'=>'09:00'];
$practical=array_replace($row,['room_type'=>'COMPUTER LAB','end_time'=>'10:00','status'=>'PUBLISHED']);
$demands=[$lecture,$lecture,$lab];
foreach ([
    [[$row,$practical],1],
    [[$row,$row,$practical],0],
    [[$row,$row,$row],1],
    [[$row,$row,array_replace($practical,['end_time'=>'09:00'])],1],
    [[$row,$practical,array_replace($row,['section_id'=>2])],1],
] as [$rows,$expected]) {
    if (count(missingTimetableMeetings($rows,$demands))!==$expected) throw new RuntimeException('Incorrect missing meeting count');
}
echo "Meeting coverage checks passed".PHP_EOL;
