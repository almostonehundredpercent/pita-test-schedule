-- Keep the admin activity feed in its display order without sorting every log.
CREATE INDEX IF NOT EXISTS idx_activity_logs_recent
    ON public.activity_logs (created_at DESC, id DESC);

-- The student list asks for each student's most recent registration.
CREATE INDEX IF NOT EXISTS idx_registration_student_latest
    ON public.student_registrations (student_id, registered_at DESC, id DESC);
