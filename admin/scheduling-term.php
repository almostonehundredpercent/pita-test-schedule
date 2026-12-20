<?php
declare(strict_types=1);

function semesterCodes(string $semesterName): array
{
    $name = strtoupper(trim($semesterName));
    if (str_contains($name, 'SUMMER')) return ['SUMMER', '3', '3RD', 'THIRD'];
    if (str_contains($name, '1') || str_contains($name, 'FIRST')) {
        return ['1ST', '1', 'FIRST', '1ST SEMESTER', 'FIRST SEMESTER'];
    }
    if (str_contains($name, '2') || str_contains($name, 'SECOND')) {
        return ['2ND', '2', 'SECOND', '2ND SEMESTER', 'SECOND SEMESTER'];
    }
    return preg_match('/SUMMER|3RD|THIRD|^3$/', $name) ? ['SUMMER', '3', '3RD', 'THIRD'] : ['__NO_TERM__'];
}


function currentSchedulingTerm(PDO $pdo): array
{
    return $pdo->query("SELECT ay.id AS year_id, sem.id AS semester_id, sem.semester_name
        FROM academic_years ay CROSS JOIN semesters sem
        WHERE ay.status = 'ACTIVE' AND sem.status = 'ACTIVE'
        ORDER BY ay.academic_year DESC, sem.id LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
}

function currentTeachingSubjects(PDO $pdo, array $term): array
{
    if (!$term) return [];
    $codes = semesterCodes($term['semester_name']);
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
