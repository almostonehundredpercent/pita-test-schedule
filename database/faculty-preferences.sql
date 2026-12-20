CREATE TABLE IF NOT EXISTS public.faculty_subject_preferences (
    academic_year_id bigint NOT NULL REFERENCES public.academic_years(id) ON DELETE CASCADE,
    semester_id bigint NOT NULL REFERENCES public.semesters(id) ON DELETE CASCADE,
    instructor_id bigint NOT NULL REFERENCES public.instructors(id) ON DELETE CASCADE,
    subject_id bigint NOT NULL REFERENCES public.subjects(id) ON DELETE CASCADE,
    PRIMARY KEY (academic_year_id, semester_id, instructor_id, subject_id)
);
ALTER TABLE public.faculty_subject_preferences ENABLE ROW LEVEL SECURITY;

ALTER TABLE public.sections ADD COLUMN IF NOT EXISTS meeting_pattern varchar(8) NOT NULL DEFAULT 'FLEX'
    CHECK (meeting_pattern IN ('FLEX','MWF','TTH'));
CREATE TABLE IF NOT EXISTS public.faculty_qualifications (
    instructor_id bigint NOT NULL REFERENCES public.instructors(id) ON DELETE CASCADE,
    subject_id bigint NOT NULL REFERENCES public.subjects(id) ON DELETE CASCADE,
    PRIMARY KEY(instructor_id,subject_id)
);
ALTER TABLE public.faculty_qualifications ENABLE ROW LEVEL SECURITY;
