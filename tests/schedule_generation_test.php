<?php
declare(strict_types=1);

$workflow = file_get_contents(__DIR__ . '/../admin/schedule-workflow.php');
if (!is_string($workflow)) {
    throw new RuntimeException('Unable to read the schedule workflow.');
}

function generationExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$completeGuard = strpos($workflow, 'if (!$result[\'complete\'] && (!$addMissing || !$result[\'placements\'])) {');
$draftDelete = strpos($workflow, "DELETE FROM schedules WHERE academic_year_id = ? AND semester_id = ? AND status = 'DRAFT'");
$optimizerCall = strpos($workflow, 'optimizeSchedule($input, 10000)');
generationExpect($optimizerCall !== false, 'Generation must use the whole-period optimizer.');
generationExpect($completeGuard !== false && $draftDelete !== false && $completeGuard < $draftDelete, 'A prior draft may only be deleted after the optimizer returns a complete plan.');
generationExpect(str_contains($workflow, "VALUES (?, ?, ?, ?, ?, ?, ?, 'DRAFT', ?)") , 'Generated schedule rows must remain drafts.');
generationExpect(str_contains($workflow, 'foreach ($placement[\'enrollment_ids\'] ?? [] as $enrollmentId)'), 'Every recurring meeting must be linked to its student subject enrollments.');
generationExpect(str_contains($workflow, '$pdo->rollBack();'), 'Any insert failure must roll back the period transaction.');
generationExpect(!str_contains($workflow, 'name="instructor['), 'Generation must not require manual per-course instructor assignments.');

echo "schedule generation tests passed\n";
