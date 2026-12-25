<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/schedule_optimizer.php';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function runScheduleOptimizerTests(): void
{
    $candidate = [
        'section_id' => 2,
        'instructor_id' => 8,
        'room_id' => 4,
        'room_type' => 'CLASSROOM',
        'required_room_type' => 'CLASSROOM',
        'room_capacity' => 30,
        'required_capacity' => 25,
        'day_of_week' => 'MONDAY',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'student_ids' => [101],
    ];

    expect(scheduleCandidateFits($candidate, ['placements' => []]), 'A free, correctly sized classroom should fit.');
    $split = [
        ['day_of_week'=>'MONDAY','start_time'=>'09:30','end_time'=>'10:30'],
        ['day_of_week'=>'MONDAY','start_time'=>'08:30','end_time'=>'09:30'],
    ];
    expect(scheduleAvailabilityAllows($split,$candidate,true), 'Adjacent hours should cover a continuous class in either order.');
    $split[1]['end_time']='09:29';
    expect(!scheduleAvailabilityAllows($split,$candidate,true), 'A one-minute gap breaks coverage.');
    $split[1]['end_time']='09:35';
    $split[]=['day_of_week'=>'MONDAY','start_time'=>'09:31','end_time'=>'09:32','availability'=>'UNAVAILABLE'];
    expect(!scheduleAvailabilityAllows($split,$candidate,true), 'A blackout overrides overlapping hours.');
    expect(!scheduleCandidateFits([...$candidate,'day_of_week'=>'SATURDAY'],['section_day_groups'=>[2=>'TTH']]),'Tuesday/Thursday blocks exclude Saturday.');
    expect(scheduleCandidateFits([...$candidate,'day_of_week'=>'TUESDAY'],['section_day_groups'=>[2=>'FLEX']]),'Flexible blocks allow Tuesdays.');
    expect(!scheduleCandidateFits($candidate, ['placements' => [[...$candidate, 'section_id' => 3, 'room_id' => 5]]]), 'An instructor cannot teach overlapping meetings.');
    expect(!scheduleCandidateFits($candidate, ['placements' => [[...$candidate, 'section_id' => 3, 'instructor_id' => 9]]]), 'A room cannot host overlapping meetings.');
    expect(!scheduleCandidateFits($candidate, ['placements' => [[...$candidate, 'room_id' => 5, 'instructor_id' => 9]]]), 'A section cannot attend overlapping meetings.');
    expect(!scheduleCandidateFits([...$candidate, 'room_capacity' => 24], ['placements' => []]), 'A room smaller than the expected enrollment must be rejected.');
    expect(!scheduleCandidateFits([...$candidate, 'required_room_type' => 'LABORATORY'], ['placements' => []]), 'A classroom cannot satisfy a laboratory requirement.');
    expect(!scheduleCandidateFits([...$candidate, 'day_of_week' => 'TUESDAY'], ['placements' => [], 'section_day_groups' => [2 => 'MWF']]), 'A section must stay within its assigned alternating day group.');
    expect(!scheduleCandidateFits([...$candidate, 'start_time' => '09:30:00', 'end_time' => '10:30:00'], [
        'placements' => [],
        'instructor_availability' => [8 => [['day_of_week' => 'MONDAY', 'availability' => 'AVAILABLE', 'start_time' => '09:00:00', 'end_time' => '10:00:00']]],
    ]), 'A meeting must fit fully inside an instructor available window.');
    expect(!scheduleCandidateFits([...$candidate, 'student_ids' => [101, 202]], [
        'placements' => [[...$candidate, 'section_id' => 3, 'room_id' => 5, 'instructor_id' => 9, 'student_ids' => [202]]],
    ]), 'A student cannot attend overlapping meetings in different sections.');
    $repeat = [...$candidate, 'recurrence_key' => 'course:repeat', 'day_of_week' => 'TUESDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'];
    $placedRepeat = [...$repeat, 'time_slot_id' => 99];
    expect(!scheduleCandidateFits([...$repeat, 'day_of_week' => 'TUESDAY'], ['placements' => [$placedRepeat]]), 'A recurring course cannot be assigned twice on the same day.');
    expect(!scheduleCandidateFits([...$repeat, 'day_of_week' => 'THURSDAY', 'start_time' => '14:30:00'], ['placements' => [$placedRepeat]]), 'Weekly recurring meetings must retain the same time.');
    expect(!scheduleCandidateFits([...$repeat, 'day_of_week' => 'THURSDAY', 'room_id' => 9], ['placements' => [$placedRepeat]]), 'Weekly recurring meetings must retain the same room and instructor.');
    expect(scheduleCandidateFits([...$repeat, 'day_of_week' => 'THURSDAY'], ['placements' => [$placedRepeat]]), 'A matching recurring meeting on another day should fit.');

    $recurringResult = optimizeSchedule([
        'demands' => [
            ['demand_id' => 'sample-1', 'recurrence_key' => 'sample-course', 'section_id' => 4, 'section_code' => 'BSIT-4B', 'allowed_days' => ['TUESDAY', 'THURSDAY'], 'duration_minutes' => 90, 'required_capacity' => 20, 'student_ids' => [404], 'instructor_ids' => [8], 'room_ids' => [4]],
            ['demand_id' => 'sample-2', 'recurrence_key' => 'sample-course', 'section_id' => 4, 'section_code' => 'BSIT-4B', 'allowed_days' => ['TUESDAY', 'THURSDAY'], 'duration_minutes' => 90, 'required_capacity' => 20, 'student_ids' => [404], 'instructor_ids' => [8], 'room_ids' => [4]],
        ],
        'instructors' => [8 => ['availability' => []]],
        'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 30, 'availability' => []]],
        'slots' => [
            ['id' => -1, 'day_of_week' => 'TUESDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'],
            ['id' => -2, 'day_of_week' => 'THURSDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'],
        ],
    ]);
    expect($recurringResult['complete'] === true, 'The sample 90-minute Tue/Thu course should schedule completely.');
    expect(count(array_unique(array_column($recurringResult['placements'], 'day_of_week'))) === 2, 'The repeated course should meet on two different weekdays.');
    expect(count(array_unique(array_column($recurringResult['placements'], 'start_time'))) === 1 && $recurringResult['placements'][0]['start_time'] === '17:30:00', 'Both weekly occurrences should share the sample start time.');

    // Picking Tuesday first strands the last occurrence. Reconsider the
    // first choice instead of discarding a valid three-meeting course.
    $repeatDemand = ['recurrence_key'=>'lab','section_id'=>4,'duration_minutes'=>60,
        'required_capacity'=>20,'student_ids'=>[404],'instructor_ids'=>[8],'room_ids'=>[4]];
    $retry = optimizeSchedule([
        'allow_partial'=>true,
        'demands'=>[
            $repeatDemand+['demand_id'=>'a','allowed_days'=>['TUESDAY','WEDNESDAY']],
            $repeatDemand+['demand_id'=>'b','allowed_days'=>['TUESDAY','THURSDAY']],
            $repeatDemand+['demand_id'=>'c','allowed_days'=>['TUESDAY','THURSDAY']],
        ],
        'instructors'=>[8=>['availability'=>[]]],
        'rooms'=>[4=>['type'=>'CLASSROOM','capacity'=>30,'availability'=>[]]],
        'slots'=>array_map(static fn($day,$id)=>['id'=>$id,'day_of_week'=>$day,'start_time'=>'09:00:00','end_time'=>'10:00:00'],
            ['TUESDAY','WEDNESDAY','THURSDAY'],[1,2,3]),
    ]);
    expect($retry['complete'] && count($retry['placements'])===3,'Retry compatible weekday combinations before giving up.');

    $resourceInput = [
        'demands' => [],
        'instructors' => [],
        'rooms' => [],
        'slots' => [],
    ];
    for ($id = 1; $id <= 12; $id++) {
        $resourceInput['instructors'][$id] = ['availability' => []];
        $resourceInput['rooms'][$id] = ['type' => 'CLASSROOM', 'capacity' => 25 + $id, 'availability' => []];
    }
    for ($index = 0; $index < 24; $index++) {
        $startMinutes = (7 * 60) + (30 * $index);
        $endMinutes = $startMinutes + 60;
        $resourceInput['slots'][] = [
            'id' => $index + 1,
            'day_of_week' => 'MONDAY',
            'start_time' => sprintf('%02d:%02d:00', intdiv($startMinutes, 60), $startMinutes % 60),
            'end_time' => sprintf('%02d:%02d:00', intdiv($endMinutes, 60), $endMinutes % 60),
        ];
    }
    $resourceCandidates = scheduleDemandCandidates([
        'demand_id' => 'resource-alternatives', 'section_id' => 1, 'section_code' => 'BSIT-1A',
        'duration_minutes' => 60, 'required_capacity' => 20, 'session_type' => 'CLASS',
    ], $resourceInput);
    expect(count(array_unique(array_column($resourceCandidates, 'room_id'))) === 12, 'Candidate pruning must retain every feasible room for global contention resolution.');
    expect(count(array_unique(array_column($resourceCandidates, 'instructor_id'))) === 12, 'Candidate pruning should rotate instructor choices across time windows.');
    expect(count($resourceCandidates) <= 96, 'Per-demand candidate generation must stay memory-bounded.');

    $result = optimizeSchedule([
        'seed' => 42,
        'demands' => [[
            'demand_id' => 'one',
            'section_id' => 1,
            'section_code' => 'BSIT-1A',
            'session_type' => 'CLASS',
            'duration_minutes' => 60,
            'required_capacity' => 20,
            'student_ids' => [101],
            'instructor_ids' => [8],
            'room_ids' => [4],
        ]],
        'instructors' => [8 => ['availability' => []]],
        'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 30, 'availability' => []]],
        'slots' => [[
            'id' => 1,
            'day_of_week' => 'MONDAY',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]],
    ]);

    expect($result['complete'] === true, 'A feasible whole-school input should produce a complete solution.');
    expect(count($result['placements']) === 1, 'A complete result should include every demand.');
    expect($result['unplaced'] === [], 'A complete result should have no unplaced demands.');

    $packed = optimizeSchedule([
        'seed' => 42,
        'demands' => [
            ['demand_id' => 'packed-a', 'section_id' => 1, 'section_code' => 'BSIT-1A', 'duration_minutes' => 60, 'required_capacity' => 20, 'student_ids' => [101], 'instructor_ids' => [8], 'room_ids' => [4]],
            ['demand_id' => 'packed-b', 'section_id' => 1, 'section_code' => 'BSIT-1A', 'duration_minutes' => 60, 'required_capacity' => 20, 'student_ids' => [101], 'instructor_ids' => [8], 'room_ids' => [4]],
        ],
        'instructors' => [8 => ['availability' => []]],
        'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 30, 'availability' => []]],
        'slots' => [
            ['id' => 2, 'day_of_week' => 'MONDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00'],
            ['id' => 3, 'day_of_week' => 'MONDAY', 'start_time' => '10:00:00', 'end_time' => '11:00:00'],
            ['id' => 4, 'day_of_week' => 'WEDNESDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00'],
        ],
    ]);
    expect($packed['complete'] === true, 'Two feasible meetings should be placed.');
    expect(count(array_unique(array_column($packed['placements'], 'day_of_week'))) === 1, 'Student meetings should be packed onto one campus day when feasible.');
    expect($packed['placements'][0]['day_of_week'] === 'MONDAY' && $packed['placements'][1]['day_of_week'] === 'MONDAY', 'M/W/F meetings should remain inside the section day group.');

    $weekSlots = [];
    foreach (['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY'] as $day) {
        for ($hour = 8; $hour < 14; $hour++) {
            $weekSlots[] = [
                'id' => count($weekSlots) + 1, 'day_of_week' => $day,
                'start_time' => sprintf('%02d:00:00', $hour), 'end_time' => sprintf('%02d:00:00', $hour + 1),
            ];
        }
    }
    $distinctSections = [];
    for ($id = 1; $id <= 12; $id++) {
        $distinctSections[] = [
            'demand_id' => 'balanced-' . $id, 'section_id' => $id,
            'duration_minutes' => 60, 'required_capacity' => 20,
            'student_ids' => [$id], 'instructor_ids' => [8], 'room_ids' => [4],
        ];
    }
    $balanced = optimizeSchedule([
        'demands' => $distinctSections,
        'instructors' => [8 => ['availability' => []]],
        'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 30, 'availability' => []]],
        'slots' => $weekSlots,
    ]);
    expect($balanced['complete'], 'A balanced week should still place every meeting.');
    $dayLoads = scheduleDailyMeetingCounts($balanced['placements']);
    expect(count($dayLoads) === 6 && min($dayLoads) === 2 && max($dayLoads) === 2,
        'Independent classes should spread evenly when all six days have equivalent availability.');

    $impossible = optimizeSchedule([
        'demands' => [['demand_id' => 'two-hour', 'section_id' => 1, 'section_code' => 'BSIT-4A', 'duration_minutes' => 120, 'required_capacity' => 20, 'instructor_ids' => [8], 'room_ids' => [4]]],
        'instructors' => [8 => ['availability' => []]],
        'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 30, 'availability' => []]],
        'slots' => [['id' => 5, 'day_of_week' => 'MONDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00']],
    ]);
    expect($impossible['complete'] === false && count($impossible['unplaced']) === 1, 'An impossible 2-hour demand must be reported as incomplete.');

    echo "schedule optimizer tests passed\n";
}

runScheduleOptimizerTests();
