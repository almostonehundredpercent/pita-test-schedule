# Smart Class Scheduling System

PHP and MariaDB web app for managing academic schedules, classrooms, instructors, subjects, sections, and conflicts.

## Deploy a test copy on Render

1. In Render, create a Blueprint from the `render-test-deploy` branch of this repository.
2. Render reads `render.yaml`, builds the Docker image, and deploys the app.
3. Open the generated `onrender.com` URL. Sign in with username `admin`; the generated password is in the service's Environment settings under `DEMO_ADMIN_PASSWORD`.

The test deployment starts with the SQL schema and baseline academic records. It replaces the snapshot's administrator with a demo account and clears its activity log before serving requests. On every startup, the demo admin password is synchronized from `DEMO_ADMIN_PASSWORD`, so changing that Render environment value resets the admin login without deleting schedules or other records. Do not deploy real student or staff data to this public test service.

This Blueprint uses Render's Free web service tier and an in-container MariaDB database so the existing MySQL application can run without a schema rewrite. The test database uses the service's ephemeral filesystem: edits are usable during testing but can be lost when the service restarts, spins down, or redeploys. Render Free services also spin down after inactivity. Use a persistent database and storage plan before relying on the app for ongoing records.

## Run in XAMPP

1. Import `database/smart_class_scheduling.sql` into a MariaDB database named `smart_class_scheduling`.
2. Keep the default local values in `config/database.php`, or set the `DB_*` environment variables.
3. Start Apache and MySQL, then open the project through localhost.

## Docker environment

Set `DB_PASSWORD` and `DEMO_ADMIN_PASSWORD` to private values before starting the container. The initial container startup imports the SQL dump, clears imported activity history, and creates the demo administrator. Never commit a filled-in `.env` file.
