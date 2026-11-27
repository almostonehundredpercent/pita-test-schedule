-- Program, year, and block reference imported from the supplied course/block CSV.
-- Repeated block rows are collapsed to one subject assignment per program and year.
-- The source has no semester column, so NULL preserves that unknown instead of guessing.
BEGIN;

INSERT INTO public.subjects (subject_code, subject_name)
VALUES
    ('IT 3', 'Computer Programming 2'),
    ('IT 4', 'Discrete Mathematics'),
    ('IT 5', 'Digital Systems Design')
ON CONFLICT (subject_code) DO NOTHING;

WITH reference_rows(program_code, year_number, subject_code) AS (
  VALUES
    ('BSIT', '3', 'IT 17'),
    ('BSIT', '3', 'IT 18'),
    ('BSIT', '3', 'IT 19'),
    ('BSIT', '3', 'IT 20'),
    ('BSIT', '3', 'IT 21'),
    ('BSIT', '3', 'PERSEN 3'),
    ('BSEE', '3', 'CCE 10'),
    ('BSEE', '3', 'CCE 11'),
    ('BSEE', '3', 'CCE 12'),
    ('BSEE', '3', 'CCE 13'),
    ('BSEE', '3', 'EE 5'),
    ('BSEE', '3', 'EE 6'),
    ('BSEE', '3', 'EE 7'),
    ('BSEE', '3', 'EE 8'),
    ('BSEE', '3', 'Research 1'),
    ('BSBA', '3', 'BUSLAW 3'),
    ('BSBA', '3', 'CBME 2'),
    ('BSBA', '3', 'MM Major 5'),
    ('BSBA', '3', 'MM Major 6'),
    ('BSBA', '3', 'Speech 1'),
    ('BSBA', '3', 'PERSEN 3'),
    ('BEED', '3', 'Elective 1'),
    ('BEED', '3', 'Educ 14'),
    ('BEED', '3', 'Educ 15'),
    ('BEED', '3', 'Educ 16'),
    ('BEED', '3', 'Educ 17'),
    ('BEED', '3', 'Educ 18'),
    ('BEED', '3', 'Educ 19'),
    ('BEED', '3', 'Prof Ed 10'),
    ('BEED', '3', 'PERSEN 3'),
    ('BSEE', '4', 'EE 9'),
    ('BSEE', '4', 'EE 14'),
    ('BSEE', '4', 'EE 15'),
    ('BSEE', '4', 'EE 16'),
    ('BSEE', '4', 'EE 17'),
    ('BSEE', '4', 'EE Elec 2'),
    ('BSEE', '4', 'Research 2'),
    ('BSBA', '2', 'GE Elec 3 (BSBA)'),
    ('BSBA', '2', 'BUSLAW 2'),
    ('BSBA', '2', 'CC 5'),
    ('BSBA', '2', 'CC 6'),
    ('BSBA', '2', 'MM Elective'),
    ('BSBA', '2', 'MM Major 2'),
    ('BSBA', '2', 'PATHFit 4'),
    ('BSBA', '2', 'PERSEN 2'),
    ('BEED', '2', 'Educ 4'),
    ('BEED', '2', 'Educ 5'),
    ('BEED', '2', 'Educ 6'),
    ('BEED', '2', 'Prof Ed 6'),
    ('BEED', '2', 'Prof Ed 7'),
    ('BEED', '2', 'Prof Ed 8'),
    ('BEED', '2', 'PATHFit 4'),
    ('BEED', '2', 'PERSEN 2'),
    ('BSEE', '2', 'CCE 2'),
    ('BSEE', '2', 'CCE 3'),
    ('BSEE', '2', 'CCE 4'),
    ('BSEE', '2', 'CCE 5'),
    ('BSEE', '2', 'CCE 6'),
    ('BSEE', '2', 'EE 2'),
    ('BSEE', '2', 'PATHFit 4'),
    ('BSEE', '2', 'PERSEN 2'),
    ('BSIT', '2', 'GE Elec 2'),
    ('BSIT', '2', 'GE Elec 3'),
    ('BSIT', '2', 'IT 8'),
    ('BSIT', '2', 'IT 9'),
    ('BSIT', '2', 'IT 10'),
    ('BSIT', '2', 'IT Elec 3'),
    ('BSIT', '2', 'PATHFit 4'),
    ('BSIT', '2', 'PERSEN 2'),
    ('BSBA', '1', 'GE 5'),
    ('BSBA', '1', 'GE 6'),
    ('BSBA', '1', 'GE 7'),
    ('BSBA', '1', 'GE 8'),
    ('BSBA', '1', 'COMP 2'),
    ('BSBA', '1', 'CC 2'),
    ('BSBA', '1', 'CC 3'),
    ('BSBA', '1', 'NSTP 2'),
    ('BSBA', '1', 'PATHFit 2'),
    ('BSBA', '1', 'PERSEN 1'),
    ('BEED', '1', 'GE 5'),
    ('BEED', '1', 'GE 6'),
    ('BEED', '1', 'GE 7'),
    ('BEED', '1', 'GE 8'),
    ('BEED', '1', 'NSTP 2'),
    ('BEED', '1', 'PATHFit 2'),
    ('BEED', '1', 'Prof Ed 3'),
    ('BEED', '1', 'Prof Ed 4'),
    ('BSEE', '1', 'GE 5'),
    ('BSEE', '1', 'GE 6'),
    ('BSEE', '1', 'GE 7'),
    ('BSEE', '1', 'GE 8'),
    ('BSEE', '1', 'CCE 1'),
    ('BSEE', '1', 'Eng''g Science'),
    ('BSEE', '1', 'Math 2'),
    ('BSEE', '1', 'NSTP 2'),
    ('BSEE', '1', 'PATHFit 2'),
    ('BSEE', '1', 'PERSEN 1'),
    ('BSIT', '1', 'GE 5'),
    ('BSIT', '1', 'GE 6'),
    ('BSIT', '1', 'GE 7'),
    ('BSIT', '1', 'GE 8'),
    ('BSIT', '1', 'IT 3'),
    ('BSIT', '1', 'IT 4'),
    ('BSIT', '1', 'IT 5'),
    ('BSIT', '1', 'NSTP 2'),
    ('BSIT', '1', 'PATHFit 2'),
    ('BSIT', '1', 'PERSEN 1')
),
resolved AS (
  SELECT DISTINCT p.id AS program_id, s.id AS subject_id, yl.id AS year_level_id
  FROM reference_rows ref
  JOIN public.programs p ON p.program_code = ref.program_code AND p.status = 'ACTIVE'
  JOIN public.year_levels yl ON yl.year_number = ref.year_number AND yl.period_type = 'YEAR'
  JOIN public.subjects s ON lower(btrim(s.subject_code)) = lower(ref.subject_code)
)
INSERT INTO public.program_subjects (program_id, subject_id, year_level_id, semester_number)
SELECT resolved.program_id, resolved.subject_id, resolved.year_level_id, NULL
FROM resolved
WHERE NOT EXISTS (
  SELECT 1
  FROM public.program_subjects existing
  WHERE existing.program_id = resolved.program_id
    AND existing.subject_id = resolved.subject_id
    AND existing.year_level_id = resolved.year_level_id
    AND existing.semester_number IS NULL
);

