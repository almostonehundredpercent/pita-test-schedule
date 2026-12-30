<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/schedule_conflict_helper.php';

function cachedAvailabilityExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = new class extends PDO {
    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('Cached availability should avoid per-schedule database reads.');
    }
};
$schedule = [
    'id' => 21,
    'instructor_id' => 7,
    'day_of_week' => 'MONDAY',
    'start_time' => '09:00:00',
    'end_time' => '10:00:00',
];
$availabilityByInstructor = [
    7 => [
            [
                'id' => 1,
                'instructor_id' => 7,
                'day_of_week' => 'MONDAY',
                'start_time' => '09:30:00',
                'end_time' => '10:30:00',
                'availability' => 'UNAVAILABLE',
            ],
            [
                'id' => 2,
                'instructor_id' => 7,
                'day_of_week' => 'MONDAY',
                'start_time' => '09:00:00',
                'end_time' => '11:00:00',
                'availability' => 'AVAILABLE',
            ],
    ],
];

$conflicts = getInstructorAvailabilityConflicts($pdo, $schedule, $availabilityByInstructor);
cachedAvailabilityExpect(count($conflicts) === 1, 'A cached overlapping unavailable period should be returned once.');
cachedAvailabilityExpect($conflicts[0]['mode'] === 'UNAVAILABLE', 'A cached available period that contains the class should not create a conflict.');

$availabilityByInstructor[7] = [[
    'id' => 3,
    'instructor_id' => 7,
    'day_of_week' => 'MONDAY',
    'start_time' => '11:00:00',
    'end_time' => '12:00:00',
    'availability' => 'AVAILABLE',
]];
$conflicts = getInstructorAvailabilityConflicts($pdo, $schedule, $availabilityByInstructor);
cachedAvailabilityExpect(count($conflicts) === 1, 'A cached available period that excludes the class should create one conflict.');
cachedAvailabilityExpect($conflicts[0]['mode'] === 'OUTSIDE_AVAILABLE', 'The outside-window conflict should keep its existing mode.');

foreach ([[], $availabilityByInstructor[7]] as $hours) {
    $outside = getInstructorAvailabilityConflicts($pdo, array_merge($schedule,['day_of_week'=>'WEDNESDAY']), [7=>$hours]);
    cachedAvailabilityExpect(($outside[0]['mode']??null)==='OUTSIDE_AVAILABLE', 'An unsaved weekday must be unavailable.');
}
$split = [
    ['day_of_week'=>'MONDAY','start_time'=>'07:00','end_time'=>'09:30','availability'=>'AVAILABLE'],
    ['day_of_week'=>'MONDAY','start_time'=>'09:30','end_time'=>'18:00','availability'=>'AVAILABLE'],
];
cachedAvailabilityExpect(!getInstructorAvailabilityConflicts($pdo,$schedule,[7=>$split]), 'Adjacent hours should cover the meeting.');

echo "schedule conflict availability cache tests passed\n";
