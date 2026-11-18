<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/require-admin.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Building Preview | PITA Smart Scheduler</title>
    <link rel="icon" href="../img/pita.ico">
    <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/style.css">
    <link rel="stylesheet" href="../css/admin-theme.css">
    <link rel="stylesheet" href="../css/building-preview.css?v=2">
</head>
<body>
<?php include __DIR__ . '/includes/admin-header.php'; ?>
<main id="main" class="main building-page">
    <div class="building-heading">
        <div><span class="building-eyebrow">CAMPUS / BUILDING PREVIEW</span><h1>Explore the school</h1><p>A first look at the building. Choose a floor or tap a room to explore.</p></div>
        <span class="building-stage">Layout preview</span>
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
                <svg id="buildingModel" viewBox="0 0 880 720" role="img" aria-label="Four-storey school with two labs, ten classrooms, an AVR and a library. Drag to rotate."></svg>
                <div class="building-scene-caption"><span class="building-dot"></span><span id="buildingViewLabel">Four floors · 14 spaces</span></div>
                <div class="building-orbit" role="group" aria-label="Rotate building">
                    <button type="button" id="buildingLeft" aria-label="Rotate left">↶</button>
                    <button type="button" id="buildingReset">Reset view</button>
                    <button type="button" id="buildingRight" aria-label="Rotate right">↷</button>
                </div>
            </div>
            <div class="building-footnote"><span>Drag to rotate · Tap a room for details</span><span>Generic model · Room locations are provisional</span></div>
        </section>
        <aside class="building-info" aria-label="Building details">
            <div class="building-detail" aria-live="polite">
                <span class="building-eyebrow" id="buildingDetailFloor">THE BUILDING</span>
                <h2 id="buildingDetailTitle">Four levels. One clear view.</h2>
                <p id="buildingDetailText">Explore the proposed layout before connecting it to class schedules.</p>
                <div class="building-detail-note" id="buildingDetailNote">This preview shows spaces only. Live class information comes in the next stage.</div>
            </div>
            <div class="building-room-panel"><h2>Inside the building</h2><div id="buildingRoomList"></div></div>
            <div class="building-drive-note"><i class="bi bi-car-front" aria-hidden="true"></i><div><strong>Drive-through ground floor</strong><p>A wide, open central passage runs between the two laboratories.</p></div></div>
        </aside>
    </div>
</main>
<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../js/main.js"></script>
<script src="../js/building-preview.js?v=2"></script>
</body>
</html>
