<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/schedule_optimizer_data.php';

function adminPreparedQuery(PDO $pdo, string $sql): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute();
    return $statement;
}

function dataExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$built = buildScheduleOptimizationInput([
    'sections' => [
        ['section_id' => 1, 'program_id' => 1, 'section_code' => 'BSIT-1A', 'capacity' => 40, 'year_number' => 1],
        ['section_id' => 2, 'program_id' => 1, 'section_code' => 'BSIT-4B', 'capacity' => 30, 'year_number' => 4],
    ],
    'courses' => [
        ['section_id' => 1, 'program_id' => 1, 'subject_id' => 10, 'subject_code' => 'IT 110', 'subject_name' => 'Computing', 'lecture_hours' => 3, 'laboratory_hours' => 2, 'room_type' => 'REGULAR', 'department' => 'Information Technology'],
        ['section_id' => 2, 'program_id' => 1, 'subject_id' => 20, 'subject_code' => 'IT 410', 'subject_name' => 'Capstone', 'lecture_hours' => 3, 'laboratory_hours' => 0, 'room_type' => 'REGULAR', 'department' => 'Information Technology'],
        ['section_id' => 2, 'program_id' => 1, 'subject_id' => 21, 'subject_code' => 'IT 420', 'subject_name' => 'Systems Administration', 'lecture_hours' => 2, 'laboratory_hours' => 1, 'room_type' => 'REGULAR', 'department' => 'Information Technology'],
    ],
    'registrations' => [
        ['registration_id' => 11, 'student_id' => 101, 'program_id' => 1, 'section_id' => 1, 'enrollment_type' => 'REGULAR', 'status' => 'ACTIVE'],
        ['registration_id' => 12, 'student_id' => 202, 'program_id' => 1, 'section_id' => null, 'enrollment_type' => 'IRREGULAR', 'status' => 'ACTIVE'],
    ],
    'student_enrollments' => [
        ['enrollment_id' => 99, 'registration_id' => 11, 'student_id' => 101, 'program_id' => 1, 'section_id' => 1, 'subject_id' => 10, 'enrollment_type' => 'REGULAR', 'status' => 'ENROLLED'],
        ['enrollment_id' => 100, 'registration_id' => 12, 'student_id' => 202, 'program_id' => 1, 'section_id' => null, 'subject_id' => 20, 'enrollment_type' => 'IRREGULAR', 'status' => 'ENROLLED'],
    ],
]);

dataExpect(count($built['demands']) === 8, 'Curriculum hours should expand into the expected weekly meeting patterns.');
$classDemands = array_values(array_filter($built['demands'], static fn(array $d): bool => $d['section_id'] === 1 && $d['session_type'] === 'CLASS'));
$labDemands = array_values(array_filter($built['demands'], static fn(array $d): bool => $d['section_id'] === 1 && $d['session_type'] === 'LAB'));
dataExpect(count($classDemands) === 3 && count($labDemands) === 2, 'Lecture and laboratory frequency should be generated separately.');
dataExpect($classDemands[0]['duration_minutes'] === 60 && $labDemands[0]['duration_minutes'] === 60, 'First-year sessions should be one hour.');
$irregular = array_values(array_filter($built['demands'], static fn(array $d): bool => $d['subject_id'] === 20));
dataExpect(count($irregular) === 1 && in_array(202, $irregular[0]['student_ids'], true), 'Irregular enrollment should attach to an eligible same-program offering.');
dataExpect(in_array(100, $irregular[0]['enrollment_ids'], true), 'Irregular enrollment ID should follow every generated meeting.');
dataExpect($irregular[0]['duration_minutes'] === 180, 'A three-hour fourth-year capstone should use one three-hour block.');
dataExpect($irregular[0]['required_capacity'] === 1, 'Room capacity should use actual enrolled headcount when known.');
$repeating = array_values(array_filter($built['demands'], static fn(array $d): bool => $d['subject_id'] === 21));
dataExpect(count($repeating) === 2 && $repeating[0]['duration_minutes'] === 90 && $repeating[1]['duration_minutes'] === 90, 'A three-hour fourth-year lecture/lab course should use two 90-minute meetings.');
dataExpect($repeating[0]['session_type'] === 'LAB' && $repeating[0]['required_room_type'] === 'LABORATORY', 'A fourth-year course with lab hours must reserve a laboratory even when the subject room type is left as regular.');
dataExpect($repeating[0]['recurrence_key'] === $repeating[1]['recurrence_key'] && $repeating[0]['allowed_days'] === ['TUESDAY', 'THURSDAY', 'SATURDAY'], 'Fourth-year lab courses should use a repeating T/Th/S pattern.');
dataExpect($irregular[0]['allowed_days'] === ['MONDAY', 'WEDNESDAY', 'FRIDAY'], 'Fourth-year lecture-only courses should use the M/W/F pattern shown by the capstone.');
$sampleLabPlan = optimizeSchedule([
    'demands' => $repeating,
    'instructors' => [7 => ['availability' => []]],
    'rooms' => [4 => ['type' => 'LABORATORY', 'capacity' => 40, 'availability' => []]],
    'slots' => [
        ['id' => 1, 'day_of_week' => 'TUESDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'],
        ['id' => 2, 'day_of_week' => 'THURSDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'],
        ['id' => 3, 'day_of_week' => 'SATURDAY', 'start_time' => '17:30:00', 'end_time' => '19:00:00'],
    ],
]);
dataExpect($sampleLabPlan['complete'] && array_values(array_unique(array_column($sampleLabPlan['placements'], 'day_of_week'))) === ['TUESDAY', 'THURSDAY'], 'The provided 90-minute lab-course example should resolve to Tuesday/Thursday when all sample windows are available.');
dataExpect($built['preflight_errors'] === [], 'Feasible registrations should not produce preflight blockers.');

