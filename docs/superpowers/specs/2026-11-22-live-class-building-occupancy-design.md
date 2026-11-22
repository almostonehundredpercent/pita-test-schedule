# Live class occupancy in the student building model

## Intent

Show which rooms have a class in progress on the student dashboard's 3D building model, using the published schedule and Philippines local time. Make the signed-in student's own active class easier to spot.

## Selected approach

Use the existing model and its room details panel. Highlight all rooms with a published class in progress, and give the signed-in student's own active class a distinct highlight and text label. Selecting a room shows its active class details in the existing panel. Do not add a separate current-classes list.

The other considered approach was to add a second panel listing every active class. It would make many simultaneous classes easier to scan, but duplicates information already available by selecting a room and expands the layout. The model-plus-existing-panel approach was selected to keep this focused and compact.

## Behavior and data

- Use schedules in the active academic year and semester with status `PUBLISHED`; drafts and pending schedules are not visible to students.
- Include campus schedules for room occupancy, and identify which active entries belong to the signed-in student's timetable.
- Determine the weekday and current time in `Asia/Manila`. A class is active when its start time is inclusive and its end time is exclusive. Recalculate every minute and when the page becomes visible again.
- Keep existing floor selection, rotation, zoom, tilt, top view, and room selection behavior.
- Selecting an occupied room displays its class, section, instructor, room, and time in the existing details panel. If no class is active there, keep the normal room details.
- Refreshing the page loads schedule edits or newly published schedules; the minute-by-minute update handles classes starting or ending while the page is open.

## Room mapping and visual treatment

The current SVG model hardcodes 24 named spaces and has no database room IDs. Match existing spaces to scheduled rooms by canonical room code, including the current Lab A/Lab B aliases. Add model slots for schedulable room codes that are missing from the model, on their database floor, while preserving the central hallway, stairs, balconies, and current navigation controls. New geometry remains approximate, consistent with the existing model note.

Use a clear occupied outline/fill and an explicit “In class now” label. Give the student's own active room a second, distinct treatment and “Your class” label so status does not rely on color alone. Do not mark a different room as a substitute for an unmapped schedule room.

## Constraints and edge handling

- No new libraries or changes to schedule generation, publishing, or conflict checking.
- A room without a usable floor assignment must not be placed on an invented floor; report it as unmapped in the existing details note until its room record is corrected.
- If a room has more than one active schedule row, show all active class details for that room.
- The shared building script also runs in the admin preview; live occupancy data must be opt-in so the admin's existing preview and Philippine clock keep working unchanged.
