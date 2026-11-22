-- Back up the database before running this migration.
-- Room IDs remain unchanged; schedules and availability reference room IDs.

BEGIN;

CREATE TEMP TABLE room_code_changes ON COMMIT DROP AS
SELECT
    id,
    CASE
        WHEN room_code ~ '^R[0-9]{3}$' THEN substring(room_code FROM 2)
        WHEN upper(room_code) IN ('LAB01', 'LAB-01', 'LAB 01') THEN 'LAB A'
        WHEN upper(room_code) IN ('LAB02', 'LAB-02', 'LAB 02') THEN 'LAB B'
    END AS new_room_code
FROM public.rooms
WHERE room_code ~ '^R[0-9]{3}$'
   OR upper(room_code) IN ('LAB01', 'LAB-01', 'LAB 01', 'LAB02', 'LAB-02', 'LAB 02');

DO $$
BEGIN
    IF EXISTS (
        SELECT new_room_code
        FROM room_code_changes
        GROUP BY new_room_code
        HAVING COUNT(*) > 1
    ) OR EXISTS (
        SELECT 1
        FROM room_code_changes AS change
        INNER JOIN public.rooms AS existing
            ON upper(existing.room_code) = upper(change.new_room_code)
           AND existing.id <> change.id
    ) THEN
        RAISE EXCEPTION 'Room-code alignment would create a duplicate. Resolve the conflicting rooms, then rerun this migration.';
    END IF;
END $$;

UPDATE public.rooms AS room
SET room_code = change.new_room_code
FROM room_code_changes AS change
WHERE room.id = change.id;

UPDATE public.rooms
SET room_name = CASE room_code
        WHEN 'LAB A' THEN 'Lab A'
        WHEN 'LAB B' THEN 'Lab B'
        ELSE room_name
    END,
    building = CASE
        WHEN room_code IN ('LAB A', 'LAB B') THEN 'Main Building'
        ELSE building
    END,
    floor = CASE
        WHEN room_code IN ('LAB A', 'LAB B') THEN 'Ground Floor'
        WHEN room_code ~ '^1[0-9]{2}$' THEN 'Ground Floor'
        WHEN room_code ~ '^2[0-9]{2}$' THEN 'Second Floor'
        WHEN room_code ~ '^3[0-9]{2}$' THEN 'Third Floor'
        WHEN room_code ~ '^5[0-9]{2}$' THEN 'Fourth Floor'
        ELSE floor
    END
WHERE room_code IN ('LAB A', 'LAB B')
   OR room_code ~ '^[1-5][0-9]{2}$';

COMMIT;