$uncovered = buildScheduleOptimizationInput([
    'sections' => [['section_id' => 9, 'program_id' => 3, 'section_code' => 'BSHM-1A', 'capacity' => 35, 'year_number' => 1]],
    'courses' => [],
]);
dataExpect(count($uncovered['preflight_errors']) === 1 && str_contains($uncovered['preflight_errors'][0], 'BSHM-1A'), 'The generator must identify an active section with no mapped curriculum instead of silently skipping it.');

$candidateInput = [
    'demands' => [[
        'demand_id' => 'linked', 'section_id' => 1, 'section_code' => 'BSIT-1A', 'subject_id' => 10,
        'duration_minutes' => 60, 'required_capacity' => 1, 'student_ids' => [101], 'enrollment_ids' => [99],
        'instructor_ids' => [7], 'room_ids' => [4],
    ]],
    'instructors' => [7 => ['availability' => []]],
    'rooms' => [4 => ['type' => 'CLASSROOM', 'capacity' => 10, 'availability' => []]],
    'slots' => [['id' => 1, 'day_of_week' => 'MONDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00']],
];
$candidateResult = optimizeSchedule($candidateInput);
dataExpect($candidateResult['complete'] && $candidateResult['placements'][0]['enrollment_ids'] === [99], 'The optimizer must retain enrollment IDs for every persisted meeting link.');

