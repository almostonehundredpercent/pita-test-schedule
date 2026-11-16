# Smart Class Scheduling System

PHP and MariaDB web app for managing academic schedules, classrooms, instructors, subjects, sections, and conflicts.

## Deploy a test copy on Render with Aiven MySQL

1. Create an Aiven for MySQL service and wait until it is available.
2. In Aiven, copy the service hostname, port, database name, username, and password. Download the service CA certificate from its Overview page.
3. In Render, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` to the Aiven connection values. The starter database can be `defaultdb`.
4. Add the downloaded certificate in Render under **Environment → Secret Files** with the filename `aiven-ca.pem`. Set `DB_SSL_CA_FILE=/etc/secrets/aiven-ca.pem`.
5. Set `DEMO_ADMIN_PASSWORD` to the test admin password and deploy the `aiven-external-db` branch.

The app connects to Aiven over TLS and verifies the server certificate. On the first connection to an empty database, it imports the project SQL schema and baseline records, clears the imported activity log, and initializes the demo administrator. On each startup, the administrator password is synchronized from `DEMO_ADMIN_PASSWORD`. Existing records in another database are not copied automatically; export and import them separately if you need them.

Aiven plan availability and pricing depend on the account and selected tier. Review the displayed price before creating the service. Do not deploy real student or staff data to this public test service.

## Run in XAMPP

1. Import `database/smart_class_scheduling.sql` into a MariaDB database named `smart_class_scheduling`.
2. Keep the default local values in `config/database.php`, or set the `DB_*` environment variables.
3. Start Apache and MySQL, then open the project through localhost.

## Docker environment

Set the Aiven `DB_*` values, mount the Aiven CA certificate at the configured `DB_SSL_CA_FILE` path, and set `DEMO_ADMIN_PASSWORD` to a private value before starting the container. Never commit a filled-in `.env` file.
