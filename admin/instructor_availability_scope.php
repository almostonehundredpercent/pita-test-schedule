<?php
declare(strict_types=1);

/**
 * Preserve general availability for existing records. When the selected subject
 * has its own hours this term, those hours replace the general available hours,
 * while instructor-wide unavailable periods still block overlaps.
 */
function instructorAvailabilityForClass(array $records, array $class): array
{
    $subjectId = (int)($class['subject_id'] ?? 0);
    $yearId = (int)($class['academic_year_id'] ?? 0);
    $semesterId = (int)($class['semester_id'] ?? 0);
    $general = [];
    $specific = [];
    $unavailable = [];

    foreach ($records as $record) {
        if ($yearId && isset($record['academic_year_id']) && (int)$record['academic_year_id'] !== $yearId) {
            continue;
        }
        if ($semesterId && isset($record['semester_id']) && (int)$record['semester_id'] !== $semesterId) {
            continue;
        }
        if (strtoupper((string)($record['availability'] ?? 'AVAILABLE')) === 'UNAVAILABLE') {
            $unavailable[] = $record;
        } elseif (empty($record['subject_id'])) {
            $general[] = $record;
        } elseif ($subjectId === (int)$record['subject_id']) {
            $specific[] = $record;
        }
    }

    return [array_merge($specific ?: $general, $unavailable), $specific !== []];
}
