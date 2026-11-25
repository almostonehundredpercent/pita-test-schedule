\getenv demo_admin_hash PITA_DEMO_ADMIN_HASH
WITH updated AS (
    UPDATE public.users
    SET password_hash = :'demo_admin_hash', status = 'ACTIVE'
    WHERE id = 1
    RETURNING id
)
SELECT EXISTS (SELECT 1 FROM updated) AS demo_admin_found \gset
\unset demo_admin_hash
\if :demo_admin_found
\else
DO $$ BEGIN RAISE EXCEPTION 'The demo administrator row was not found.'; END $$;
\endif
