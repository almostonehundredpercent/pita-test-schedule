#!/usr/bin/env bash
set -Eeuo pipefail

: "${PORT:=10000}"
: "${DB_HOST:?Set DB_HOST to the Aiven MySQL hostname}"
: "${DB_PORT:?Set DB_PORT to the Aiven MySQL port}"
: "${DB_NAME:=defaultdb}"
: "${DB_USER:?Set DB_USER to the Aiven MySQL username}"
: "${DB_PASSWORD:?Set DB_PASSWORD}"
: "${DB_SSL_CA_FILE:=/etc/secrets/aiven-ca.pem}"
: "${DEMO_ADMIN_PASSWORD:?Set DEMO_ADMIN_PASSWORD}"

if [ ! -r "$DB_SSL_CA_FILE" ]; then
    echo "Aiven CA certificate not found or unreadable at $DB_SSL_CA_FILE." >&2
    exit 1
fi

# Render routes traffic to the port supplied through PORT.
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mysql_args=(
    --protocol=TCP
    --host="$DB_HOST"
    --port="$DB_PORT"
    --user="$DB_USER"
    --ssl
    --ssl-ca="$DB_SSL_CA_FILE"
    --ssl-verify-server-cert
    --connect-timeout=10
    --default-character-set=utf8mb4
    "$DB_NAME"
)

mysql_exec() {
    MYSQL_PWD="$DB_PASSWORD" mariadb "${mysql_args[@]}" "$@"
}

for attempt in $(seq 1 60); do
    if mysql_exec --batch --skip-column-names -e "SELECT 1" >/dev/null 2>&1; then
        break
    fi
    if [ "$attempt" -eq 60 ]; then
        echo "Unable to connect to the configured Aiven MySQL database after 60 attempts." >&2
        exit 1
    fi
    sleep 2
done

has_users="$(mysql_exec --batch --skip-column-names -e "SHOW TABLES LIKE 'users';" 2>/dev/null || true)"
if [ -z "$has_users" ]; then
    echo "Initializing the empty Aiven database from the project SQL dump."
    mysql_exec < /var/www/html/database/smart_class_scheduling.sql

    # Replace the snapshot administrator with the demo account and clear its
    # imported local activity history before serving requests.
    demo_hash="$(DEMO_ADMIN_PASSWORD="$DEMO_ADMIN_PASSWORD" php -r 'echo password_hash(getenv("DEMO_ADMIN_PASSWORD"), PASSWORD_DEFAULT);')"
    mysql_exec <<SQL
TRUNCATE TABLE activity_logs;
UPDATE users
SET fullname = 'Render Demo Administrator',
    username = 'admin',
    password_hash = '$demo_hash',
    role = 'SUPER_ADMIN',
    status = 'ACTIVE',
    last_login = NULL
WHERE id = 1;
SQL
fi

# Keep the demo admin password in sync on each startup so a reset only requires
# changing DEMO_ADMIN_PASSWORD in Render.
demo_hash="$(DEMO_ADMIN_PASSWORD="$DEMO_ADMIN_PASSWORD" php -r 'echo password_hash(getenv("DEMO_ADMIN_PASSWORD"), PASSWORD_DEFAULT);')"
mysql_exec <<SQL
UPDATE users
SET password_hash = '$demo_hash',
    status = 'ACTIVE'
WHERE id = 1;
SQL

exec apache2-foreground
