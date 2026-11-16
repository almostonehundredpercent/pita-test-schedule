# Smart Class Scheduling System

PHP web app for managing academic schedules, classrooms, instructors, subjects, sections, and conflicts.


## Scheduling workflow

1. Use the admin pages to maintain the active academic year and semester, sections, program subject mappings, instructors, rooms, instructor availability, and available time slots.
2. Open **Generate and Publish** from the Scheduling menu. Choose a period, assign an active instructor to every course in each active section, and generate a draft. The generator uses subject lecture and laboratory hours, room type and capacity, instructor availability, and time slots.
3. Review draft classes and the conflict report. Resolve instructor, room, section, or availability conflicts, then approve the period.
4. Publish approved classes. Only published schedules appear in instructor and student portals.
5. Instructors can submit a schedule change request from their portal. An administrator reviews requests; accepted room/time changes are checked for availability, capacity, and conflicts.

Creating or editing a class in the manual schedule editor returns it to draft. Drafts can be regenerated only when selected explicitly. Approved or published periods are protected from regeneration.


## Deploy a test copy on Render with Supabase

1. Create a Supabase project on the Free plan.
2. In the Supabase Dashboard, open **Connect** and choose **Session pooler**. Render's outbound network is IPv4-only, so use the session-pooler host, port, database, and username shown there.
3. Download the database root certificate from **Database Settings → SSL Configuration**.
4. In Render, set `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER`, and `PGPASSWORD` to the Session pooler connection values.
5. Add the downloaded certificate in Render under **Environment → Secret Files** with the filename `supabase-root.crt`. The service uses `PGSSLROOTCERT=/etc/secrets/supabase-root.crt` and `PGSSLMODE=verify-full`.
6. Set `DEMO_ADMIN_PASSWORD` to the test admin password, then deploy the `supabase-postgres` branch.

On first startup with an empty Supabase database, the app imports `database/supabase.sql`, clears the sample activity log, and initializes the demo administrator. On each startup it synchronizes the admin password from `DEMO_ADMIN_PASSWORD`. Existing data in the old Render database is not copied automatically; export and migrate it separately if you need to keep it.

The Supabase Free plan includes a 500 MB database and may pause projects after one week of inactivity. Review the current plan limits before using the app for ongoing records. Do not deploy real student or staff data to this public test service.

## Run in XAMPP

1. Import `database/smart_class_scheduling.sql` into a MariaDB database named `smart_class_scheduling`.
2. Keep `DB_DRIVER=mysql` and the local `DB_*` values in `.env.example`, or set the environment variables directly.
3. Start Apache and MySQL, then open the project through localhost.

## Docker

The Render image contains no database server. Set Supabase `PG*` values, mount the Supabase root certificate, and set `DEMO_ADMIN_PASSWORD` before starting the container. Never commit a filled-in `.env` file.
