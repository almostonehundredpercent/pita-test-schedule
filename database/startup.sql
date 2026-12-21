-- Use one PostgreSQL connection for the schema check, migrations, and seeds.
\set ON_ERROR_STOP on

SELECT to_regclass('public.users') IS NOT NULL AS has_users \gset
\if :has_users
\else
    \echo Initializing the empty PostgreSQL database.
    \ir supabase.sql
    TRUNCATE TABLE public.activity_logs RESTART IDENTITY;
\endif

\ir migrations/2026-11-17-scheduling-inputs.sql
\ir migrations/2026-11-17-admin-performance.sql
\ir migrations/2026-11-18-persistent-php-sessions.sql
\ir migrations/2026-11-23-instructor-teaching-assignments.sql
\ir migrations/2026-11-23-demo-instructor-placeholders.sql
\ir migrations/2026-11-23-demo-instructor-availability.sql
\ir migrations/2026-11-23-official-room-roster.sql
\ir migrations/2026-11-26-retire-invalid-rooms.sql
\ir migrations/2026-11-27-reserve-non-classroom-spaces.sql
\ir migrations/2026-11-28-confirmed-subject-catalog.sql
\ir migrations/2026-11-28-semester-subject-availability.sql
\ir migrations/2026-12-13-student-id-verification.sql
\ir migrations/2026-12-13-student-account-claims.sql
\ir migrations/2026-12-13-reject-duplicate-student-claims.sql

-- Add BSEE to the catalog while preserving existing program records.
SELECT setval(
    pg_get_serial_sequence('public.programs', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.programs), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.programs), 0) > 0
);

INSERT INTO public.programs (
    program_code, program_name, department, degree_type, duration, section_count, description, status
)
VALUES (
    'BSEE',
    'Bachelor of Science in Electrical Engineering',
    'Electrical Engineering',
    'Bachelor''s',
    '4 Years',
    0,
    '{"degree_type":"Bachelor''s","duration":"4 Years","section_count":0,"description":""}',
    'ACTIVE'
)
ON CONFLICT (program_code) DO UPDATE SET status = 'ACTIVE';

SELECT setval(
    pg_get_serial_sequence('public.programs', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.programs), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.programs), 0) > 0
);

-- Fill missing registration blocks while preserving existing sections.
SELECT setval(
    pg_get_serial_sequence('public.sections', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.sections), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.sections), 0) > 0
);

INSERT INTO public.sections (program_id, year_level_id, section_name, section_code, capacity, status)
SELECT
    p.id,
    yl.id,
    block.section_name,
    p.program_code || '-' || yl.year_number::text || block.section_name,
    40,
    'ACTIVE'
FROM public.programs AS p
CROSS JOIN public.year_levels AS yl
CROSS JOIN (VALUES ('A'), ('B'), ('C'), ('D')) AS block(section_name)
WHERE p.status = 'ACTIVE'
  AND p.program_code IN ('BSEE', 'BSIT', 'BSBA', 'BEED')
ON CONFLICT (section_code) DO NOTHING;

\ir migrations/2026-11-28-course-program-reference.sql
\ir migrations/2026-12-21-term-calendar.sql

\ir migrations/2026-12-22-faculty-assignments.sql
