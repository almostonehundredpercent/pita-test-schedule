# Availability-Driven Whole-School Scheduling

## Intent

Replace the spreadsheet-like, manually assigned schedule workflow with a draft generator that schedules the active school period from curriculum, student enrollment, instructor availability, room availability, room capacity, and available time slots. The aim is to make manual placement unnecessary while keeping an administrator in control of review and publication.

## Goals

- Generate a complete draft across active curriculum sections without requiring an instructor choice for every course.
- Persist whether each registration is regular or irregular. Regular registrations follow their section curriculum; irregular registrations use their individually selected subjects.
- Enforce hard constraints: instructor availability, room availability/type/capacity, section overlap, instructor overlap, room overlap, and conflicts for an irregular student enrolled in multiple subjects.
- Keep alternating section day groups: A/C use Monday/Wednesday/Friday and B/D use Tuesday/Thursday/Saturday.
- Preserve the agreed meeting lengths: years 1–3 use one-hour meetings; year 4 uses two-hour meetings. Subject lecture/lab hours determine meeting frequency and room type.
- Prefer fewer campus days for students and compact daily timetables with fewer idle gaps, while avoiding impractically long days.
- Return actionable reasons when constraints make one or more courses impossible to place; never quietly treat an incomplete schedule as a successful whole-school result.
- Leave generated meetings in DRAFT until an administrator reviews and approves them.

## Non-goals

- Replacing curriculum, subject, program, or section maintenance.
- Automatically publishing a generated timetable.
- Importing or converting historical Excel workbooks in this change.
- Claiming a mathematically optimal solution; the selected bounded search returns the best complete conflict-free result found within its search budget.

## Constraints and current behavior

- The application is PHP 8.2 with PDO and supports PostgreSQL on Render and MySQL locally.
- `admin/schedule-workflow.php` currently requires a manual instructor selection, then greedily takes the first feasible slot and room.
- Instructor availability already has available/unavailable weekly periods. Empty availability means no restriction.
- Room capacity is compared to section capacity today, but rooms have no weekly availability records.
- `subject-enrollment.php` accepts REGULAR/IRREGULAR when selecting subjects but does not persist the value on a registration.
- `student_subject_enrollments.schedule_id` can point to only one meeting, so a link table is needed to associate a student's course enrollment with all recurring weekly meeting rows.
- Existing approved/published schedules must remain protected; generation is draft-only and period-scoped.

## Approaches considered

1. Keep first-fit placement and add more filters. Lowest implementation cost, but it cannot optimize a whole period, automatically balance instructor assignments, or deliberately reduce student campus days.
2. Add a bounded global PHP constraint optimizer to the existing application. It can search complete timetable candidates, enforce hard constraints, and score student campus days/gaps without another Render service or a new runtime. Search time is bounded and optimality is not guaranteed.
3. Add a dedicated external optimization service. It can use a specialized solver, but adds deployment, networking, and operational dependencies that are not justified for the current single-app test deployment.

## Selected approach

Use a bounded whole-period PHP optimizer integrated with the existing draft workflow. Build course meeting demands from active curriculum and registrations, sort the most constrained demands first, try feasible instructor/room/time combinations, then compare complete schedules using a deterministic score. Hard constraints are never traded for a better score. The score first reduces student attendance days, then reduces idle gaps and spreads load within a reasonable daily-hours bound. Instructor assignment prefers department matches and lower existing workload. Room assignment prefers the smallest room that still fits the expected headcount and required type. Candidate alternatives are bounded per time window to keep whole-school search practical, so failure to find a complete solution may reflect search limits as well as genuinely incompatible constraints; no partial draft is persisted.

Use registration enrollment type and section membership to model regular cohorts. For irregular students, use selected subject enrollments and preassign each enrollment to the least-loaded eligible same-program offering (favoring their registered section when eligible); all weekly meetings of that offering are linked through a new enrollment-to-meeting table so student conflicts and capacity can be checked across the full week.

Persist room availability using the same weekly available/unavailable windows pattern as instructor availability. On migrated databases, add the columns/tables idempotently at container startup; include matching definitions in the fresh PostgreSQL and MySQL schemas. Admin forms expose regular/irregular type, room availability, and student course registrations. Existing instructor availability remains the source for instructor constraints.

## Decisions left to the builder

- Use a deterministic MRV backtracking search with a strict run budget; it returns the best complete schedule found and does not claim a global optimum.
- Where actual enrolled headcount exists, use it for room capacity. Otherwise use section capacity and include the assumption in the generated summary.
- Keep time-slot availability as the institution's master calendar; room availability and instructor availability further restrict it.
- Keep the old manual schedule editor as an exception path for administrators, but make the generator the primary workflow.

## Builder calls from design review

- Convert each course's lecture hours and laboratory hours to `ceil(hours)` recurring weekly meetings of the corresponding type, preserving the current generator's frequency convention. Each meeting is one hour for years 1–3 and two hours for year 4; lab meetings require a lab room.
- Match an irregular student's enrolled subject to active offerings in that student's registered program and academic period, across eligible year levels. Preassign the enrollment to the least-loaded eligible section, reserve seats against its enrolled headcount, and link it to every recurring meeting for that offering.
- If no complete solution is found within the search budget, write no replacement schedule. Return unplaced courses with blocker categories; a transaction rollback preserves any prior drafts that were selected for replacement.
- A room with no availability rows is unrestricted, matching instructor availability and allowing existing rooms to be used without first adding redundant open windows.

