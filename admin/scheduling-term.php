<?php
declare(strict_types=1);

function semesterCodes(string $semesterName): array
{
    $name = str_replace('_', ' ', strtoupper(trim($semesterName)));
    // Keep compact labels such as SEM2 and 1STSEM separate from year digits.
    $name = preg_replace('/\bSEM(?:ESTER)?(?=[123]\b)/', 'SEM ', $name);
    $name = preg_replace('/(1ST|2ND|3RD|FIRST|SECOND|THIRD)(?=SEM)/', '$1 ', $name);
    if (str_contains($name, 'SUMMER')) return ['SUMMER', '3', '3RD', 'THIRD'];
    if (preg_match('/\b(?:1(?:ST)?|FIRST)\b/', $name)) {
        return ['1ST', '1', 'FIRST', '1ST SEMESTER', 'FIRST SEMESTER'];
    }
    if (preg_match('/\b(?:2(?:ND)?|SECOND)\b/', $name)) {
        return ['2ND', '2', 'SECOND', '2ND SEMESTER', 'SECOND SEMESTER'];
    }
    return preg_match('/\b(?:3(?:RD)?|THIRD)\b/', $name) ? ['SUMMER', '3', '3RD', 'THIRD'] : ['__NO_TERM__'];
}


function schoolDate(): string
{
    return (new DateTimeImmutable('now',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
}

function schedulingCalendar(PDO $pdo): array
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite' &&
        !$pdo->query("SELECT 1 FROM sqlite_master WHERE name='scheduling_calendar'")->fetchColumn()) return [];
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite' && !databaseTableProbe($pdo,'scheduling_calendar')->fetchColumn()) return [];
    return $pdo->query("SELECT c.academic_year_id AS year_id,c.semester_id,c.start_date,c.end_date,
        c.curriculum_code,ay.academic_year,ay.status AS year_status,s.semester_name
        FROM scheduling_calendar c JOIN academic_years ay ON ay.id=c.academic_year_id
        JOIN semesters s ON s.id=c.semester_id ORDER BY c.start_date")->fetchAll(PDO::FETCH_ASSOC);
}

function calendarKey(array $term): string
{
    return $term ? $term['year_id'].'-'.$term['semester_id'] : '';
}

// A semester name can be reused across years. Never infer a link from active status.
function semesterYearView(array $calendar, int $semesterId, string $dateKey = ''): array
{
    $links = [];
    $edit = null;
    foreach ($calendar as $row) {
        $links[(int)$row['semester_id']][] = $row;
        if ($dateKey === calendarKey($row) && $row['year_status'] !== 'CLOSED') {
            $edit = $row;
        }
    }
    $years = $links[$semesterId] ?? [];
    if ($dateKey === '' && count($years) === 1 && $years[0]['year_status'] !== 'CLOSED') {
        $edit = $years[0];
    }
    return [$links, $edit];
}

function semesterYearLabel(array $links, int $semesterId): string
{
    return implode(', ', array_column($links[$semesterId] ?? [], 'academic_year')) ?: 'Not assigned';
}

function currentSchedulingTerm(PDO $pdo, ?string $date=null, ?array $calendar=null): array
{
    $date ??= schoolDate();
    $calendar ??= schedulingCalendar($pdo);
    if ($calendar) {
        foreach ($calendar as $term) {
            if ($term['year_status']!=='CLOSED' && $term['start_date'] <= $date && $date <= $term['end_date']) return $term;
        }
        return [];
    }
    return $pdo->query("SELECT ay.id AS year_id,ay.academic_year, sem.id AS semester_id, sem.semester_name
        FROM academic_years ay CROSS JOIN semesters sem
        WHERE ay.status = 'ACTIVE' AND sem.status = 'ACTIVE'
        ORDER BY ay.academic_year DESC, sem.id LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
}

function workingSchedulingTerm(PDO $pdo, ?array $calendar=null): array
{
    $calendar ??= schedulingCalendar($pdo);
    $planning = $_SESSION['planning_term'] ?? '';
    if ($planning !== '') {
        foreach ($calendar as $term) {
            if (calendarKey($term)===$planning && $term['start_date']>schoolDate() && $term['year_status']!=='CLOSED') {
                return $term + ['planning'=>true];
            }
        }
    }
    return currentSchedulingTerm($pdo,null,$calendar);
}

function termCurriculum(PDO $pdo,int $yearId,int $semesterId,string $fallback): string
{
    foreach (schedulingCalendar($pdo) as $term) {
        if (calendarKey($term)==="$yearId-$semesterId") return $term['curriculum_code'];
    }
    return $fallback;
}

function currentTeachingSubjects(PDO $pdo, array $term): array
{
    if (!$term) return [];
    $codes = semesterCodes($term['curriculum_code'] ?? $term['semester_name']);
    $marks = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("SELECT DISTINCT sec.id AS section_id, sub.id, sub.subject_code, sub.subject_name
        FROM sections sec JOIN programs p ON p.id=sec.program_id AND p.status='ACTIVE'
        JOIN program_subjects ps ON ps.program_id = sec.program_id
        AND (ps.year_level_id IS NULL OR ps.year_level_id = sec.year_level_id)
        JOIN subjects sub ON sub.id = ps.subject_id
        WHERE sec.status = 'ACTIVE' AND sub.status = 'ACTIVE'
        AND UPPER(TRIM(ps.semester_number)) IN ($marks) ORDER BY sub.subject_code");
    $stmt->execute($codes);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Include scheduled subjects for review without expanding the generator's curriculum.
function facultyReviewSubjects(PDO $pdo, array $term, int $instructor): array
{
    if (!$term) return [];
    $subjects = array_column(currentTeachingSubjects($pdo,$term),null,'id');
    $query = $pdo->prepare("SELECT DISTINCT sub.id, sub.subject_code, sub.subject_name, s.instructor_id, s.status
        FROM schedules s JOIN subjects sub ON sub.id=s.subject_id
        WHERE s.academic_year_id=? AND s.semester_id=? AND sub.status='ACTIVE'
          AND s.status IN ('DRAFT','APPROVED','PUBLISHED') ORDER BY sub.subject_code");
    $query->execute([$term['year_id'],$term['semester_id']]);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $sid=(int)$row['id'];
        $subjects[$sid] ??= ['id'=>$sid,'subject_code'=>$row['subject_code'],
            'subject_name'=>$row['subject_name'],'schedule_only'=>true];
        if ((int)$row['instructor_id']===$instructor) {
            $subjects[$sid]['assigned'][$row['status']]=true;
        }
    }
    return $subjects;
}
