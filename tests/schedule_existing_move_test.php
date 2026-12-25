<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/schedule_optimizer.php';
require_once __DIR__ . '/../admin/schedule_workflow_moves.php';

// The move helper must use only the supplied snapshot for this test.
$pdo = new class extends PDO {
    public function __construct() {}
};

$meeting = [
    'id' => 1, 'academic_year_id' => 1, 'semester_id' => 1, 'status' => 'PUBLISHED',
    'section_id' => 3, 'subject_id' => 4, 'room_id' => 5, 'instructor_id' => 2,
    'time_slot_id' => 6, 'day_of_week' => 'MONDAY', 'start_time' => '08:30:00', 'end_time' => '09:30:00',
];
$hours = ['day_of_week' => 'MONDAY', 'start_time' => '07:00:00', 'end_time' => '12:00:00', 'availability' => 'AVAILABLE'];
$input = [
    'instructors' => [2 => ['department' => 'Math', 'availability' => [$hours]]],
    'demands' => [[
        'section_id' => 3, 'subject_id' => 4, 'duration_minutes' => 60, 'required_room_type' => 'CLASSROOM',
        'required_capacity' => 20, 'instructor_ids' => [9],
    ]],
    'rooms' => [5 => ['type' => 'CLASSROOM', 'capacity' => 40, 'availability' => []]],
    'blocked_slots' => [],
];
$cache = [
    'meetings' => [1 => $meeting],
    'rooms' => [5 => ['room_code' => '202', 'room_type' => 'CLASSROOM']],
    'students' => [],
    'placements' => [],
    'slots' => [],
];

$grid = workflowMoveOptions($pdo, 1, 1, 1, ['202' => true], input: $input, cache: $cache,
    destination: ['day' => 'MONDAY', 'period' => 'morning', 'starts' => [510, 555, 690], 'grid' => true]);
$starts = $grid['grid']['202'] ?? [];
if (empty($grid['qualification_missing'])) throw new RuntimeException('Missing qualification must be flagged.');
if ($grid['class_issue'] !== null) throw new RuntimeException('Room and time results must not be treated as class-wide issues.');
if (!array_key_exists(555, $starts) || $starts[555] !== null) {
    throw new RuntimeException('A qualification-list change blocked a valid move with the current instructor.');
}
if (!str_contains($starts[510] ?? '', 'already in') || !str_contains($starts[690] ?? '', 'teaching hours')) {
    throw new RuntimeException('Current placement and teaching-hour restrictions must still apply.');
}

$cache['placements'][] = array_replace($meeting, [
    'id' => 7, 'section_id' => 8, 'subject_id' => 10, 'instructor_id' => 11,
    'start_time' => '10:00:00', 'end_time' => '11:00:00',
]);
$move = workflowMoveOptions($pdo, 1, 1, 1, ['202' => true], targetRoom: 5, input: $input, cache: $cache,
    destination: ['day' => 'MONDAY', 'minute' => 555]);
if ($move['options'] || !str_contains($move['rejections'][0] ?? '', 'booked')) {
    throw new RuntimeException('A booking that overlaps the end of the moved class must be rejected.');
}

$input['demands'][0]['duration_minutes'] = 90;
$move = workflowMoveOptions($pdo, 1, 1, 1, ['202' => true], input: $input, cache: $cache);
if ($move['options'] || !str_contains($move['rejections'][0] ?? '', '60 minutes long, but the curriculum allows 90')) {
    throw new RuntimeException('The explanation must identify both meeting durations.');
}

$input['demands'] = [];
$move = workflowMoveOptions($pdo, 1, 1, 1, ['202' => true], input: $input, cache: $cache);
if ($move['options'] || $move['class_issue'] !== 'curriculum' || !str_contains($move['rejections'][0] ?? '', 'program, year level, and semester')) {
    throw new RuntimeException('A missing curriculum entry must explain what to check.');
}

echo "Existing timetable move tests passed.\n";
