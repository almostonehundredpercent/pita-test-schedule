<?php
declare(strict_types=1);
require_once __DIR__.'/schedule_optimizer_data.php';

function teachingChoices(PDO $pdo, int $year, int $semester): array {
    if (!databaseTableProbe($pdo,'faculty_teaching_assignments')->fetchColumn()) return [];
    $q=$pdo->prepare('SELECT section_id,subject_id,instructor_id FROM faculty_teaching_assignments WHERE academic_year_id=? AND semester_id=?');
    $q->execute([$year,$semester]);
    $result=[];
    foreach ($q as $row) $result[$row['section_id'].':'.$row['subject_id']]=(int)$row['instructor_id'];
    return $result;
}

function applyTeachingChoices(array &$input, array $choices): void {
    foreach ($input['demands'] as &$meeting) {
        $id=$choices[$meeting['block_course']] ?? null;
        if (!$id) continue;
        if (!in_array($id,$meeting['instructor_ids'],true)) {
            throw new RuntimeException($meeting['section_code'].' '.$meeting['subject_code'].' needs a new instructor. Review Faculty Teaching Assignments.');
        }
        $meeting['instructor_ids']=[$id];
    }
}

function recommendFaculty(array $input, array $meetings, array $bookings): array {
    $first=$meetings[0];
    $input['demands']=$meetings;
    $input['existing']=[];
    $load=[];
    foreach ($bookings as $row) {
        // Preview replacing this block's meetings without charging them twice.
        if ($first['section_id']==$row['section_id'] && $first['subject_id']==$row['subject_id']) continue;
        $input['existing'][]=$row;
        $id=(int)$row['instructor_id'];
        $load[$id]=($load[$id]??0)+scheduleTimeMinutes($row['end_time'])-scheduleTimeMinutes($row['start_time']);
    }
    $rank=[];
    foreach ($first['instructor_ids'] as $id) {
        foreach ($meetings as $i=>$meeting) $input['demands'][$i]['instructor_ids']=[$id];
        $fit=optimizeSchedule($input,150);
        $preferred=isset($input['instructors'][$id]['preferences'][$first['subject_id']]);
        $department=in_array($id,$first['preferred_instructor_ids']??[],true);
        $rank[$id]=['fits'=>$fit['complete'],'preferred'=>$preferred,'department'=>$department,'minutes'=>$load[$id]??0];
    }
    uasort($rank,static fn($a,$b)=>[!$a['fits'],!$a['preferred'],!$a['department'],$a['minutes']]
        <=> [!$b['fits'],!$b['preferred'],!$b['department'],$b['minutes']]);
    return $rank;
}