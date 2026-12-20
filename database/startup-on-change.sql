\echo [startup] Database connected.
-- Serialize startup database work across containers during a rolling deploy.
DO $$
BEGIN
    PERFORM pg_advisory_lock(719002479);
    IF to_regclass('pita_runtime.applied_setup') IS NULL THEN
        CREATE SCHEMA IF NOT EXISTS pita_runtime;
        REVOKE ALL ON SCHEMA pita_runtime FROM PUBLIC;
        CREATE TABLE pita_runtime.applied_setup (
            singleton boolean PRIMARY KEY DEFAULT true CHECK (singleton),
            checksum text NOT NULL
        );
    END IF;
END
$$;

\getenv setup_checksum PITA_SETUP_CHECKSUM
SELECT EXISTS (
    SELECT 1 FROM pita_runtime.applied_setup WHERE checksum = :'setup_checksum'
) AS setup_current \gset
\if :setup_current
    \echo [startup] Database setup inputs unchanged; skipping setup.
\else
    \ir startup.sql
    INSERT INTO pita_runtime.applied_setup (singleton, checksum)
    VALUES (true, :'setup_checksum')
    ON CONFLICT (singleton) DO UPDATE SET checksum = EXCLUDED.checksum;
\endif

\getenv sync_demo_admin PITA_SYNC_DEMO_ADMIN
\if :sync_demo_admin
\ir sync-demo-admin.sql
\endif

\ir faculty-preferences.sql
