# Building preview implementation plan

Goal: Provide an interactive generic four-storey model for layout review.

Scope: 14 spaces only. Ground: two labs separated by a central vehicle passage. Second: five classrooms. Third: AVR and library. Fourth: five classrooms. Room names are illustrative; this stage does not link database rooms or show class occupancy.

Architecture: An authenticated admin preview uses the shared header and sidebar. A dependency-free SVG renderer projects three-dimensional room geometry, with rotation, floor isolation, exploded view, and room selection. Room details are also available through ordinary buttons.

- [ ] Add building-preview.php and navigation entry.
- [ ] Add responsive light/dark styling and model controls.
- [ ] Build geometry, projection, floor isolation, rotation, and accessible selection.
- [ ] Check PHP/JavaScript syntax and inspect the deployed model in the built-in browser.

Review focus: all 14 spaces appear; passage remains open; floor isolation shows the correct count; rotation distinguishes click from drag; narrow screens retain usable controls.
