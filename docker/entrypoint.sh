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

psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/startup.sql
startup_log "schema, migrations and seeds"

# Keep the demo admin password synchronized on every startup.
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

startup_log "before Apache starts"
exec apache2-foreground
