<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/require-admin.php';
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../config/speed-insights.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Building Preview | PITA Smart Scheduler</title>
    <link rel="icon" href="../img/pita.ico">
    <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.min.css">
    <link rel="stylesheet" href="../css/admin-theme.min.css?v=2">
    <link rel="stylesheet" href="../css/building-preview.css?v=8">
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main building-page">
    <div class="building-heading">
        <div><span class="building-eyebrow">CAMPUS / BUILDING PREVIEW</span><h1>Explore the school</h1><p>Based on your floor layouts. Choose a floor or use top view to see its rooms clearly.</p></div>
        <div class="building-heading-meta">
            <span class="building-stage">Layout preview</span>
            <div class="building-clock" id="buildingClock" data-server-epoch="<?= (int) round(microtime(true) * 1000) ?>" aria-label="Current time in the Philippines">
                <i class="bi bi-clock" aria-hidden="true"></i>
                <div><span class="building-clock-label">PHILIPPINE TIME · PHT</span><time id="buildingClockTime">Loading time…</time><span id="buildingClockDate" class="building-clock-date"></span></div>
            </div>
        </div>
    </div>
    <div class="building-workspace">
        <section class="building-view" aria-label="Interactive building model">
            <div class="building-toolbar">
                <div class="building-floor-tabs" role="group" aria-label="Choose a floor">
                    <button type="button" data-floor="all" aria-pressed="true">All floors</button>
                    <button type="button" data-floor="0" aria-pressed="false">Ground</button>
                    <button type="button" data-floor="1" aria-pressed="false">2nd</button>
                    <button type="button" data-floor="2" aria-pressed="false">3rd</button>
                    <button type="button" data-floor="3" aria-pressed="false">4th</button>
                </div>
                <label class="building-explode"><input id="buildingExplode" type="checkbox" checked> Separate floors</label>
            </div>
            <div class="building-scene" id="buildingScene">
                <svg id="buildingModel" viewBox="0 0 880 720" role="img" aria-label="Four-storey school with classrooms, laboratories, offices, a library, staff spaces, and an AVR. Drag to rotate."></svg>
                <div class="building-scene-caption"><span class="building-dot"></span><span id="buildingViewLabel">Four floors · 24 spaces</span></div>
            </div>
            <div class="building-controls">
                <div class="building-orbit" role="group" aria-label="Building view controls">
                    <button type="button" id="buildingLeft" aria-label="Rotate left">↶</button>
                    <button type="button" id="buildingReset">Reset view</button>
                    <button type="button" id="buildingPlan" aria-pressed="false">Top view</button>
                    <button type="button" id="buildingRight" aria-label="Rotate right">↷</button>
                </div>
                <div class="building-camera">
                    <div class="building-orbit" role="group" aria-label="Zoom building">
                        <button type="button" id="buildingZoomOut" aria-label="Zoom out">−</button>
                        <output id="buildingZoomValue" aria-label="Zoom level">100%</output>
                        <button type="button" id="buildingZoomIn" aria-label="Zoom in">+</button>
                    </div>
                    <label class="building-tilt" for="buildingTilt">Tilt <input id="buildingTilt" type="range" min="15" max="65" step="1" value="33"><output id="buildingTiltValue" for="buildingTilt">33°</output></label>
                </div>
            </div>
            <div class="building-footnote"><span>Drag sideways to rotate · Drag up/down to tilt · Ctrl + mouse wheel to zoom · Tap a room for details</span><span>Sketch-based layout · Approximate dimensions</span></div>
        </section>
        <aside class="building-info" aria-label="Building details">
            <div class="building-detail" aria-live="polite">
                <span class="building-eyebrow" id="buildingDetailFloor">THE BUILDING</span>
                <h2 id="buildingDetailTitle">Four levels. One clear view.</h2>
                <p id="buildingDetailText">Choose a floor to see its room labels, central hallway, front balconies, and stairs. Top view follows the orientation of your sketches.</p>
                <div class="building-detail-note" id="buildingDetailNote">This preview shows spaces only. Live class information comes in the next stage.</div>
            </div>
            <div class="building-room-panel" hidden><h2>Rooms on this floor</h2><div id="buildingRoomList"></div></div>
            <div class="building-drive-note"><i class="bi bi-signpost-split" aria-hidden="true"></i><div><strong>Central hallway</strong><p>A hallway connects the rooms in both wings on every floor. The upper-floor balconies mark the front of the building.</p></div></div>
        </aside>
    </div>
</main>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.min.js?v=2"></script>
    <script src="../js/building-preview.js?v=29"></script>
</body>
</html>
