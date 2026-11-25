#!/usr/bin/env bash
set -Eeuo pipefail
STARTUP_T0=$(date +%s)
startup_log() { echo "[startup] $1 done at +$(( $(date +%s) - STARTUP_T0 ))s"; }

: "${PORT:=10000}"
: "${PGHOST:?Set PGHOST to the Supabase session-pooler hostname}"
: "${PGPORT:=5432}"
: "${PGDATABASE:=postgres}"
: "${PGUSER:?Set PGUSER to the Supabase session-pooler username}"
: "${PGPASSWORD:?Set PGPASSWORD}"
: "${PGSSLMODE:=verify-full}"
: "${PGSSLROOTCERT:=/etc/secrets/supabase-root.crt}"
: "${DEMO_ADMIN_PASSWORD:?Set DEMO_ADMIN_PASSWORD}"
export DB_DRIVER=pgsql

if [ ! -r "$PGSSLROOTCERT" ]; then
    echo "Supabase root certificate not found or unreadable at $PGSSLROOTCERT." >&2
    exit 1
fi

# Render mounts secret files with permissions that may exclude Apache's www-data user.
# The Supabase CA is public; copy it to a readable runtime path for both psql and PHP.
install -m 0644 "$PGSSLROOTCERT" /tmp/supabase-root.crt
export PGSSLROOTCERT=/tmp/supabase-root.crt

# Render routes traffic to the port supplied through PORT.
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

export PGCONNECT_TIMEOUT=10
for attempt in $(seq 1 40); do
    if psql --no-psqlrc --set=ON_ERROR_STOP=on --tuples-only --no-align --command "SELECT 1" >/dev/null 2>&1; then
        break
    fi
    if [ "$attempt" -eq 40 ]; then
        echo "Unable to connect to the configured Supabase PostgreSQL database after 40 attempts." >&2
        exit 1
    fi
    sleep 2
done
startup_log "database reachable"

has_users="$(psql --no-psqlrc --tuples-only --no-align --command "SELECT to_regclass('public.users') IS NOT NULL" | tr -d '[:space:]')"
if [ "$has_users" != "t" ]; then
    echo "Initializing the empty Supabase database from the project PostgreSQL schema."
    psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/supabase.sql
    psql --no-psqlrc --set=ON_ERROR_STOP=on --command "TRUNCATE TABLE public.activity_logs RESTART IDENTITY"
fi
startup_log "initial schema check"

psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-17-scheduling-inputs.sql
startup_log "2026-11-17-scheduling-inputs.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-17-admin-performance.sql
startup_log "2026-11-17-admin-performance.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-18-persistent-php-sessions.sql
startup_log "2026-11-18-persistent-php-sessions.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-23-instructor-teaching-assignments.sql
startup_log "2026-11-23-instructor-teaching-assignments.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-23-demo-instructor-placeholders.sql
startup_log "2026-11-23-demo-instructor-placeholders.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-23-demo-instructor-availability.sql
startup_log "2026-11-23-demo-instructor-availability.sql"
psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/migrations/2026-11-23-official-room-roster.sql
startup_log "2026-11-23-official-room-roster.sql"

# Add BSEE to the catalog while preserving existing program records.
psql --no-psqlrc --set=ON_ERROR_STOP=on <<'SQL'
SELECT setval(
    pg_get_serial_sequence('public.programs', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.programs), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.programs), 0) > 0
);

INSERT INTO public.programs (
    program_code, program_name, department, degree_type, duration, section_count, description, status
)
VALUES (
    'BSEE',
    'Bachelor of Science in Electrical Engineering',
    'Electrical Engineering',
    'Bachelor''s',
    '4 Years',
    0,
    '{"degree_type":"Bachelor''s","duration":"4 Years","section_count":0,"description":""}',
    'ACTIVE'
)
ON CONFLICT (program_code) DO UPDATE SET status = 'ACTIVE';

SELECT setval(
    pg_get_serial_sequence('public.programs', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.programs), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.programs), 0) > 0
);

SQL

# Ensure approved program/year pairs have A-D registration blocks.
# Existing section records and their capacities are preserved.
psql --no-psqlrc --set=ON_ERROR_STOP=on <<'SQL'
SELECT setval(
    pg_get_serial_sequence('public.sections', 'id'),
    GREATEST(COALESCE((SELECT MAX(id) FROM public.sections), 0), 1),
    COALESCE((SELECT MAX(id) FROM public.sections), 0) > 0
);

INSERT INTO public.sections (program_id, year_level_id, section_name, section_code, capacity, status)
SELECT
    p.id,
    yl.id,
    block.section_name,
    p.program_code || '-' || yl.year_number::text || block.section_name,
    40,
    'ACTIVE'
FROM public.programs AS p
CROSS JOIN public.year_levels AS yl
CROSS JOIN (VALUES ('A'), ('B'), ('C'), ('D')) AS block(section_name)
WHERE p.status = 'ACTIVE'
  AND p.program_code IN ('BSEE', 'BSIT', 'BSBA', 'BEED')
ON CONFLICT (section_code) DO NOTHING;
SQL

# Keep the demo admin password synchronized on every startup.
startup_log "seeding"
DEMO_ADMIN_PASSWORD="$DEMO_ADMIN_PASSWORD" php <<'PHP'
<?php
require '/var/www/html/config/database.php';
$hash = password_hash(getenv('DEMO_ADMIN_PASSWORD'), PASSWORD_DEFAULT);
$statement = $pdo->prepare("UPDATE users SET password_hash = ?, status = 'ACTIVE' WHERE id = 1");
$statement->execute([$hash]);
if ($statement->rowCount() === 0) {
    throw new RuntimeException('The demo administrator row was not found.');
}
PHP
startup_log "demo password hash"

php /var/www/html/docker/repair-published-room-clashes.php --apply || echo '[schedule-repair] could not apply; site startup continues' >&2
php /var/www/html/docker/schedule-audit.php

startup_log "before Apache starts"
exec apache2-foreground
