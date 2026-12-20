<?php
declare(strict_types=1);
require_once __DIR__.'/../admin/schedule_optimizer.php';

// Twenty blocks, ten subjects each. Each teacher has ten one-hour meetings.
$input = [];
foreach (range(1, 10) as $room) $input['rooms'][$room] = ['type'=>'CLASSROOM','capacity'=>40];
foreach (['MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY'] as $day) {
    $hours[] = ['day_of_week'=>$day,'start_time'=>'08:00:00','end_time'=>'16:00:00','availability'=>'AVAILABLE'];
    foreach (range(8,15) as $hour) {
        $input['slots'][] = ['id'=>count($input['slots'] ?? [])+1,'day_of_week'=>$day,
            'start_time'=>sprintf('%02d:00:00',$hour),'end_time'=>sprintf('%02d:00:00',$hour+1)];
    }
}
foreach (range(1,20) as $block) {
    $input['instructors'][$block] = ['availability'=>$hours];
    foreach (range(1,10) as $subject) {
        $input['demands'][] = ['demand_id'=>"$block-$subject",'section_id'=>$block,'cohort_key'=>"B$block",
            'subject_id'=>$subject,'duration_minutes'=>60,'instructor_ids'=>[1+(($block+$subject)%20)],
            'required_room_type'=>'CLASSROOM','required_capacity'=>35,'student_ids'=>[]];
    }
}
$result = optimizeSchedule($input, 10000);
echo json_encode($result['summary']).PHP_EOL;
if (!$result['complete'] || count($result['placements']) !== 200) throw new RuntimeException('Expected 200 meetings.');
$state = ['placements'=>[]];
foreach ($result['placements'] as $meeting) {
    if (!scheduleCandidateFits($meeting,$state)) throw new RuntimeException('Conflicting meeting.');
    $state['placements'][] = $meeting;
}
