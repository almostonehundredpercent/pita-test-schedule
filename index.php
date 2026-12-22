<?php
if (PHP_SAPI !== 'cli' && getenv('PITA_PROFILE_REQUESTS') === '1') {
    require_once __DIR__ . '/config/request-timing.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/config/deployment-meta.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Plan class schedules and check for clashes at Polytechnic Institute of Tabaco.">
    <title>Smart Class Scheduling | Polytechnic Institute of Tabaco</title>
    <link rel="icon" href="/img/pita.ico">
    <link rel="apple-touch-icon" href="/img/pita-optimized.png">
    <link rel="stylesheet" href="/css/ibm-plex-sans-v23.css">
    <link rel="stylesheet" href="/css/public-pages.css?v=5">
</head>
<body id="home">
<?php require __DIR__ . '/includes/public-header.php'; ?>
<main class="public-container">
    <section class="public-section">
        <h1>Make class schedules in one place.</h1>
        <p>This website helps you plan which class, teacher and room go together. It tells you if two classes are trying to use the same teacher or room at the same time.</p>
        <div class="public-actions">
            <a class="public-button public-primary" href="/login">Log in</a>
            <a class="public-button" href="#how">See how it works</a>
        </div>
    </section>
    <section class="public-section" id="how">
        <h2>How it works</h2>
        <ol class="public-steps" role="list">
            <li><span aria-hidden="true">1</span><div><h3>Add your information</h3><p>Put in your teachers, rooms, subjects and class sections.</p></div></li>
            <li><span aria-hidden="true">2</span><div><h3>Make the schedule</h3><p>The system builds a weekly timetable for you. You can change anything.</p></div></li>
            <li><span aria-hidden="true">3</span><div><h3>Check and share</h3><p>It warns you about clashes. When it looks good, publish it and print it.</p></div></li>
        </ol>
    </section>
    <section class="public-section">
        <h2>What you get</h2>
        <div class="public-benefits">
            <div><h3>No double bookings</h3><p>You get a warning before two classes clash.</p></div>
            <div><h3>Faster work</h3><p>Reuse the same teachers, rooms and subjects every term.</p></div>
            <div><h3>One schedule for everyone</h3><p>Everyone sees the latest approved timetable.</p></div>
        </div>
    </section>
    <section class="public-section">
        <h2>Who can log in?</h2>
        <p>Only scheduling administrators can log in. Need an account? Email the school at <a href="mailto:<?= $publicContactEmail ?>"><?= $publicContactEmail ?></a>.</p>
        <div class="public-actions"><a class="public-button public-primary" href="/login">Log in</a></div>
    </section>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
