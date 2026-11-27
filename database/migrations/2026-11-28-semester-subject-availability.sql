BEGIN;
ALTER TABLE public.instructor_availability
    ADD COLUMN IF NOT EXISTS academic_year_id BIGINT REFERENCES public.academic_years(id),
    ADD COLUMN IF NOT EXISTS semester_id BIGINT REFERENCES public.semesters(id),
    ADD COLUMN IF NOT EXISTS subject_id BIGINT REFERENCES public.subjects(id);
CREATE INDEX IF NOT EXISTS idx_instructor_availability_term_subject
    ON public.instructor_availability (instructor_id, academic_year_id, semester_id, subject_id, day_of_week);
COMMIT;