$pdo = new PDO('sqlite::memory:');
$ddl = [
    'CREATE TABLE faculty_qualifications (instructor_id INTEGER,subject_id INTEGER)',
    'CREATE TABLE faculty_subject_preferences (academic_year_id INTEGER,semester_id INTEGER,instructor_id INTEGER,subject_id INTEGER)',
    'CREATE TABLE semesters (id INTEGER, semester_name TEXT)',
    'CREATE TABLE sections (id INTEGER, program_id INTEGER, year_level_id INTEGER, section_code TEXT, capacity INTEGER, status TEXT, meeting_pattern TEXT)',
    'CREATE TABLE year_levels (id INTEGER, year_number INTEGER)',
    'CREATE TABLE programs (id INTEGER, department TEXT,status TEXT)',
    'CREATE TABLE program_subjects (program_id INTEGER, subject_id INTEGER, year_level_id INTEGER, semester_number TEXT)',
    'CREATE TABLE subjects (id INTEGER, subject_code TEXT, subject_name TEXT, lecture_hours REAL, laboratory_hours REAL, room_type TEXT, status TEXT)',
    'CREATE TABLE student_registrations (id INTEGER, student_id INTEGER, academic_year_id INTEGER, semester_id INTEGER, program_id INTEGER, year_level_id INTEGER, section_id INTEGER, enrollment_type TEXT, status TEXT)',
    'CREATE TABLE students (id INTEGER, status TEXT)',
    'CREATE TABLE student_subject_enrollments (id INTEGER, registration_id INTEGER, subject_id INTEGER, enrollment_status TEXT)',
    'CREATE TABLE instructors (id INTEGER, department TEXT, status TEXT)',
    'CREATE TABLE instructor_availability (academic_year_id INTEGER, semester_id INTEGER, subject_id INTEGER, instructor_id INTEGER, day_of_week TEXT, start_time TEXT, end_time TEXT, availability TEXT)',
    'CREATE TABLE rooms (id INTEGER, room_code TEXT, room_type TEXT, capacity INTEGER, status TEXT)',
    'CREATE TABLE room_availability (room_id INTEGER, day_of_week TEXT, start_time TEXT, end_time TEXT, availability TEXT)',
    'CREATE TABLE time_slots (id INTEGER, day_of_week TEXT, start_time TEXT, end_time TEXT, status TEXT)',
];
foreach ($ddl as $statement) {
    $pdo->exec($statement);
}
$pdo->exec("INSERT INTO semesters VALUES (1, '1ST SEMESTER')");
$pdo->exec("INSERT INTO sections VALUES (1, 1, 1, 'BSIT-1A', 40, 'ACTIVE','MWF')");
$pdo->exec('INSERT INTO year_levels VALUES (1, 1)');
$pdo->exec("INSERT INTO programs VALUES (1, 'Information Technology','ACTIVE')");
$pdo->exec("INSERT INTO program_subjects VALUES (1, 10, 1, '1ST')");
$pdo->exec("INSERT INTO subjects VALUES (10, 'IT 110', 'Computing', 1, 0, 'REGULAR', 'ACTIVE')");
$pdo->exec("INSERT INTO students VALUES (101, 'ACTIVE')");
$pdo->exec("INSERT INTO student_registrations VALUES (11, 101, 1, 1, 1, 1, 1, 'REGULAR', 'ACTIVE')");
$pdo->exec("INSERT INTO student_subject_enrollments VALUES (99, 11, 10, 'ENROLLED')");
$pdo->exec("INSERT INTO instructors VALUES (7, 'Information Technology', 'ACTIVE')");
$pdo->exec("INSERT INTO instructor_availability VALUES (NULL, NULL, NULL, 7, 'MONDAY', '08:00:00', '12:00:00', 'AVAILABLE')");
$pdo->exec("INSERT INTO rooms VALUES (4, '201', 'CLASSROOM', 40, 'AVAILABLE'), (5, 'AVR', 'CLASSROOM', 80, 'AVAILABLE'), (6, 'LIBRARY', 'LIBRARY', 40, 'AVAILABLE')");
$pdo->exec("INSERT INTO room_availability VALUES (4, 'MONDAY', '08:00:00', '12:00:00', 'AVAILABLE')");
$pdo->exec("INSERT INTO time_slots VALUES (1, 'MONDAY', '09:00:00', '10:00:00', 'AVAILABLE')");
$pdo->exec("INSERT INTO time_slots VALUES (2, 'TUESDAY', '09:00:00', '10:00:00', 'AVAILABLE')");
$pdo->exec("INSERT INTO time_slots VALUES (3, 'TUESDAY', '10:00:00', '11:00:00', 'AVAILABLE')");
$pdo->exec('DELETE FROM time_slots');
$pdo->exec('INSERT INTO faculty_subject_preferences VALUES (1,1,7,10),(1,2,7,20)');
$noQualifications = loadScheduleOptimizationInput($pdo,1,1);
dataExpect($noQualifications['demands'][0]['instructor_ids'] === [],'Preferences alone never grant eligibility.');
$pdo->exec('INSERT INTO faculty_qualifications VALUES (7,10)');
$loaded = loadScheduleOptimizationInput($pdo, 1, 1);
dataExpect($loaded['instructors'][7]['preferences'] === [10=>true], 'Preferences are term-specific.');
dataExpect(count($loaded['demands']) === 1 && $loaded['demands'][0]['duration_minutes'] === 60, 'The PDO loader should expand the selected period curriculum into normalized demands.');
dataExpect($loaded['demands'][0]['required_capacity'] === 40 && !$loaded['demands'][0]['student_ids'], 'Use block headcount even when one individual enrollment exists.');
dataExpect($loaded['demands'][0]['preferred_instructor_ids'] === [7], 'The PDO loader should prefer an instructor from the course department.');
dataExpect(array_keys($loaded['rooms']) === [4], 'The AVR and library must stay out of class scheduling even if marked available.');
dataExpect(count($loaded['instructors'][7]['availability']) === 1 && count($loaded['rooms'][4]['availability']) === 1, 'Instructor and room availability windows should be loaded for the solver.');
dataExpect((bool)array_filter($loaded['slots'], static fn(array $slot): bool => $slot['start_time'] === '09:30:00' && $slot['end_time'] === '10:30:00'), 'The loader should offer half-hour-offset starts inside continuous institution windows.');
dataExpect($loaded['preflight_errors'] === [], 'A fully mapped fixture should pass loader preflight.');
$pdo->exec("UPDATE room_availability SET start_time='08:15:00', end_time='09:15:00'");
$tightRoom = optimizeSchedule(loadScheduleOptimizationInput($pdo,1,1));
dataExpect($tightRoom['complete'], 'Fit the only hour available in a room opening at 08:15.');
$pdo->exec("UPDATE room_availability SET start_time='08:00:00', end_time='12:00:00'");
$pdo->exec("INSERT INTO time_slots VALUES (4,'MONDAY','08:00:00','10:47:00','UNAVAILABLE')");
$reopen = loadScheduleOptimizationInput($pdo,1,1);
dataExpect(in_array('10:47:00',array_column($reopen['slots'],'start_time'),true),'Offer a start immediately after a closure.');
$pdo->exec('DELETE FROM time_slots');

