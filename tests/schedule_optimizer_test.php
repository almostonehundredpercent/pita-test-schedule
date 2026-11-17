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

    $resourceInput = [
        'demands' => [],
        'instructors' => [],
        'rooms' => [],
        'slots' => [['id' => 1, 'day_of_week' => 'MONDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00']],
    ];
    for ($id = 1; $id <= 12; $id++) {
        $resourceInput['instructors'][$id] = ['availability' => []];
        $resourceInput['rooms'][$id] = ['type' => 'CLASSROOM', 'capacity' => 25 + $id, 'availability' => []];
    }
    $resourceCandidates = scheduleDemandCandidates([
        'demand_id' => 'resource-alternatives', 'section_id' => 1, 'section_code' => 'BSIT-1A',
        'duration_minutes' => 60, 'required_capacity' => 20, 'session_type' => 'CLASS',
    ], $resourceInput);
    expect(count(array_unique(array_column($resourceCandidates, 'room_id'))) === 12, 'Candidate pruning must retain every feasible room for global contention resolution.');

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
