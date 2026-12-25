<?php
declare(strict_types=1);

require_once __DIR__.'/scheduling-term.php';

// Only consider the immediately preceding dated term. Without dates,
// prefer the preceding semester, or the last taught term of the previous year.
function reusableHours(PDO $db, array $term, array $calendar): array
{
    if (!$term) return [];
    $source = null;
    if ($calendar) {
        foreach ($calendar as $row) {
            if ($row['end_date'] < $term['start_date'] && (!$source || $row['end_date'] > $source['end_date'])) {
                $source = $row;
            }
        }
    } else {
        $previous = ['2ND'=>'1ST','SUMMER'=>'2ND'][semesterCodes($term['semester_name'])[0]] ?? null;
        if (!$previous && semesterCodes($term['semester_name'])[0]==='1ST') {
            $query=$db->prepare('SELECT a.id AS year_id,a.academic_year,s.id AS semester_id,s.semester_name
                FROM academic_years a JOIN academic_years current_year ON current_year.id=?
                JOIN instructor_availability h ON h.academic_year_id=a.id
                JOIN semesters s ON s.id=h.semester_id
                WHERE a.end_date < current_year.start_date
                  AND a.end_date=(SELECT MAX(end_date) FROM academic_years WHERE end_date<current_year.start_date)
                GROUP BY a.id,a.academic_year,s.id,s.semester_name');
            $query->execute([$term['year_id']]);
            $terms=[];
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $terms[semesterCodes($row['semester_name'])[0]][]=$row;
            }
            $last=$terms['SUMMER'] ?? $terms['2ND'] ?? [];
            if (count($last)!==1) return [];
            $source=$last[0];
        } elseif (!$previous) return [];
        foreach ($db->query('SELECT id AS semester_id,semester_name FROM semesters') as $row) {
            if (semesterCodes($row['semester_name'])[0] !== $previous) continue;
            if ($source) return []; // Ambiguous labels.
            $source = $row + ['year_id'=>$term['year_id'],'academic_year'=>$term['academic_year']];
        }
    }
    if (!$source) return [];
    $query=$db->prepare("SELECT h.instructor_id,i.first_name,i.last_name,h.subject_id,h.day_of_week,
            h.start_time,h.end_time,h.availability
        FROM instructor_availability h JOIN instructors i ON i.id=h.instructor_id
        WHERE i.status='ACTIVE' AND h.academic_year_id=? AND h.semester_id=?
          AND NOT EXISTS (SELECT 1 FROM instructor_availability a WHERE a.instructor_id=h.instructor_id
              AND ((a.academic_year_id=? AND a.semester_id=?) OR
                   (a.academic_year_id IS NULL AND a.semester_id IS NULL AND a.availability='AVAILABLE')))
        ORDER BY i.last_name,i.first_name,h.id");
    $query->execute([$source['year_id'],$source['semester_id'],$term['year_id'],$term['semester_id']]);
    $list=[];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id=(int)$row['instructor_id'];
        $list[$id]['name']=$row['first_name'].' '.$row['last_name'];
        $list[$id]['source']=$source['academic_year'].' · '.$source['semester_name'];
        $list[$id]['hours'][]=$row;
        if ($row['availability']==='AVAILABLE') $list[$id]['available']=true;
    }
    return array_filter($list,static fn($item)=>!empty($item['available']));
}

// Called inside the draft transaction. Failed generation must leave no copies.
function copyDraftHours(PDO $db,array $term,string $snapshot): int
{
    if (!$db->inTransaction()) throw new LogicException('Draft transaction required.');
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql') {
        $db->exec('LOCK TABLE instructor_availability IN SHARE ROW EXCLUSIVE MODE');
    }
    $list=reusableHours($db,$term,schedulingCalendar($db));
    if (!hash_equals(hash('sha256',serialize($list)),$snapshot)) {
        throw new RuntimeException('Faculty hours changed. Refresh the timetable before generating.');
    }
    $insert=$db->prepare('INSERT INTO instructor_availability
        (academic_year_id,semester_id,instructor_id,subject_id,day_of_week,start_time,end_time,availability)
        VALUES (?,?,?,?,?,?,?,?)');
    foreach ($list as $teacher) {
        foreach ($teacher['hours'] as $row) {
            $insert->execute([$term['year_id'],$term['semester_id'],$row['instructor_id'],$row['subject_id'],
                $row['day_of_week'],$row['start_time'],$row['end_time'],$row['availability']]);
        }
    }
    return count($list);
}
