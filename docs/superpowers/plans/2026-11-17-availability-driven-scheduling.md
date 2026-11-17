# Availability-Driven Scheduling Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Generate a complete conflict-free draft schedule for the active school period from curriculum, student enrollment, instructor/room availability, and room capacity while reducing student campus days and idle gaps.

**Architecture:** Add a pure PHP bounded global search optimizer and preserve PHP/PDO as the application runtime. Add registration type, room availability, and recurring student-to-schedule links; expose the existing instructor availability and student course data to generation. The admin workflow supplies normalized demands/resources to the optimizer and persists only a complete conflict-free draft.

**Tech Stack:** PHP 8.2, PDO (PostgreSQL on Render and MySQL local schema), Apache, existing Bootstrap admin pages, standalone PHP assertions for unit tests.

**Spec:** `docs/superpowers/specs/2026-11-17-availability-driven-scheduling-design.md`

## Global Constraints

- Generated schedules stay DRAFT until administrator approval.
- Years 1–3 A/C sections use Monday/Wednesday/Friday; B/D sections use Tuesday/Thursday/Saturday. Fourth-year lab courses use T/Th/S, and lecture-only blocks use M/W/F.
- Years 1–3 use one-hour meetings. Fourth-year blocks derive from combined subject hours; lab-bearing 3-hour courses use two matching 90-minute sessions, while a 3-hour capstone uses one 3-hour block.
- Variable blocks can start every 30 minutes inside continuous available-time windows, including evening and Saturday availability.
- Instructor, room, section, and irregular-student overlaps are hard constraints.
- Room availability, room type, and capacity are hard constraints.
- Search is bounded and must report unscheduled demands instead of claiming success.
- Preserve PostgreSQL Render deployment and MySQL schema compatibility.

## Review Focus

- A resource with no availability rows remains unrestricted, matching existing instructor semantics; test no-availability behavior.
- A partially available window must contain the entire meeting; test exact-boundary fit and window overlap rejection.
- Two individually eligible students can still create a shared irregular-student conflict; test shared-student overlap.
- A section above all compatible room capacities must fail with a course-specific unscheduled reason; test capacity exhaustion.
- Search exhaustion must not persist or report a partial schedule as complete; test impossible demand results.

---

### Task 1: Pure scheduling optimizer

**Files:**
- Create: `admin/schedule_optimizer.php`
- Create: `tests/schedule_optimizer_test.php`

**Interfaces:**
- Consumes normalized `demands`, `instructors`, `rooms`, `slots`, `availability`, and `existing` arrays.
- Produces `['complete' => bool, 'placements' => [...], 'unplaced' => [...], 'score' => int, 'summary' => [...]]`.
- Export `optimizeSchedule(array $input, int $budgetMs = 2500): array` and `scheduleCandidateFits(array $candidate, array $state): bool`.

- [ ] Write a failing test for room/instructor/section overlap rejection and capacity/type rejection.
- [ ] Run `php tests/schedule_optimizer_test.php`; expected: FAIL because optimizer functions do not exist.
- [ ] Implement normalized candidate eligibility and hard-constraint checks in `admin/schedule_optimizer.php`.
- [ ] Run the test command; expected: PASS with all hard-constraint assertions.
- [ ] Add failing tests for M/W/F versus T/Th/S day groups, 1h/2h duration, availability windows, and shared irregular student conflicts.
- [ ] Run the test command; expected: FAIL on the missing cases.
- [ ] Implement bounded randomized-restart/backtracking search with deterministic seed, MRV demand ordering, load balancing, day-count and gap scoring, and explicit unplaced reasons.
- [ ] Run the test command; expected: PASS, complete feasible fixtures have zero hard conflicts; impossible fixtures return `complete=false`.
- [ ] Commit `feat: add bounded schedule optimizer`.

### Task 2: Persist scheduling inputs and student meeting links

**Files:**
- Modify: `database/supabase.sql`
- Modify: `database/smart_class_scheduling.sql`
- Modify: `docker/entrypoint.sh`
- Create: `database/migrations/2026-11-17-scheduling-inputs.sql`

**Interfaces:**
- Add `student_registrations.enrollment_type` (`REGULAR`/`IRREGULAR`, default `REGULAR`).
- Add `room_availability` weekly available/unavailable windows keyed to room.
- Add `schedule_enrollment_assignments` linking each subject enrollment to every recurring schedule meeting.

