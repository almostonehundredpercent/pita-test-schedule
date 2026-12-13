# Smart Class Scheduling System

PHP web app for managing academic schedules, classrooms, instructors, subjects, sections, and conflicts.


## Scheduling workflow

1. Maintain the active academic year and semester, section curriculum mappings, instructor records and availability, room capacity and availability, and the institution's available time slots. Every active section needs an active curriculum mapping before a whole-school draft can be generated.
2. Register each student as regular or irregular. Regular students are scheduled with their section curriculum; irregular students are scheduled into same-program offerings for their enrolled subjects. The generator assigns instructors automatically, preferring department matches, and assigns the smallest compatible room that fits actual enrollment (or section capacity when no roster exists).
3. Open **Generate and Publish** from the Scheduling menu and generate a draft. The bounded optimizer avoids instructor, room, section, and student overlaps; follows section day groups (A/C on M/W/F, B/D on T/Th/S) for years 1–3; and uses each fourth-year subject's weekly workload to make variable blocks. Following the supplied fourth-year example, a three-hour course with lab hours gets two matching 90-minute T/Th/S meetings, while a three-hour lecture-only capstone gets one three-hour M/W/F block. Blocks can start on half-hour increments inside continuous institution availability, including evening and Saturday periods. The optimizer also tries to reduce student attendance days and long gaps. When a complete schedule cannot be found, it reports the blocking constraints and preserves the previous draft.
4. Review the whole-school draft and conflict report, then approve the period.
5. Publish approved classes. Only published schedules appear in instructor and student portals.
6. Instructors can submit a schedule change request from their portal. An administrator reviews requests; accepted room/time changes are checked for availability, capacity, and conflicts.

Creating or editing a class in the manual schedule editor returns it to draft. Drafts can be regenerated only when selected explicitly. Approved or published periods are protected from regeneration.

## Student account verification

Students can create an account by entering a student number and their login details. Multiple accounts may claim the same number while it is unverified. The first account to upload matching front and back ID photos and match the active official roster is verified and linked. Other pending claims for that number are rejected and disabled; the verified number is blocked from future account creation. Images are processed temporarily and not saved; email is optional and is not used for verification. Add the school's official roster in **Students** for accounts to verify against.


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

