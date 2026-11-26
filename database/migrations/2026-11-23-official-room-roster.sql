-- Back up the database before running this migration.
-- Keep canonical room IDs stable so schedules retain their room assignments.

BEGIN;

CREATE TEMP TABLE official_room_roster (
    room_code TEXT PRIMARY KEY,
    room_name TEXT NOT NULL,
    floor TEXT NOT NULL,
    room_type TEXT NOT NULL,
    capacity INTEGER NOT NULL
) ON COMMIT DROP;

INSERT INTO official_room_roster (room_code, room_name, floor, room_type, capacity) VALUES
    ('LAB A', 'Lab A', 'Ground Floor', 'LABORATORY', 69),
    ('MAIN OFFICE', 'Main Office', 'Ground Floor', 'OFFICE', 35),
    ('101', 'Room 101', 'Ground Floor', 'CLASSROOM', 49),
    ('NR101', 'Lab B', 'Ground Floor', 'LABORATORY', 62),
    ('NR102', 'Cashier Office', 'Ground Floor', 'OFFICE', 63),
    ('201', 'Room 201', 'Second Floor', 'CLASSROOM', 59),
    ('202', 'Room 202', 'Second Floor', 'CLASSROOM', 50),
    ('203', 'Room 203', 'Second Floor', 'CLASSROOM', 53),
    ('204', 'Room 204', 'Second Floor', 'CLASSROOM', 50),
    ('205', 'Room 205', 'Second Floor', 'CLASSROOM', 51),
    ('CHEM LAB', 'Chemistry Lab', 'Second Floor', 'LABORATORY', 47),
    ('PHYSICS LAB', 'Physics Lab', 'Second Floor', 'LABORATORY', 27),
    ('AVR', 'Audio-Visual Room', 'Third Floor', 'SPECIAL', 80),
    ('TEACHERS LOUNGE', 'Teachers Lounge', 'Third Floor', 'STAFF SPACE', 0),
    ('STAFF RESTROOM', 'Staff Restroom', 'Third Floor', 'RESTROOM', 0),
    ('LIBRARY', 'Library', 'Third Floor', 'LIBRARY', 40),
    ('PRESIDENT OFFICE', 'President Office', 'Third Floor', 'OFFICE', 0),
    ('501', 'Room 501', 'Fourth Floor', 'CLASSROOM', 60),
    ('SCO OFFICE', 'SCO Office', 'Fourth Floor', 'OFFICE', 0),
    ('502', 'Room 502', 'Fourth Floor', 'CLASSROOM', 60),
    ('503', 'Room 503', 'Fourth Floor', 'CLASSROOM', 60),
    ('504', 'Room 504', 'Fourth Floor', 'CLASSROOM', 71),
    ('505', 'Room 505', 'Fourth Floor', 'CLASSROOM', 51),
    ('506', 'Room 506', 'Fourth Floor', 'CLASSROOM', 60);

INSERT INTO public.rooms (room_code, room_name, building, floor, room_type, capacity, status)
SELECT roster.room_code, roster.room_name, 'Main Building', roster.floor, roster.room_type, roster.capacity, 'AVAILABLE'
FROM official_room_roster AS roster
WHERE NOT EXISTS (
    SELECT 1 FROM public.rooms AS existing WHERE existing.room_code = roster.room_code
);

CREATE TEMP TABLE room_aliases ON COMMIT DROP AS
SELECT source.id AS source_id, target.id AS target_id
FROM public.rooms AS source
JOIN official_room_roster AS roster
  ON roster.room_code = CASE
      WHEN UPPER(BTRIM(source.room_code)) ~ '^R(101|201|202|203|204|205|501|502|503|504|505|506)$'
          THEN SUBSTRING(UPPER(BTRIM(source.room_code)) FROM 2)
      WHEN UPPER(BTRIM(source.room_code)) IN ('PHY LAB', 'PHYS LAB') THEN 'PHYSICS LAB'
      WHEN UPPER(BTRIM(source.room_code)) IN ('LAB B', 'LABORATORY B', 'LAB02', 'LAB-02', 'LAB 02') THEN 'NR101'
      WHEN UPPER(BTRIM(source.room_code)) IN ('EE LAB', 'EELAB', 'ELECTRICAL ENGINEERING LAB', 'ELECTRICAL LAB') THEN 'MAIN OFFICE'
      WHEN UPPER(BTRIM(source.room_code)) IN ('CASHIER', 'CASHIER OFFICE') THEN 'NR102'
      WHEN UPPER(BTRIM(source.room_code)) IN ('SCO', 'STUDENT COUNCIL OFFICE') THEN 'SCO OFFICE'
      WHEN UPPER(BTRIM(source.room_code)) IN ('TEACHER LOUNGE', 'TEACHERS LOUNGE') THEN 'TEACHERS LOUNGE'
      WHEN UPPER(BTRIM(source.room_code)) IN ('PRESIDENT', 'PRESIDENT OFFICE') THEN 'PRESIDENT OFFICE'
      WHEN UPPER(BTRIM(source.room_code)) IN ('LAB01', 'LAB-01', 'LAB 01') THEN 'LAB A'
      WHEN UPPER(BTRIM(source.room_code)) IN (SELECT room_code FROM official_room_roster)
          THEN UPPER(BTRIM(source.room_code))
  END
JOIN public.rooms AS target ON target.room_code = roster.room_code
WHERE source.id <> target.id;

UPDATE public.schedules AS schedule
SET room_id = aliases.target_id
FROM room_aliases AS aliases
WHERE schedule.room_id = aliases.source_id;

UPDATE public.room_availability AS availability
SET room_id = aliases.target_id
FROM room_aliases AS aliases
WHERE availability.room_id = aliases.source_id;

UPDATE public.schedule_change_requests AS change_request
SET proposed_room_id = aliases.target_id
FROM room_aliases AS aliases
WHERE change_request.proposed_room_id = aliases.source_id;

DELETE FROM public.rooms AS source
USING room_aliases AS aliases
WHERE source.id = aliases.source_id;

UPDATE public.rooms AS room
SET room_name = roster.room_name,
    building = 'Main Building',
    floor = roster.floor,
    room_type = roster.room_type,
    capacity = roster.capacity
FROM official_room_roster AS roster
WHERE room.room_code = roster.room_code;

UPDATE public.rooms
SET status = 'UNAVAILABLE'
WHERE room_code IN (
    'AVR',
    'LIBRARY',
    'MAIN OFFICE',
    'NR102',
    'TEACHERS LOUNGE',
    'STAFF RESTROOM',
    'PRESIDENT OFFICE',
    'SCO OFFICE'
);

-- Retire unlisted rooms. Unreferenced rows can be removed; rows used by saved
-- schedules remain for history but are no longer available for new schedules.
UPDATE public.rooms AS room
SET status = 'UNAVAILABLE'
WHERE NOT EXISTS (
    SELECT 1 FROM official_room_roster AS roster WHERE roster.room_code = UPPER(BTRIM(room.room_code))
)
AND EXISTS (
    SELECT 1 FROM public.schedules AS schedule WHERE schedule.room_id = room.id
);

DELETE FROM public.rooms AS room
WHERE NOT EXISTS (
    SELECT 1 FROM official_room_roster AS roster WHERE roster.room_code = UPPER(BTRIM(room.room_code))
)
AND NOT EXISTS (
    SELECT 1 FROM public.schedules AS schedule WHERE schedule.room_id = room.id
);

COMMIT;
