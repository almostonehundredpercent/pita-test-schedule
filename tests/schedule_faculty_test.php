<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/faculty-assignments.php';

$slot=['id'=>1,'day_of_week'=>'MONDAY','start_time'=>'09:00','end_time'=>'10:00'];
$meeting=['section_id'=>1,'subject_id'=>2,'section_code'=>'B','subject_code'=>'IT','block_course'=>'1:2',
    'demand_id'=>'1:2:CLASS:1','session_type'=>'CLASS','required_room_type'=>'CLASSROOM',
    'required_capacity'=>20,'duration_minutes'=>60,'instructor_ids'=>[1,2,3,4],'preferred_instructor_ids'=>[2]];
$input=['demands'=>[$meeting],'slots'=>[$slot],'rooms'=>[1=>['type'=>'CLASSROOM','capacity'=>25,'availability'=>[]]]];
foreach ([1,2,3,4] as $i) $input['instructors'][$i]=['require_hours'=>true,'availability'=>[$slot],'preferences'=>$i===3?[2=>true]:[]];
$other=['instructor_id'=>4,'room_id'=>2,'section_id'=>5,'subject_id'=>2]+$slot;
set_error_handler(static function (int $level, string $message): void {
    throw new ErrorException($message, 0, $level);
});
$rank=recommendFaculty($input,[$meeting],[$other]);
restore_error_handler();
if (array_keys($rank)!==[3,2,1,4] || $rank[4]['fits'] || $rank[4]['minutes']!==60) throw new Exception(json_encode($rank));
$input['instructors'][3]['availability']=[];
if (recommendFaculty($input,[$meeting],[])[3]['fits']) throw new Exception('Missing hours');
applyTeachingChoices($input,['1:2'=>2]);
if ((optimizeSchedule($input)['placements'][0]['instructor_id']??null)!==2) throw new Exception('Override ignored');
try {
    applyTeachingChoices($input,['1:2'=>7]);
    throw new Exception('Unqualified override accepted');
} catch (RuntimeException $e) {}
echo "Faculty assignment tests passed\n";
