-- Keep PHP login sessions in PostgreSQL so Render deploys do not clear them.
CREATE TABLE IF NOT EXISTS public.app_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    session_data TEXT NOT NULL,
    last_activity BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS app_sessions_last_activity_idx
    ON public.app_sessions (last_activity);
