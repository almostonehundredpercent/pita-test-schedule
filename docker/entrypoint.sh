#!/usr/bin/env bash
set -Eeuo pipefail

: "${PORT:=10000}"
: "${DB_NAME:=smart_class_scheduling}"
: "${DB_USER:=pita_app}"
: "${DB_PASSWORD:?Set DB_PASSWORD}"
: "${DEMO_ADMIN_PASSWORD:?Set DEMO_ADMIN_PASSWORD}"

# Render routes traffic to the port supplied through PORT.
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ ! -d /var/lib/mysql/mysql ]; then
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql
fi
mkdir -p /run/mysqld
chown mysql:mysql /run/mysqld /var/lib/mysql
service mariadb start

for attempt in $(seq 1 40); do
    if mariadb-admin --protocol=socket ping --silent >/dev/null 2>&1; then
        break
    fi
    if [ "$attempt" -eq 40 ]; then
        echo "MariaDB did not become ready." >&2
        exit 1
    fi
    sleep 1
done

# Render generates alphanumeric values for these secrets.
mariadb -u root <<SQL
CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

has_users="$(mariadb -u root --batch --skip-column-names "$DB_NAME" -e "SHOW TABLES LIKE 'users';" 2>/dev/null || true)"
if [ -z "$has_users" ]; then
    mariadb -u root "$DB_NAME" < /var/www/html/database/smart_class_scheduling.sql

    # Replace the local admin account and erase local activity history from the
    # uploaded snapshot before the public test instance starts.
    demo_hash="$(DEMO_ADMIN_PASSWORD="$DEMO_ADMIN_PASSWORD" php -r 'echo password_hash(getenv("DEMO_ADMIN_PASSWORD"), PASSWORD_DEFAULT);')"
    mariadb -u root "$DB_NAME" <<SQL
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

# Keep the demo admin password in sync with Render's environment setting on
# every startup. This lets the owner reset a forgotten test password without
# deleting the rest of the test database.
demo_hash="$(DEMO_ADMIN_PASSWORD="$DEMO_ADMIN_PASSWORD" php -r 'echo password_hash(getenv("DEMO_ADMIN_PASSWORD"), PASSWORD_DEFAULT);')"
mariadb -u root "$DB_NAME" <<SQL
UPDATE users
SET password_hash = '$demo_hash',
    status = 'ACTIVE'
WHERE id = 1;
SQL

exec apache2-foreground
