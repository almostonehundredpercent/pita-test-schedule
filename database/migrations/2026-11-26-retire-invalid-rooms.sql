-- Retire four invalid room codes while preserving meeting times and enrollment links.
BEGIN;
LOCK TABLE public.schedules IN SHARE ROW EXCLUSIVE MODE;
LOCK TABLE public.rooms, public.room_availability IN SHARE ROW EXCLUSIVE MODE;

DO $retire$
DECLARE
    meeting record;
    replacement bigint;
    moved integer := 0;
    removed integer;
    remaining integer;
BEGIN
    FOR meeting IN
        SELECT s.id, s.room_id, s.academic_year_id, s.semester_id, s.status,
               ts.day_of_week, ts.start_time, ts.end_time,
               GREATEST(COALESCE(sec.capacity, 0), COALESCE(source.capacity, 0)) AS capacity,
               (UPPER(source.room_type) LIKE '%LAB%' OR UPPER(sub.room_type) LIKE '%LAB%') AS needs_lab
        FROM public.schedules s
        JOIN public.rooms source ON source.id = s.room_id
        JOIN public.time_slots ts ON ts.id = s.time_slot_id
        JOIN public.sections sec ON sec.id = s.section_id
        JOIN public.subjects sub ON sub.id = s.subject_id
        WHERE UPPER(BTRIM(source.room_code)) ~ '^R?10[2-5]$'
        ORDER BY CASE WHEN s.status = 'REJECTED' THEN 1 ELSE 0 END,
                 GREATEST(COALESCE(sec.capacity, 0), COALESCE(source.capacity, 0)) DESC, s.id
    LOOP
        SELECT room.id INTO replacement
        FROM public.rooms room
        WHERE room.status = 'AVAILABLE' AND room.capacity >= meeting.capacity
          AND (
              (meeting.needs_lab AND room.room_type = 'LABORATORY'
               AND room.room_code IN ('LAB A', 'NR101', 'CHEM LAB', 'PHYSICS LAB'))
              OR
              (NOT meeting.needs_lab AND room.room_type = 'CLASSROOM'
               AND room.room_code IN ('101', '201', '202', '203', '204', '205', '501', '502', '503', '504', '505', '506'))
          )
          AND NOT EXISTS (
              SELECT 1 FROM public.room_availability a
              WHERE a.room_id = room.id AND UPPER(a.day_of_week) = UPPER(meeting.day_of_week)
                AND UPPER(a.availability) = 'UNAVAILABLE'
                AND a.start_time < meeting.end_time AND a.end_time > meeting.start_time
          )
          AND (
              NOT EXISTS (
                  SELECT 1 FROM public.room_availability a
                  WHERE a.room_id = room.id AND UPPER(a.day_of_week) = UPPER(meeting.day_of_week)
                    AND UPPER(a.availability) = 'AVAILABLE'
              )
              OR EXISTS (
                  SELECT 1 FROM public.room_availability a
                  WHERE a.room_id = room.id AND UPPER(a.day_of_week) = UPPER(meeting.day_of_week)
                    AND UPPER(a.availability) = 'AVAILABLE'
                    AND a.start_time <= meeting.start_time AND a.end_time >= meeting.end_time
              )
          )
          AND (meeting.status = 'REJECTED' OR NOT EXISTS (
              SELECT 1 FROM public.schedules other
              JOIN public.time_slots slot ON slot.id = other.time_slot_id
              WHERE other.room_id = room.id AND other.status <> 'REJECTED'
                AND other.academic_year_id = meeting.academic_year_id
                AND other.semester_id = meeting.semester_id
                AND UPPER(slot.day_of_week) = UPPER(meeting.day_of_week)
                AND slot.start_time < meeting.end_time AND slot.end_time > meeting.start_time
          ))
        ORDER BY room.capacity, room.room_code, room.id
        LIMIT 1;

        IF replacement IS NOT NULL THEN
            UPDATE public.schedules SET room_id = replacement WHERE id = meeting.id;

            INSERT INTO public.schedule_history (schedule_id, action, old_data, new_data)
            VALUES (meeting.id, 'UPDATED',
                    json_build_object('room_id', meeting.room_id)::text,
                    json_build_object('room_id', replacement, 'reason', 'Invalid room retired')::text);
            moved := moved + 1;
        END IF;
    END LOOP;

    DELETE FROM public.rooms room
    WHERE UPPER(BTRIM(room.room_code)) ~ '^R?10[2-5]$'
      AND NOT EXISTS (SELECT 1 FROM public.schedules s WHERE s.room_id = room.id);

    GET DIAGNOSTICS removed = ROW_COUNT;
    SELECT COUNT(*) INTO remaining
    FROM public.schedules s JOIN public.rooms room ON room.id = s.room_id
    WHERE UPPER(BTRIM(room.room_code)) ~ '^R?10[2-5]$';
    RAISE NOTICE '[room-retirement] meetings reassigned: %, invalid rooms deleted: %, meetings still needing a room: %',
        moved, removed, remaining;
END
$retire$;

COMMIT;
