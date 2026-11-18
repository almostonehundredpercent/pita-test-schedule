# Building preview implementation plan

Goal: Provide an interactive four-storey model for layout review, updated to the user's November 18 floor sketches.

Scope: The detailed sketches supersede the earlier generic 14-space layout. Model 24 named spaces, with approximate dimensions. Ground: 101, Lab B, Cashier on the left; Lab A and Office on the right. Second: 203, 202, 201 on the left; Engineering Lab, 204, 205, 206 on the right. Third: AVR and Teacher Lounge on the left; Teacher CR, Library, President Office on the right. Fourth: 505, 506, SO Office on the left; 504, 503, 502, 501 on the right. Preserve the sketch's 500-series numbering on floor four. This stage does not link database rooms or show class occupancy.

Layout: Front is the bottom of each sketch. Keep a car-width central passage on the ground floor, a central hallway above it, and front balconies on the upper floors. A left-wing stairwell between the middle and front rooms uses two parallel flights joined by a landing. The third-floor unlabeled strip is interpreted as the aligned stairwell. Add an overhead view for checking the plan; keep rotation, floor isolation, and room selection.

Architecture: An authenticated admin preview uses the shared header and sidebar. A dependency-free SVG renderer projects three-dimensional room geometry, with rotation, floor isolation, exploded view, and room selection. Room details are also available through ordinary buttons.

- [ ] Add building-preview.php and navigation entry.
- [ ] Add responsive light/dark styling and model controls.
- [ ] Build geometry, projection, floor isolation, rotation, and accessible selection.
- [ ] Check PHP/JavaScript syntax and inspect the deployed model in the built-in browser.

Review focus: all 24 spaces appear; passage remains open; floor isolation shows counts 5/7/5/7; top view matches each sketch; rotation fits within the scene; selection details clear when changing floors; narrow screens retain usable controls.
