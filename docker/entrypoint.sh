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
# Fingerprint the setup inputs so an unchanged container restart skips migrations.
setup_checksum=$(sha256sum database/startup.sql database/supabase.sql database/migrations/*.sql | sha256sum)
setup_checksum=${setup_checksum%% *}
demo_admin_hash=$(php -r 'echo password_hash(getenv("DEMO_ADMIN_PASSWORD"), PASSWORD_DEFAULT);')
if [[ -n "$demo_admin_hash" ]]; then
    sync_demo_admin=true
else
    sync_demo_admin=false
fi
setup_log=$(mktemp)
trap 'rm -f "$setup_log"' EXIT
for attempt in $(seq 1 40); do
    if PITA_SETUP_CHECKSUM="$setup_checksum" PITA_DEMO_ADMIN_HASH="$demo_admin_hash" PITA_SYNC_DEMO_ADMIN="$sync_demo_admin" \
        psql --no-psqlrc --set=ON_ERROR_STOP=on --file=/var/www/html/database/startup-on-change.sql >"$setup_log" 2>&1; then
        cat "$setup_log"
        break
    else
        setup_status=$?
        if [ "$setup_status" -ne 2 ] || grep -Fq "[startup] Database connected." "$setup_log" || [ "$attempt" -eq 40 ]; then
            cat "$setup_log" >&2
            exit "$setup_status"
        fi
        sleep 2
    fi
done
rm -f "$setup_log"
trap - EXIT
unset demo_admin_hash
startup_log "schema, migrations, seeds and demo password hash"

startup_log "before Apache starts"
exec apache2-foreground