- [ ] Add schema assertions/migration validation notes for both database drivers and idempotent PostgreSQL startup migration.
- [ ] Run schema checks against a clean schema and an existing schema; expected: new fields/tables exist and a second migration run changes nothing.
- [ ] Implement PostgreSQL startup migration and matching PostgreSQL/MySQL fresh-install schema.
- [ ] Run schema checks again; expected: all definitions and foreign keys are present and migration is idempotent.
- [ ] Commit `feat: persist schedule enrollment and room availability`.

### Task 3: Capture room availability and registration type

**Files:**
- Modify: `admin/rooms.php`
- Modify: `admin/subject-enrollment.php`
- Modify: `admin/student-registration.php`
- Create: `admin/room-availability.php`

**Interfaces:**
- Room availability uses weekly day/start/end and AVAILABLE/UNAVAILABLE rows.
- Regular/irregular choice is stored on the registration for the selected academic period.
- Existing section and curriculum enrollment rules remain intact.

- [ ] Write request-level validation tests for invalid windows and enrollment type values.
- [ ] Run targeted test command; expected: FAIL for missing persistence/validation.
- [ ] Add admin forms/actions with CSRF checks, overlap validation, and accessible links from room/registration pages.
- [ ] Run targeted test command and `php -l` on changed PHP pages; expected: PASS.
- [ ] Commit `feat: manage room availability and enrollment type`.

### Task 4: Build whole-period demands from curriculum and enrollments

**Files:**
- Create: `admin/schedule_optimizer_data.php`
- Modify: `admin/schedule-workflow.php`
- Test: `tests/schedule_optimizer_data_test.php`

**Interfaces:**
- `loadScheduleOptimizationInput(PDO $pdo, int $yearId, int $semesterId): array` returns normalized demands and resource constraints for the optimizer.
- Regular enrollment uses section curriculum; irregular enrollment uses registered student subject enrollments and links students to eligible section offerings.
- Eligible instructors are active instructors, department-matched first, filtered by availability; eligible rooms use course room type and enrolled headcount, falling back to section capacity when no registration count exists.

- [ ] Write failing data-loader tests for active curriculum demand, irregular enrolled courses, department preference, headcount capacity, and missing curriculum.
- [ ] Assert `ceil(lecture_hours)` CLASS and `ceil(laboratory_hours)` LAB meetings with 1h duration for years 1–3; assert workload-based fourth-year recurrence and mixed weekdays; irregular registrations can select any active same-program, same-period eligible offering.
- [ ] Run targeted test command; expected: FAIL because loader is absent.
- [ ] Implement prepared queries and normalization without database queries inside the optimizer search loop.
- [ ] Run targeted test command; expected: PASS and no N+1 availability lookups.
- [ ] Commit `feat: load whole-school scheduling constraints`.

### Task 5: Replace manual first-fit generation with optimizer output

**Files:**
- Modify: `admin/schedule-workflow.php`
- Modify: `admin/schedule_conflict_helper.php`
- Test: `tests/schedule_generation_test.php`

**Interfaces:**
- The generation POST uses selected academic period and `replace_drafts` as before; per-course instructor selectors are removed.
- In one transaction, only a complete schedule is inserted as DRAFT, each enrollment is linked to every weekly meeting, history is recorded, and conflicts are synchronized.
- Existing approved/published periods remain protected.

- [ ] Write failing integration tests for automatic instructor/room assignment, draft-only persistence, all-meeting student links, and rollback on an impossible demand.
- [ ] Assert failed generation writes no replacement rows and rolls back a selected draft replacement; unplaced demand output includes blocker categories.
- [ ] Run targeted test command; expected: FAIL on manual-assignment/partial-schedule behavior.
- [ ] Integrate optimizer, remove required per-course instructor assignment, persist meetings and enrollment links transactionally, and retain explicit replacement guard.
- [ ] Run targeted test command; expected: PASS with no partial writes on infeasible generation.
- [ ] Commit `feat: generate schedules automatically from availability`.

### Task 6: Explain results and verify admin workflow

**Files:**
- Modify: `admin/schedule-workflow.php`
- Modify: `README.md`
- Test: `tests/schedule_workflow_summary_test.php`

- [ ] Write failing UI-summary tests for complete optimized result, objective summary, fallback capacity assumptions, and actionable infeasibility reasons.
- [ ] Run targeted test command; expected: FAIL because result summary is absent.
- [ ] Add generated summary (meetings, sections covered, days/gap score, resources used), constraint-specific blockers, and notes for section-capacity fallback.
- [ ] Run all `tests/*_test.php` scripts and `php -l` on every changed PHP file; expected: all checks pass.
- [ ] Update README with availability inputs, regular/irregular behavior, optimization priorities, and draft-only publication workflow.
- [ ] Commit `feat: explain optimized schedule results`.