$variableSlots = buildScheduleTimeSlots([
    ['id' => 1, 'day_of_week' => 'TUESDAY', 'start_time' => '16:00:00', 'end_time' => '17:00:00', 'status' => 'AVAILABLE'],
    ['id' => 2, 'day_of_week' => 'TUESDAY', 'start_time' => '17:00:00', 'end_time' => '18:00:00', 'status' => 'AVAILABLE'],
    ['id' => 3, 'day_of_week' => 'TUESDAY', 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'status' => 'AVAILABLE'],
    ['id' => 4, 'day_of_week' => 'MONDAY', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'status' => 'AVAILABLE'],
    ['id' => 5, 'day_of_week' => 'MONDAY', 'start_time' => '10:00:00', 'end_time' => '11:00:00', 'status' => 'AVAILABLE'],
    ['id' => 6, 'day_of_week' => 'MONDAY', 'start_time' => '11:00:00', 'end_time' => '12:00:00', 'status' => 'AVAILABLE'],
], [['duration_minutes' => 90], ['duration_minutes' => 180]]);
dataExpect((bool)array_filter($variableSlots, static fn(array $slot): bool => $slot['day_of_week'] === 'TUESDAY' && $slot['start_time'] === '17:30:00' && $slot['end_time'] === '19:00:00'), 'A 90-minute meeting should support the sample 5:30–7:00 PM block.');
dataExpect((bool)array_filter($variableSlots, static fn(array $slot): bool => $slot['day_of_week'] === 'MONDAY' && $slot['start_time'] === '09:00:00' && $slot['end_time'] === '12:00:00'), 'A three-hour weekly course should support the sample Monday capstone block.');

