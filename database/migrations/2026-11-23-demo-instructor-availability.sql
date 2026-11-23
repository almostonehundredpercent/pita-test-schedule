-- Add named mock instructors, lunch-safe availability, and the requested school-day boundaries.
BEGIN;

CREATE TABLE IF NOT EXISTS public.app_data_migrations (
    migration_key TEXT PRIMARY KEY,
    applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

DO $availability_seed$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM public.app_data_migrations
        WHERE migration_key = '2026-11-23-demo-instructor-availability'
    ) THEN
        -- Replace generic placeholder labels with fictional names; keep their test emails and mock IDs.
        UPDATE public.instructors AS instructor
        SET first_name = demo.first_name,
            last_name = demo.last_name
        FROM (VALUES
            ('MOCK-017', 'Adrian', 'Mercado'),
            ('MOCK-018', 'Beatriz', 'Santos'),
            ('MOCK-019', 'Carlo', 'Reyes'),
            ('MOCK-020', 'Daniela', 'Cruz'),
            ('MOCK-021', 'Emilio', 'Mendoza'),
            ('MOCK-022', 'Francesca', 'Navarro'),
            ('MOCK-023', 'Gabriel', 'Flores'),
            ('MOCK-024', 'Hannah', 'Ramos'),
            ('MOCK-025', 'Ivan', 'Bautista'),
            ('MOCK-026', 'Jasmine', 'Villanueva'),
            ('MOCK-027', 'Kyle', 'Dela Cruz'),
            ('MOCK-028', 'Lara', 'Fernandez'),
            ('MOCK-029', 'Miguel', 'Castillo'),
            ('MOCK-030', 'Nina', 'Garcia'),
            ('MOCK-031', 'Oscar', 'Lim'),
            ('MOCK-032', 'Patricia', 'Rivera'),
            ('MOCK-033', 'Rafael', 'Torres'),
            ('MOCK-034', 'Sofia', 'Aquino'),
            ('MOCK-035', 'Tomas', 'Romero'),
            ('MOCK-036', 'Ursula', 'Salazar'),
            ('MOCK-037', 'Victor', 'Marquez'),
            ('MOCK-038', 'Wendy', 'Cabrera'),
            ('MOCK-039', 'Xavier', 'Diaz'),
            ('MOCK-040', 'Yvonne', 'Padilla'),
            ('MOCK-041', 'Zachary', 'Valdez'),
            ('MOCK-042', 'Angela', 'Ferrer'),
            ('MOCK-043', 'Brandon', 'Francisco'),
            ('MOCK-044', 'Camille', 'Legaspi'),
            ('MOCK-045', 'Diego', 'Espiritu'),
            ('MOCK-046', 'Elisa', 'Aguilar'),
            ('MOCK-047', 'Felix', 'Dominguez'),
            ('MOCK-048', 'Grace', 'Lorenzo'),
            ('MOCK-049', 'Hector', 'Perez'),
            ('MOCK-050', 'Isabel', 'Calderon'),
            ('MOCK-051', 'Joaquin', 'Abad'),
            ('MOCK-052', 'Kate', 'Evangelista')
        ) AS demo(employee_number, first_name, last_name)
        WHERE instructor.employee_number = demo.employee_number
          AND instructor.department = 'Demo Data';

        -- Keep new generated meetings inside 07:00-19:30 and block slots that touch lunch.
        UPDATE public.time_slots
        SET status = 'UNAVAILABLE'
        WHERE UPPER(status) = 'AVAILABLE'
          AND (
              start_time < TIME '07:00'
              OR end_time > TIME '19:30'
              OR (start_time < TIME '13:00' AND end_time > TIME '12:00')
          );

        WITH weekdays(day_of_week) AS (
            VALUES ('MONDAY'), ('TUESDAY'), ('WEDNESDAY'),
                   ('THURSDAY'), ('FRIDAY'), ('SATURDAY')
        ),
        boundaries AS (
            SELECT day_of_week, TIME '07:00' AS start_time, TIME '07:30' AS end_time
            FROM weekdays
            UNION ALL
            SELECT day_of_week, TIME '19:00' AS start_time, TIME '19:30' AS end_time
            FROM weekdays
        )
        UPDATE public.time_slots AS slot
        SET status = 'AVAILABLE'
        FROM boundaries
        WHERE UPPER(slot.day_of_week) = boundaries.day_of_week
          AND slot.start_time = boundaries.start_time
          AND slot.end_time = boundaries.end_time;

        WITH weekdays(day_of_week) AS (
            VALUES ('MONDAY'), ('TUESDAY'), ('WEDNESDAY'),
                   ('THURSDAY'), ('FRIDAY'), ('SATURDAY')
        ),
        boundaries AS (
            SELECT day_of_week, TIME '07:00' AS start_time, TIME '07:30' AS end_time
            FROM weekdays
            UNION ALL
            SELECT day_of_week, TIME '19:00' AS start_time, TIME '19:30' AS end_time
            FROM weekdays
        )
        INSERT INTO public.time_slots (day_of_week, start_time, end_time, status)
        SELECT boundaries.day_of_week, boundaries.start_time, boundaries.end_time, 'AVAILABLE'
        FROM boundaries
        WHERE NOT EXISTS (
            SELECT 1
            FROM public.time_slots AS existing
            WHERE UPPER(existing.day_of_week) = boundaries.day_of_week
              AND existing.start_time = boundaries.start_time
              AND existing.end_time = boundaries.end_time
        );

        -- Four rotating weekly patterns add variety while all schedules keep a 12:00-13:00 lunch break.
        WITH active_instructors AS (
            SELECT id, MOD(id, 4)::INTEGER AS schedule_pattern
            FROM public.instructors
            WHERE UPPER(status) = 'ACTIVE'
        ),
        weekdays(day_of_week) AS (
            VALUES ('MONDAY'), ('TUESDAY'), ('WEDNESDAY'),
                   ('THURSDAY'), ('FRIDAY'), ('SATURDAY')
        ),
        patterned_days AS (
            SELECT
                instructor.id AS instructor_id,
                weekdays.day_of_week,
                CASE instructor.schedule_pattern
                    WHEN 0 THEN weekdays.day_of_week IN ('MONDAY', 'WEDNESDAY', 'FRIDAY')
                    WHEN 1 THEN weekdays.day_of_week IN ('TUESDAY', 'THURSDAY', 'SATURDAY')
                    WHEN 2 THEN weekdays.day_of_week IN ('MONDAY', 'TUESDAY', 'WEDNESDAY')
                    ELSE weekdays.day_of_week IN ('THURSDAY', 'FRIDAY', 'SATURDAY')
                END AS morning
            FROM active_instructors AS instructor
            CROSS JOIN weekdays
        ),
        planned_availability AS (
            SELECT instructor_id, day_of_week,
                   TIME '07:00' AS start_time, TIME '12:00' AS end_time,
                   'AVAILABLE' AS availability
            FROM patterned_days
            WHERE morning
            UNION ALL
            SELECT instructor_id, day_of_week,
                   TIME '13:00' AS start_time, TIME '19:30' AS end_time,
                   'AVAILABLE' AS availability
            FROM patterned_days
            WHERE NOT morning
            UNION ALL
            SELECT instructor_id, day_of_week,
                   TIME '12:00' AS start_time, TIME '13:00' AS end_time,
                   'UNAVAILABLE' AS availability
            FROM patterned_days
        )
        INSERT INTO public.instructor_availability (
            instructor_id, day_of_week, start_time, end_time, availability
        )
        SELECT planned.instructor_id, planned.day_of_week,
               planned.start_time, planned.end_time, planned.availability
        FROM planned_availability AS planned
        WHERE NOT EXISTS (
            SELECT 1
            FROM public.instructor_availability AS existing
            WHERE existing.instructor_id = planned.instructor_id
              AND UPPER(existing.day_of_week) = planned.day_of_week
        );

        INSERT INTO public.app_data_migrations (migration_key)
        VALUES ('2026-11-23-demo-instructor-availability')
        ON CONFLICT (migration_key) DO NOTHING;
    END IF;
END;
$availability_seed$;

COMMIT;
