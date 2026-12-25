<?php
declare(strict_types=1);

function timetableRevision(array $rows): string
{
    $meetings = [];
    foreach ($rows as $row) {
        $meetings[(int)$row['id']] = [
            $row['status'], (int)$row['section_id'], (int)$row['subject_id'],
            (int)$row['instructor_id'], (int)$row['room_id'],
            $row['day_of_week'], $row['start_time'], $row['end_time']
        ];
    }
    ksort($meetings);
    return hash('sha256', serialize($meetings));
}

// Call inside the workflow transaction after taking the schedules lock.
function checkTimetableRevision(PDO $pdo, int $year, int $semester, string $revision): void
{
    $query = $pdo->prepare('SELECT s.id, s.status, s.section_id, s.subject_id, s.instructor_id,
        s.room_id, t.day_of_week, t.start_time, t.end_time
        FROM schedules s JOIN time_slots t ON t.id=s.time_slot_id
        WHERE s.academic_year_id=? AND s.semester_id=?');
    $query->execute([$year, $semester]);
    if ($revision !== timetableRevision($query->fetchAll(PDO::FETCH_ASSOC))) {
        throw new RuntimeException('The timetable changed. Review the latest classes before trying again. No changes were saved.');
    }
}

/** Save PostgreSQL draft placements and their dependent records in the caller's transaction. */
function insertPostgresWorkflowDraft(PDO $pdo, int $yearId, int $semesterId, int $userId, array $placements): int
{
    if (!$placements) {
        return 0;
    }

    // Assign IDs up front so each snapshot and enrollment can refer to its exact meeting.
    // Ordinality preserves the first meeting chosen for each enrollment.
    $statement = $pdo->prepare(<<<'SQL'
        WITH draft_context AS (
            SELECT CAST(? AS bigint) AS year_id, CAST(? AS bigint) AS semester_id, CAST(? AS bigint) AS user_id
        ), placement_rows AS MATERIALIZED (
            SELECT placement, ordinal,
                   nextval(pg_get_serial_sequence('schedules', 'id')::regclass) AS schedule_id
            FROM jsonb_array_elements(CAST(? AS jsonb)) WITH ORDINALITY AS items(placement, ordinal)
            ORDER BY ordinal
        ), inserted AS (
            INSERT INTO schedules (id, academic_year_id, semester_id, section_id, subject_id,
                                   instructor_id, room_id, time_slot_id, status, created_by)
            SELECT schedule_id, year_id, semester_id, (placement->>'section_id')::bigint,
                   (placement->>'subject_id')::bigint, (placement->>'instructor_id')::bigint,
                   (placement->>'room_id')::bigint, (placement->>'time_slot_id')::bigint, 'DRAFT', user_id
            FROM placement_rows CROSS JOIN draft_context
            ORDER BY ordinal
            RETURNING id
        ), history AS (
            INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data)
            SELECT id, 'GENERATED', user_id, NULL,
                   (placement || jsonb_build_object('id', id, 'status', 'DRAFT'))::text
            FROM placement_rows JOIN inserted ON id = schedule_id CROSS JOIN draft_context
            ORDER BY ordinal
        ), enrollment_links AS MATERIALIZED (
            SELECT (enrollment.enrollment_id)::bigint AS enrollment_id, inserted.id AS schedule_id, ordinal
            FROM placement_rows JOIN inserted ON id = schedule_id
            CROSS JOIN LATERAL jsonb_array_elements_text(
                COALESCE(NULLIF(placement->'enrollment_ids', 'null'::jsonb), '[]'::jsonb)
            ) AS enrollment(enrollment_id)
        ), linked AS (
            INSERT INTO schedule_enrollment_assignments (enrollment_id, schedule_id)
            SELECT enrollment_id, schedule_id FROM enrollment_links ORDER BY ordinal
        ), first_meeting AS (
            SELECT DISTINCT ON (enrollment_id) enrollment_id, schedule_id
            FROM enrollment_links ORDER BY enrollment_id, ordinal
        ), updated_enrollments AS (
            UPDATE student_subject_enrollments AS enrollment
            SET schedule_id = COALESCE(enrollment.schedule_id, first_meeting.schedule_id)
            FROM first_meeting WHERE enrollment.id = first_meeting.enrollment_id
        )
        SELECT COUNT(*) FROM inserted
        SQL);
    $statement->execute([$yearId, $semesterId, $userId, json_encode(array_values($placements), JSON_THROW_ON_ERROR)]);
    return (int)$statement->fetchColumn();
}

/** Update a period and log only meetings that actually changed status. */
function transitionPostgresWorkflowStatus(PDO $pdo, int $yearId, int $semesterId, int $userId, string $from, string $to): int
{
    $statement = $pdo->prepare(<<<'SQL'
        WITH transition AS (
            SELECT CAST(? AS bigint) AS year_id, CAST(? AS bigint) AS semester_id,
                   CAST(? AS bigint) AS actor_id, CAST(? AS text) AS previous_status, CAST(? AS text) AS next_status
        ), changed AS (
            UPDATE schedules AS s
            SET status = t.next_status,
                approved_by = CASE WHEN t.next_status = 'APPROVED' THEN t.actor_id ELSE s.approved_by END,
                approved_at = CASE WHEN t.next_status = 'APPROVED' THEN CURRENT_TIMESTAMP ELSE s.approved_at END,
                published_at = CASE WHEN t.next_status = 'PUBLISHED' THEN CURRENT_TIMESTAMP ELSE s.published_at END
            FROM transition t
            WHERE s.academic_year_id = t.year_id AND s.semester_id = t.semester_id AND s.status = t.previous_status
            RETURNING s.id
        ), history AS (
            INSERT INTO schedule_history (schedule_id, action, changed_by, old_data, new_data)
            SELECT changed.id, t.next_status, t.actor_id,
                   jsonb_build_object('status', t.previous_status)::text,
                   jsonb_build_object('status', t.next_status)::text
            FROM changed CROSS JOIN transition t
            ORDER BY changed.id
        )
        SELECT COUNT(*) FROM changed
        SQL);
    $statement->execute([$yearId, $semesterId, $userId, $from, $to]);
    return (int)$statement->fetchColumn();
}