$term = ['semester_name' => '1st Semester'];
dataExpect(count(currentTeachingSubjects($pdo, $term)) === 1, 'Show the current offering.');
dataExpect(!currentTeachingSubjects($pdo, ['semester_name' => 'Second Semester']), 'Hide first-term classes in second term.');
$loaded['slots'] = [['id'=>1, 'day_of_week'=>'MONDAY','start_time'=>'08:00:00','end_time'=>'09:00:00']];
$demand = $loaded['demands'][0];
$demand['duration_minutes'] = 60;
$demand['required_room_type'] = $loaded['rooms'][4]['type'];
$demand['required_capacity'] = 1;
$demand['section_code'] = 'A';
$demand['instructor_ids'][] = 8;
$loaded['instructors'][8] = $loaded['instructors'][7];
$loaded['instructors'][7]['preferences'] = [];
$options = scheduleDemandCandidates($demand, $loaded);
dataExpect(($options[0]['instructor_id'] ?? 0) === 8, 'Prefer recorded subject hours over department alone.');
$loaded['slots'][0]['day_of_week'] = 'TUESDAY';
dataExpect(!scheduleDemandCandidates($demand, $loaded), 'Never assign a faculty member outside their weekly hours.');
$pdo->exec("UPDATE subjects SET lecture_hours=3,laboratory_hours=2");
$pdo->exec("UPDATE rooms SET capacity=45 WHERE id=4");
$pdo->exec("INSERT INTO rooms (id,room_code,room_type,capacity,status) VALUES (99,'IT LAB','LABORATORY',45,'AVAILABLE')");
foreach (['MONDAY','WEDNESDAY','FRIDAY'] as $day) {
    $pdo->exec("INSERT INTO instructor_availability VALUES (1,1,NULL,7,'$day','08:00:00','12:00:00','AVAILABLE')");
}
$plan = optimizeSchedule(loadScheduleOptimizationInput($pdo,1,1));
dataExpect($plan['complete'] && count($plan['placements'])===4,'Place three lectures and one lab without predefined slots.');
$lectures=array_filter($plan['placements'],static fn($item)=>$item['session_type']==='CLASS');
dataExpect(count(array_unique(array_column($lectures,'day_of_week')))===3,'Spread lectures across the MWF block.');
dataExpect(array_sum(array_column($plan['placements'],'duration_minutes'))===300,'Preserve all five weekly contact hours.');
$pdo->exec("UPDATE rooms SET capacity=39 WHERE id=99");
dataExpect(!optimizeSchedule(loadScheduleOptimizationInput($pdo,1,1))['complete'],'Reject undersized laboratory.');
dataExpect(scheduleSectionDays(['section_code'=>'BSIT-1A']) === null, 'Block letters must never dictate meeting days.');
dataExpect(scheduleSectionDays(['section_code'=>'BSIT-1A','meeting_pattern'=>'TTH']) === ['TUESDAY','THURSDAY'], 'TTh explicitly excludes Saturday.');
dataExpect(scheduleSectionDays(['section_code'=>'BSIT-1B','meeting_pattern'=>'MWF']) === ['MONDAY','WEDNESDAY','FRIDAY'], 'Honor the selected pattern even for B blocks.');
$pdo->exec('DELETE FROM faculty_qualifications');
$pdo->exec("UPDATE rooms SET capacity=45 WHERE id=99");
$withoutTeacher = optimizeSchedule(loadScheduleOptimizationInput($pdo,1,1));
dataExpect(!$withoutTeacher['complete'] && str_contains($withoutTeacher['unplaced'][0]['reason'],'qualified'), 'Block generation after qualification removal.');
$defaults = ['day_of_week'=>'MONDAY','start_time'=>'07:00:00','end_time'=>'17:00:00','availability'=>'AVAILABLE'];
$termHours = ['academic_year_id'=>1,'semester_id'=>2,'day_of_week'=>'TUESDAY','start_time'=>'08:15:00','end_time'=>'09:15:00','availability'=>'AVAILABLE'];
[$effective] = instructorAvailabilityForClass([$defaults,$termHours],['academic_year_id'=>1,'semester_id'=>2]);
dataExpect($effective === [$termHours], 'Term hours replace global defaults across the entire week.');
[$earlier] = instructorAvailabilityForClass([$defaults,$termHours],['academic_year_id'=>1,'semester_id'=>1]);
dataExpect($earlier === [$defaults], 'Other terms retain their defaults.');
$offset = buildScheduleTimeSlots([['id'=>1]+$defaults,['id'=>2,'day_of_week'=>'MONDAY']+$termHours],[['duration_minutes'=>60]]);
dataExpect(in_array('08:15:00',array_column($offset,'start_time')), 'Keep overlapping faculty start times.');
$pdo->exec("UPDATE programs SET status='INACTIVE'");
dataExpect(!currentTeachingSubjects($pdo,$term), 'Inactive programs cannot supply preferred subjects.');
$inactive = loadScheduleOptimizationInput($pdo,1,1);
dataExpect(!$inactive['demands'] && !$inactive['preflight_errors'], 'Inactive programs neither generate nor block classes.');
echo "schedule optimizer data tests passed\n";
