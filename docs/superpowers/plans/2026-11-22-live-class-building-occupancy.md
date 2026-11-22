# Live Class Building Occupancy Implementation Plan

> **For agentic workers:** Implement natively in this session. No subagents.

**Goal:** Show current published classes on the student building model in Philippine time, with the signed-in student's class highlighted distinctly.

**Architecture:** The student page will provide current-period published campus schedules, the student's schedule IDs, room inventory, and a server-time anchor as JSON. The existing building renderer will match rooms by canonical room code, add missing room spaces only when a floor is known, and refresh occupancy each minute and when the page becomes visible. The shared renderer remains opt-in; the admin preview receives no occupancy payload and keeps its existing behavior.

**Tech Stack:** PHP, PostgreSQL-compatible PDO, vanilla JavaScript, SVG, existing CSS.

**Spec:** `docs/superpowers/specs/2026-11-22-live-class-building-occupancy-design.md`

## Global Constraints

- Use only schedules in the active academic year and semester whose status is `PUBLISHED`.
- Calculate the current weekday and time in `Asia/Manila`; class start is inclusive and class end is exclusive.
- Refresh occupancy every minute and when the page becomes visible again.
- Keep floor selection, rotation, zoom, tilt, top view, and room selection working.
- Keep the existing room details panel; do not add a separate current-classes panel.
- Add missing room slots only when their floor can be determined; never place a room on an invented floor.
- Keep the shared admin preview unchanged when no student occupancy payload is present.

## Review Focus

- Philippine weekday/time around the minute boundary — occupancy refresh must switch exactly when the class starts/ends.
- Database room codes with `R###` and `LAB01`/`LAB02` aliases — they must map to the canonical model space.
- Missing or ambiguous floor values — do not render the room on a guessed floor and disclose the unmapped code in the existing details note.
- Multiple active classes assigned to one room — show all entries in that room's details.
- Admin preview without student data — render its static model and clock as before.

---

### Task 1: Provide student occupancy data

**Files:**
- Modify: `student/dashboard.php`

**Interfaces:**
- Consumes: active period IDs and the existing student schedule rows.
- Produces: JSON `#buildingOccupancyData` with `serverEpochMs`, `rooms`, `schedules`, and `ownScheduleIds`.

- [x] Query room inventory and all published schedules for the active period, including section, subject, instructor, canonical room code input, weekday, and time range.
- [x] Match the existing student's published schedule IDs and safely serialize the payload with JSON_HEX flags.
- [x] Add a Philippine-time readout to the existing building scene caption and load the readable renderer with a cache-busted URL.

### Task 2: Extend the model and render live occupancy

**Files:**
- Modify: `js/building-preview.js`
- Modify: `css/student-dashboard.css`
- Modify: `student/dashboard.php` (cache-busted stylesheet reference)

**Interfaces:**
- Consumes: optional `#buildingOccupancyData` from Task 1.
- Produces: canonical room mapping, deterministic added room slots for recognized floors, “In class now”/“Your class” model labels, and active class details in the existing details panel.

- [x] Normalize room codes to match numeric model rooms and the Lab A/Lab B aliases.
- [x] Append unmatched database rooms to their assigned floor using rear extension slots, extending the floors/hallway as needed while preserving the existing wings, stairs, and hall.
- [x] Keep the student page on the readable source renderer; the existing minified renderer remains in use by the admin preview.
- [x] Omit rooms with unknown floors and surface their codes in the existing detail note.
- [x] Determine active rows with `Intl.DateTimeFormat(..., { timeZone: 'Asia/Manila' })`; refresh every minute and on visibility return.
- [x] Highlight every active published room; give rooms containing the student's active schedule a distinct fill/outline and explicit label.
- [x] Selecting an occupied room lists every active class's section, subject, instructor, room, and time in the existing details panel.
- [x] Keep all occupancy logic conditional on the optional payload.

### Task 3: Static validation

**Files:**
- Validate: `student/dashboard.php`
- Validate: `js/building-preview.js`

- [x] Run PHP syntax validation on `student/dashboard.php`.
- [x] Run JavaScript syntax validation on `js/building-preview.js`.
- [x] Inspect the final diff for accidental changes to schedule generation, publishing, conflict checking, and admin preview markup.
