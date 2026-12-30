<?php
declare(strict_types=1);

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
    $base=$byStart[$n];
    $next=['academicYear'=>($n+1).'-'.($n+2)];
    foreach (['start_date'=>'startDate','end_date'=>'endDate'] as $field=>$id) {
        if (empty($base[$field])) continue;
        $date=new DateTimeImmutable($base[$field]);
        $next[$id]=$date->modify('+1 year')->format('Y-m-d');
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
