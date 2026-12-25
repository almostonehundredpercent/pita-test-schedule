CREATE TABLE IF NOT EXISTS public.faculty_teaching_assignments (
    academic_year_id bigint NOT NULL REFERENCES academic_years(id) ON DELETE CASCADE,
    semester_id bigint NOT NULL REFERENCES semesters(id) ON DELETE CASCADE,
    section_id bigint NOT NULL REFERENCES sections(id) ON DELETE CASCADE,
    subject_id bigint NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
    instructor_id bigint NOT NULL REFERENCES instructors(id) ON DELETE CASCADE,
    PRIMARY KEY (academic_year_id, semester_id, section_id, subject_id)
);