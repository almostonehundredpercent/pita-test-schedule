<?php
declare(strict_types=1);

function schoolYearDatesValid(string $label,string $start,string $end): bool
{
    if (!preg_match('/^(\d{4})-(\d{4})$/D',$label,$m) || (int)$m[2] !== (int)$m[1]+1) return false;
    foreach ([$start,$end] as $date) {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$parts)
            || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) return false;
    }
    return substr($start,0,4)===$m[1] && substr($end,0,4)===$m[2] && $start<$end;
}

function nextAcademicYear(array $years): array
{
    $byStart=[];
    $active=null;
    foreach ($years as $year) {
        $key=(int)$year['academic_year'];
        $byStart[$key]=$year;
        if ($year['status']==='ACTIVE') $active=$key;
    }
    if (!$byStart) return [];
    $n=$active ?? max(array_keys($byStart));
    while (isset($byStart[$n+1])) $n++;
    $next=['academicYear'=>($n+1).'-'.($n+2)];
    for ($k=$n;$k>=min(array_keys($byStart));$k--) {
        $base=$byStart[$k] ?? null;
        if (!$base || !schoolYearDatesValid($base['academic_year'],$base['start_date']??'',$base['end_date']??'')) continue;
        foreach (['start_date'=>'startDate','end_date'=>'endDate'] as $field=>$id) {
            $date=new DateTimeImmutable($base[$field]);
            $targetYear=$n+($field==='start_date'?1:2);
            $first=$date->setDate($targetYear,(int)$date->format('m'),1);
            $next[$id]=$first->format('Y-m-').sprintf('%02d',min((int)$date->format('d'),(int)$first->format('t')));
        }
        break;
    }
    return $next;
}

function linkRegularSemesters(PDO $db,int $year): void
{
    $known=[];
    foreach ($db->query('SELECT id,semester_name FROM semesters ORDER BY id') as $row) {
        $known[semesterCodes($row['semester_name'])[0]][]=(int)$row['id'];
    }
    foreach (['1ST'=>'1st Semester','2ND'=>'2nd Semester'] as $code=>$label) {
        if (count($known[$code] ?? [])>1) throw new RuntimeException('Multiple semesters match '.$label.'. Clear automatic setup and link them manually.');
        $id=$known[$code][0] ?? null;
        if (!$id) {
            $stmt=$db->prepare("INSERT INTO semesters (semester_name,status) VALUES (?,'INACTIVE') RETURNING id");
            $stmt->execute([$label]);
            $id=(int)$stmt->fetchColumn();
        }
        saveYearLink($db,$year,$id);
    }
}

function planBlocks(int $students,int $limit,array $existing,string $prefix): array
{
    if ($limit<1 || $students<1) throw new DomainException('Enter enrollment and the maximum number of students per block.');
    foreach ($existing as $row) {
        if ($row['status']==='ACTIVE') $students-=(int)$row['capacity'];
    }
    if ($students<=0) return [];
    $count=(int)ceil($students/$limit);
    $used=array_map('strtoupper',array_column($existing,'section_name'));
    $plan=[];
    foreach (range('A','Z') as $name) {
        if (in_array($name,$used,true)) continue;
        $size=(int)ceil($students/$count);
        $plan[]=[$name,$prefix.$name,$size];
        $students-=$size;
        if (--$count===0) return $plan;
    }
    throw new DomainException('More blocks are needed than there are unused letters. Check the headcount and class size.');
}
