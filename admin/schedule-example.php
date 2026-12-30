<?php
declare(strict_types=1);
require_once __DIR__.'/schedule_optimizer_data.php';

// Synthetic data only. No database connection or publication path.
function exampleTimetable(bool $late): array
{
    $windows=[];
    foreach (['MONDAY','WEDNESDAY','FRIDAY'] as $day) {
        $windows[]=['id'=>-1,'availability'=>'AVAILABLE','day_of_week'=>$day,'start_time'=>'08:00','end_time'=>'16:00'];
    }
    $faculty=[];
    foreach ([1,2,3] as $id) {
        $hours=$windows;
        if ($id===3 && $late) {
            foreach ($hours as $i=>$row) $hours[$i]['start_time']='13:00';
        }
        $faculty[$id]=['availability'=>$hours,'require_hours'=>true,'preferences'=>[$id=>true]];
    }
    $sections=$courses=[];
    foreach (['A','B'] as $i=>$block) {
        $section=['program_id'=>1,'section_id'=>$i+1,'section_code'=>'Demo 1'.$block,
            'year_number'=>1,'capacity'=>30,'meeting_pattern'=>'MWF'];
        $sections[]=$section;
        foreach ([1=>'ENG 101',2=>'MATH 101',3=>'IT 102'] as $id=>$code) {
            $courses[]=$section+['subject_id'=>$id,'subject_code'=>$code,'subject_name'=>$code,
                'lecture_hours'=>$id===3?0:3,'laboratory_hours'=>$id===3?2:0];
        }
    }
    $rooms=[1=>['type'=>'CLASSROOM','capacity'=>35,'availability'=>[]],
        2=>['type'=>'CLASSROOM','capacity'=>35,'availability'=>[]],
        3=>['type'=>'LABORATORY','capacity'=>30,'availability'=>[]]];
    $input=buildScheduleOptimizationInput(compact('sections','courses','rooms')+['instructors'=>$faculty,'block_mode'=>true]);
    foreach ($input['demands'] as $i=>$demand) {
        $input['demands'][$i]['instructor_ids']=$demand['subject_id']===3?[3]:[1,2];
    }
    $input['slots']=buildScheduleTimeSlots($windows,$input['demands']);
    $result=optimizeSchedule($input,1500);
    $order=array_flip(['MONDAY','WEDNESDAY','FRIDAY']);
    usort($result['placements'],static fn($a,$b)=>[$order[$a['day_of_week']],$a['start_time'],$a['section_code']]
        <=>[$order[$b['day_of_week']],$b['start_time'],$b['section_code']]);
    return $result;
}
