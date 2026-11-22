-- Back up the database before running this migration.
-- Convert the legacy YYYY-NNNN and NNNNNN formats to NN-NNNN.
-- The test account created for this project receives an unused 99-NNNN number.

BEGIN;

CREATE TEMP TABLE student_number_format_changes ON COMMIT DROP AS
SELECT
    id,
    CASE
        WHEN student_number ~ '^[0-9]{6}$'
            THEN substring(student_number FROM 1 FOR 2) || '-' || substring(student_number FROM 3 FOR 4)
        WHEN student_number ~ '^[0-9]{4}-[0-9]{4}$'
            THEN substring(student_number FROM 3 FOR 2) || '-' || substring(student_number FROM 6 FOR 4)
    END AS formatted_number
FROM public.students
WHERE student_number ~ '^[0-9]{6}$'
   OR student_number ~ '^[0-9]{4}-[0-9]{4}$';

DO $$
BEGIN
    IF EXISTS (
        SELECT formatted_number
        FROM student_number_format_changes
        GROUP BY formatted_number
        HAVING COUNT(*) > 1
    ) OR EXISTS (
        SELECT 1
        FROM student_number_format_changes AS change
        INNER JOIN public.students AS existing
            ON existing.student_number = change.formatted_number
           AND existing.id <> change.id
    ) THEN
        RAISE EXCEPTION 'Student number formatting would create a duplicate. Resolve the conflicting records, then rerun this migration.';
    END IF;
END $$;

UPDATE public.students AS student
SET student_number = change.formatted_number
FROM student_number_format_changes AS change
WHERE student.id = change.id;

DO $$
DECLARE
    test_student_id BIGINT;
    replacement_number TEXT;
BEGIN
    SELECT student.id
    INTO test_student_id
    FROM public.students AS student
    INNER JOIN public.users AS account ON account.id = student.user_id
    WHERE account.username = 'teststudent49060f5dd8'
      AND student.student_number = 'TEST-2026-49060f5dd8'
    LIMIT 1;

    IF test_student_id IS NOT NULL THEN
        SELECT '99-' || lpad(candidate.number::text, 4, '0')
        INTO replacement_number
        FROM generate_series(0, 9999) AS candidate(number)
        WHERE NOT EXISTS (
            SELECT 1
            FROM public.students AS existing
            WHERE existing.student_number = '99-' || lpad(candidate.number::text, 4, '0')
        )
        ORDER BY candidate.number
        LIMIT 1;

        IF replacement_number IS NULL THEN
            RAISE EXCEPTION 'No unused test student number is available in the 99-0000 range.';
        END IF;

        UPDATE public.students
        SET student_number = replacement_number
        WHERE id = test_student_id;
    END IF;
END $$;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM public.students
        WHERE student_number !~ '^[0-9]{2}-[0-9]{4}$'
    ) AND NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_student_number_format'
          AND conrelid = 'public.students'::regclass
    ) THEN
        ALTER TABLE public.students
            ADD CONSTRAINT chk_student_number_format
            CHECK (student_number ~ '^[0-9]{2}-[0-9]{4}$');
    END IF;
END $$;

-- Any rows returned here need an explicit number assigned before every stored
-- historical value can be guaranteed to match the new format.
SELECT id, student_number
FROM public.students
WHERE student_number !~ '^[0-9]{2}-[0-9]{4}$'
ORDER BY id;

COMMIT;
