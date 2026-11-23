-- Add clearly labeled demo instructor profiles until the test roster has 52 active records.
-- The migration marker prevents later restarts from re-creating deactivated demo rows.
BEGIN;

CREATE TABLE IF NOT EXISTS public.app_data_migrations (
    migration_key TEXT PRIMARY KEY,
    applied_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

DO $demo_seed$
DECLARE
    active_count INTEGER;
    remaining_count INTEGER;
    n INTEGER;
    mock_employee_number TEXT;
    suffix TEXT;
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM public.app_data_migrations
        WHERE migration_key = '2026-11-23-demo-instructor-placeholders'
    ) THEN
        SELECT COUNT(*) INTO active_count
        FROM public.instructors
        WHERE status = 'ACTIVE';

        remaining_count := GREATEST(0, 52 - active_count);

        FOR n IN 17..999 LOOP
            EXIT WHEN remaining_count <= 0;
            suffix := LPAD(n::TEXT, 3, '0');
            mock_employee_number := 'MOCK-' || suffix;

            IF NOT EXISTS (
                SELECT 1
                FROM public.instructors
                WHERE employee_number = mock_employee_number
            ) THEN
                INSERT INTO public.instructors (
                    employee_number,
                    first_name,
                    last_name,
                    email,
                    department,
                    employment_status,
                    status
                )
                VALUES (
                    mock_employee_number,
                    'Demo',
                    'Instructor ' || suffix,
                    'demo.instructor' || suffix || '@example.test',
                    'Demo Data',
                    'CONTRACTUAL',
                    'ACTIVE'
                )
                ON CONFLICT (employee_number) DO NOTHING;

                IF FOUND THEN
                    remaining_count := remaining_count - 1;
                END IF;
            END IF;
        END LOOP;

        INSERT INTO public.app_data_migrations (migration_key)
        VALUES ('2026-11-23-demo-instructor-placeholders')
        ON CONFLICT (migration_key) DO NOTHING;
    END IF;
END;
$demo_seed$;

COMMIT;
