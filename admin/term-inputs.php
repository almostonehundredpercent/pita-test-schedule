<?php
declare(strict_types=1);
function prepareTestTerm(PDO $pdo,array $term): string {
    if (!$pdo->inTransaction() || $term['academic_year']!=='2027-2028' || semesterCodes($term['semester_name'])[0]!=='1ST' || !empty($term['planning'])) throw new RuntimeException('Unexpected test semester.');
    $year=(int)$term['year_id']; $sem=(int)$term['semester_id'];
    $pdo->exec('LOCK TABLE program_subjects, faculty_qualifications, instructor_availability IN SHARE ROW EXCLUSIVE MODE');
    $dates=$pdo->prepare("UPDATE academic_years SET start_date='2027-08-02',end_date='2028-05-31' WHERE id=? AND start_date='2026-12-25' AND end_date='2026-12-26'");
    if (!schedulingCalendar($pdo)) $dates->execute([$year]);
    $hours=$pdo->prepare("INSERT INTO instructor_availability(instructor_id,academic_year_id,semester_id,day_of_week,start_time,end_time,availability)
        SELECT i.id,?,?,d,'08:00','12:00','AVAILABLE' FROM instructors i CROSS JOIN unnest(ARRAY['MONDAY','WEDNESDAY','FRIDAY']) d
        WHERE i.status='ACTIVE' AND i.employee_number='EMP 23'
        AND NOT EXISTS (SELECT 1 FROM instructor_availability a WHERE a.instructor_id=i.id AND
           ((a.academic_year_id=? AND a.semester_id=?) OR (a.academic_year_id IS NULL AND a.semester_id IS NULL AND a.availability='AVAILABLE')))");
    $hours->execute([$year,$sem,$year,$sem]);
    $covered=array_column(currentTeachingSubjects($pdo,$term),null,'section_id');
    $blocks=$pdo->query("SELECT b.id,b.program_id,b.year_level_id,p.program_code,y.year_number FROM sections b JOIN programs p ON p.id=b.program_id JOIN year_levels y ON y.id=b.year_level_id WHERE b.status='ACTIVE' AND p.status='ACTIVE' ORDER BY p.program_code,y.year_number,b.id")->fetchAll(PDO::FETCH_ASSOC);
    $gaps=[];
    foreach ($blocks as $block) if (!isset($covered[$block['id']])) $gaps[$block['program_id'].'-'.$block['year_level_id']]=$block;
    $catalog=$pdo->prepare("SELECT ps.id,s.subject_code FROM program_subjects ps JOIN subjects s ON s.id=ps.subject_id
        WHERE ps.program_id=? AND ps.year_level_id=? AND COALESCE(TRIM(ps.semester_number),'')='' AND s.status='ACTIVE'
        AND s.lecture_hours>0 AND s.laboratory_hours=0 ORDER BY CASE WHEN s.subject_code LIKE 'GE %' OR s.subject_code LIKE 'PATH%' OR s.subject_code LIKE 'NSTP%' THEN 1 ELSE 0 END,s.subject_code");
    $added=0;
    $titles=['BEED'=>'Teaching Internship','BSIT'=>'Industry Practicum','BSEE'=>'Electrical Engineering Design','BSBA'=>'Business Strategy'];
    foreach ($gaps as $block) {
        $p=$block['program_id'];$y=$block['year_level_id'];$program=$block['program_code'];$level=(int)$block['year_number'];
        $catalog->execute([$p,$y]);$entries=$catalog->fetchAll(PDO::FETCH_ASSOC);
        if ($entries) {
            foreach (array_slice($entries,0,2) as $entry) {
                $pdo->prepare("UPDATE program_subjects SET semester_number='1ST' WHERE id=?")->execute([$entry['id']]);$added++;
            }
        } else {
            if (!isset($titles[$program])) throw new RuntimeException("Missing program: ".$program);
            $code=$program.' '.$level.'01T';
            $new=$pdo->prepare("INSERT INTO subjects(subject_code,subject_name,units,lecture_hours,laboratory_hours,room_type,status) VALUES(?,?,2,2,0,'REGULAR','ACTIVE') RETURNING id");
            $new->execute([$code,$titles[$program].' Seminar '.($level>=5?'II':'I').' (Mock)']);
            $pdo->prepare("INSERT INTO program_subjects(program_id,year_level_id,subject_id,semester_number) VALUES (?,?,?,'1ST')")->execute([$p,$y,$new->fetchColumn()]);$added++;
        }
    }
    $pool=$pdo->prepare("SELECT i.id FROM instructors i WHERE i.status='ACTIVE' AND (i.department='Demo Data' OR i.employee_number LIKE 'MOCK-%')
        AND EXISTS (SELECT 1 FROM instructor_availability a WHERE a.instructor_id=i.id AND a.availability='AVAILABLE'
        AND ((a.academic_year_id=? AND a.semester_id=?) OR (a.academic_year_id IS NULL AND a.semester_id IS NULL))) ORDER BY i.id");
    $pool->execute([$year,$sem]);$ids=$pool->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids)<10) throw new RuntimeException('Insufficient mock faculty.');
    $qualified=$pdo->query("SELECT DISTINCT f.subject_id FROM faculty_qualifications f JOIN instructors i ON i.id=f.instructor_id WHERE i.status='ACTIVE'")->fetchAll(PDO::FETCH_COLUMN);
    $n=0;$links=0;
    $assign=$pdo->prepare("INSERT INTO faculty_qualifications(subject_id,instructor_id) VALUES(?,?) ON CONFLICT DO NOTHING");
    foreach (array_count_values(array_column(currentTeachingSubjects($pdo,$term),'id')) as $subject=>$sections) {
        if (in_array($subject,$qualified)) continue;
        for ($j=0;$j<min(4,1+(int)ceil($sections/5));$j++) {
            $assign->execute([$subject,$ids[$n++%count($ids)]]);$links+=$assign->rowCount();
        }
    }
    return "Test inputs: ".$dates->rowCount()." year, ".$hours->rowCount()." hours windows, $added curriculum entries, $links qualifications. ";
}
