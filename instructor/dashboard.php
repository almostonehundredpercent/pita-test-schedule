<?php
require_once __DIR__ . '/../portal/functions.php';
portal_require_role('INSTRUCTOR');

$userId = (int)$_SESSION['user_id'];
$instructorStmt = $pdo->prepare("
    SELECT * FROM instructors
    WHERE user_id = ?
    LIMIT 1
");
$instructorStmt->execute([$userId]);
$instructor = $instructorStmt->fetch();
$scheduleRows = [];
$activeTerm = null;

if ($instructor) {
    $termStmt = $pdo->query("
        SELECT ay.id AS academic_year_id, ay.academic_year, sem.id AS semester_id, sem.semester_name
        FROM academic_years ay
        CROSS JOIN semesters sem
        WHERE ay.status = 'ACTIVE' AND sem.status = 'ACTIVE'
        ORDER BY ay.id DESC, sem.id ASC
        LIMIT 1
    ");
    $activeTerm = $termStmt->fetch() ?: null;

    if ($activeTerm) {
        $scheduleStmt = $pdo->prepare("
            SELECT sc.id, sub.subject_code, sub.subject_name,
                   sec.section_code, sec.section_name,
                   p.program_code, yl.year_name,
                   r.room_code, r.room_name,
                   ts.day_of_week, ts.start_time, ts.end_time
            FROM schedules sc
            JOIN subjects sub ON sub.id = sc.subject_id
            JOIN sections sec ON sec.id = sc.section_id
            JOIN programs p ON p.id = sec.program_id
            JOIN year_levels yl ON yl.id = sec.year_level_id
            JOIN rooms r ON r.id = sc.room_id
            JOIN time_slots ts ON ts.id = sc.time_slot_id
            WHERE sc.instructor_id = ?
              AND sc.status = 'PUBLISHED'
              AND sc.academic_year_id = ?
              AND sc.semester_id = ?
            ORDER BY FIELD(ts.day_of_week, 'MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY','SATURDAY','SUNDAY'), ts.start_time, sub.subject_code
        ");
        $scheduleStmt->execute([
            (int)$instructor['id'],
            (int)$activeTerm['academic_year_id'],
            (int)$activeTerm['semester_id'],
        ]);
        $scheduleRows = $scheduleStmt->fetchAll();
    }
}

$instructorName = $instructor ? portal_full_name($instructor) : (string)($_SESSION['fullname'] ?? 'Instructor');
$pageTitle = 'Teaching schedule';
require __DIR__ . '/../portal/header.php';
?>
<section class="portal-welcome instructor-welcome">
    <div>
        <p class="eyebrow"><i class="bi bi-stars"></i> INSTRUCTOR PORTAL</p>
        <h1>Welcome, <?= portal_escape(explode(' ', $instructorName)[0] ?? 'Instructor') ?> <span class="welcome-wave">✦</span></h1>
        <p class="welcome-copy">Your published teaching assignments and class details.</p>
    </div>
    <a class="profile-shortcut" href="../portal/profile.php"><span class="portal-avatar large"><?= portal_escape(portal_initials($instructorName)) ?></span><span><small>Instructor profile</small><strong>View your details <i class="bi bi-arrow-up-right"></i></strong></span></a>
</section>

<?php if (!$instructor): ?>
    <section class="portal-card empty-state"><span class="empty-icon"><i class="bi bi-person-exclamation"></i></span><h2>No instructor record is linked to this account</h2><p>Ask the scheduling administrator to link your account to your instructor record.</p></section>
<?php else: ?>
    <section class="instructor-overview">
        <article class="portal-card instructor-id-card">
            <span class="instructor-symbol"><i class="bi bi-person-workspace"></i></span>
            <div><p class="card-kicker">INSTRUCTOR</p><h2><?= portal_escape($instructorName) ?></h2><p><?= portal_escape($instructor['department'] ?: 'Department not assigned') ?></p></div>
            <span class="type-chip"><?= portal_escape(ucwords(strtolower(str_replace('_', ' ', $instructor['employment_status'])))) ?></span>
        </article>
        <article class="portal-card term-card instructor-term">
            <div class="card-heading"><span class="heading-icon blue"><i class="bi bi-calendar2-week"></i></span><span><p class="card-kicker">ACTIVE TERM</p><h2><?= portal_escape($activeTerm['semester_name'] ?? 'No active term') ?></h2></span></div>
            <div class="term-year"><?= portal_escape($activeTerm['academic_year'] ?? 'Ask the administrator to activate a term') ?></div>
        </article>
    </section>

    <section class="section-heading">
        <div><p class="eyebrow">YOUR TEACHING LOAD</p><h2>Published class schedule</h2></div>
        <span class="schedule-count"><i class="bi bi-calendar-check"></i><?= count($scheduleRows) ?> <?= count($scheduleRows) === 1 ? 'class' : 'classes' ?></span>
    </section>
    <?php if ($scheduleRows): ?>
        <div class="schedule-grid">
            <?php foreach ($scheduleRows as $index => $row): ?>
                <article class="schedule-card portal-card schedule-accent-<?= ($index % 4) + 1 ?>">
                    <div class="schedule-day"><span class="day-dot"></span><?= portal_escape(ucfirst(strtolower($row['day_of_week']))) ?><span class="schedule-time"><?= portal_escape(portal_format_time($row['start_time'])) ?> – <?= portal_escape(portal_format_time($row['end_time'])) ?></span></div>
                    <div class="schedule-subject"><span class="subject-code"><?= portal_escape($row['subject_code']) ?></span><h3><?= portal_escape($row['subject_name']) ?></h3></div>
                    <div class="schedule-meta"><span><i class="bi bi-geo-alt-fill"></i><?= portal_escape($row['room_code']) ?> · <?= portal_escape($row['room_name']) ?></span><span><i class="bi bi-people-fill"></i><?= portal_escape($row['program_code']) ?> · <?= portal_escape($row['year_name']) ?> · <?= portal_escape($row['section_code']) ?></span></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-calendar2-minus"></i></span><h3><?= $activeTerm ? 'No published classes assigned yet' : 'No active academic term' ?></h3><p><?= $activeTerm ? 'Your published teaching assignments for this term will appear here.' : 'The schedule will appear after an academic year and semester are set active.' ?></p></section>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../portal/footer.php'; ?>
