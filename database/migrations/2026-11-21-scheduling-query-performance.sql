-- Back up the database before running this migration.
-- These PostgreSQL indexes support existing dashboard and scheduling queries.

CREATE INDEX IF NOT EXISTS idx_schedules_recent_updated
    ON public.schedules (updated_at DESC, id DESC);

CREATE INDEX IF NOT EXISTS idx_schedules_period_status
    ON public.schedules (academic_year_id, semester_id, status);

CREATE INDEX IF NOT EXISTS idx_schedule_conflicts_status_schedule
    ON public.schedule_conflicts (status, schedule_id);

CREATE INDEX IF NOT EXISTS idx_instructor_availability_lookup
    ON public.instructor_availability (instructor_id, (UPPER(day_of_week)), start_time, id);

CREATE INDEX IF NOT EXISTS idx_time_slots_day_time
    ON public.time_slots ((UPPER(day_of_week)), start_time, end_time);

CREATE INDEX IF NOT EXISTS idx_registrations_period_student
    ON public.student_registrations (academic_year_id, semester_id, student_id);

CREATE INDEX IF NOT EXISTS idx_program_subject_semester_program
    ON public.program_subjects (program_id, (UPPER(COALESCE(semester_number, ''))), year_level_id);