WITH reference_sections(program_code, year_number, section_name) AS (
  VALUES
    ('BSIT', '3', 'A'),
    ('BSIT', '3', 'B'),
    ('BSBA', '2', 'F'),
    ('BEED', '2', 'G'),
    ('BSEE', '2', 'D'),
    ('BSEE', '2', 'E'),
    ('BSIT', '2', 'A'),
    ('BSIT', '2', 'B'),
    ('BSIT', '2', 'C'),
    ('BSBA', '1', 'G'),
    ('BSBA', '1', 'H'),
    ('BEED', '1', 'H'),
    ('BSEE', '1', 'E'),
    ('BSEE', '1', 'F'),
    ('BSIT', '1', 'A'),
    ('BSIT', '1', 'B'),
    ('BSIT', '1', 'C'),
    ('BSIT', '1', 'D')
)
INSERT INTO public.sections (program_id, year_level_id, section_name, section_code, capacity, status)
SELECT p.id, yl.id, ref.section_name,
       p.program_code || '-' || yl.year_number::text || ref.section_name,
       40, 'ACTIVE'
FROM reference_sections ref
JOIN public.programs p ON p.program_code = ref.program_code AND p.status = 'ACTIVE'
JOIN public.year_levels yl ON yl.year_number = ref.year_number AND yl.period_type = 'YEAR'
ON CONFLICT (section_code) DO NOTHING;

COMMIT;
