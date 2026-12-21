CREATE TABLE IF NOT EXISTS public.scheduling_calendar (
    academic_year_id bigint NOT NULL REFERENCES public.academic_years(id),
    semester_id bigint NOT NULL REFERENCES public.semesters(id),
    curriculum_code text NOT NULL CHECK (curriculum_code IN ('1ST','2ND','SUMMER')),
    start_date date NOT NULL,
    end_date date NOT NULL,
    PRIMARY KEY (academic_year_id, semester_id),
    UNIQUE (academic_year_id, curriculum_code),
    CHECK (start_date <= end_date),
    EXCLUDE USING gist (daterange(start_date,end_date,'[]') WITH &&)
);
