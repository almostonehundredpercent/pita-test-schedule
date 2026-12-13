<?php
require_once __DIR__ . '/../portal/functions.php';
portal_require_role('STUDENT');

$userId = (int)$_SESSION['user_id'];
$studentStmt = $pdo->prepare("
    SELECT s.*, p.program_code, p.program_name, yl.year_name,
           sec.section_code, sec.section_name
    FROM students s
    LEFT JOIN programs p ON p.id = s.program_id
    LEFT JOIN year_levels yl ON yl.id = s.year_level_id
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.user_id = ?
    LIMIT 1
");
$studentStmt->execute([$userId]);
$student = $studentStmt->fetch();

$registration = null;
$scheduleRows = [];
$hasAssignedSubjects = false;

if ($student) {
    $registrationStmt = $pdo->prepare("
        SELECT sr.*, ay.academic_year, sem.semester_name,
               p.program_code, p.program_name, yl.year_name,
               sec.section_code, sec.section_name
        FROM student_registrations sr
        LEFT JOIN academic_years ay ON ay.id = sr.academic_year_id
        LEFT JOIN semesters sem ON sem.id = sr.semester_id
        LEFT JOIN programs p ON p.id = sr.program_id
        LEFT JOIN year_levels yl ON yl.id = sr.year_level_id
        LEFT JOIN sections sec ON sec.id = sr.section_id
        WHERE sr.student_id = ?
        ORDER BY sr.registered_at DESC, sr.id DESC
        LIMIT 1
    ");
    $registrationStmt->execute([(int)$student['id']]);
    $registration = $registrationStmt->fetch() ?: null;

    if ($registration && in_array($registration['status'], ['PENDING', 'ACTIVE'], true)) {
        $assignedCountStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM student_subject_enrollments
            WHERE registration_id = ? AND enrollment_status = 'ENROLLED'
        ");
        $assignedCountStmt->execute([(int)$registration['id']]);
        $hasAssignedSubjects = (int)$assignedCountStmt->fetchColumn() > 0;

        $scheduleSql = "
            SELECT sc.id, sc.academic_year_id, sc.semester_id,
                   sub.subject_code, sub.subject_name,
                   sec.section_code, sec.section_name,
                   r.room_code, r.room_name,
                   ts.day_of_week, ts.start_time, ts.end_time,
                   ay.academic_year, sem.semester_name
            FROM schedules sc
            JOIN subjects sub ON sub.id = sc.subject_id
            JOIN sections sec ON sec.id = sc.section_id
            JOIN rooms r ON r.id = sc.room_id
            JOIN time_slots ts ON ts.id = sc.time_slot_id
            JOIN academic_years ay ON ay.id = sc.academic_year_id
            JOIN semesters sem ON sem.id = sc.semester_id
            WHERE sc.status = 'PUBLISHED'
              AND sc.academic_year_id = ?
              AND sc.semester_id = ?
        ";
        $scheduleParams = [(int)$registration['academic_year_id'], (int)$registration['semester_id']];

        if ($hasAssignedSubjects) {
            $scheduleSql = str_replace(
                'FROM schedules sc',
                'FROM student_subject_enrollments e
            JOIN schedules sc ON sc.id = e.schedule_id',
                $scheduleSql
            );
            $scheduleSql = str_replace(
                "WHERE sc.status = 'PUBLISHED'",
                "WHERE e.registration_id = ?\n              AND e.enrollment_status = 'ENROLLED'\n              AND sc.status = 'PUBLISHED'",
                $scheduleSql
            );
            array_unshift($scheduleParams, (int)$registration['id']);
        } elseif (($registration['student_type'] ?? '') === 'REGULAR' && !empty($registration['section_id'])) {
            $scheduleSql .= ' AND sc.section_id = ?';
            $scheduleParams[] = (int)$registration['section_id'];
        } else {
            $scheduleSql = '';
        }

        if ($scheduleSql !== '') {
            $scheduleSql .= " ORDER BY FIELD(ts.day_of_week, 'MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY','SATURDAY','SUNDAY'), ts.start_time, sub.subject_code";
            $scheduleStmt = $pdo->prepare($scheduleSql);
            $scheduleStmt->execute($scheduleParams);
            $scheduleRows = $scheduleStmt->fetchAll();
        }
    }
}

$studentName = $student ? portal_full_name($student) : (string)($_SESSION['fullname'] ?? 'Student');
$studentType = $registration['student_type'] ?? null;
$pageTitle = 'My schedule';
require __DIR__ . '/../portal/header.php';
?>
<section class="portal-welcome">
    <div>
        <p class="eyebrow"><i class="bi bi-sparkles"></i> STUDENT PORTAL</p>
        <h1>Hello, <?= portal_escape(explode(' ', $studentName)[0] ?? 'Student') ?> <span class="welcome-wave">✦</span></h1>
        <p class="welcome-copy">Your classes and student details, together in one place.</p>
    </div>
    <a class="profile-shortcut" href="../portal/profile.php"><span class="portal-avatar large"><?= portal_escape(portal_initials($studentName)) ?></span><span><small>Student profile</small><strong>View your details <i class="bi bi-arrow-up-right"></i></strong></span></a>
</section>

<?php if (!$student): ?>
    <section class="portal-card empty-state">
        <span class="empty-icon"><i class="bi bi-person-exclamation"></i></span>
        <h2>No student record is linked to this account</h2>
        <p>Ask the registrar to link your account to your official student record.</p>
    </section>
<?php else: ?>
    <?php
    $programLabel = trim(($registration['program_code'] ?? $student['program_code'] ?? '') . ' · ' . ($registration['program_name'] ?? $student['program_name'] ?? 'Program not assigned'), ' ·');
    $yearLabel = $registration['year_name'] ?? $student['year_name'] ?? 'Year not assigned';
    $sectionLabel = $registration['section_code'] ?? $student['section_code'] ?? 'Section not assigned';
    ?>
    <section class="student-summary-grid">
        <article class="identity-card portal-card">
            <div class="identity-top"><span class="identity-mark"><i class="bi bi-mortarboard-fill"></i></span><span class="status-pill <?= strtolower($student['status']) === 'active' ? 'status-good' : 'status-muted' ?>"><span></span><?= portal_escape(ucfirst(strtolower($student['status']))) ?> student record</span></div>
            <p class="card-kicker">STUDENT ID</p>
            <h2><?= portal_escape($student['student_number']) ?></h2>
            <p class="identity-name"><?= portal_escape($studentName) ?></p>
            <div class="identity-tags"><span><i class="bi bi-book"></i><?= portal_escape($programLabel) ?></span><span><i class="bi bi-layers"></i><?= portal_escape($yearLabel) ?> · <?= portal_escape($sectionLabel) ?></span></div>
        </article>
        <article class="portal-card term-card">
            <div class="card-heading"><span class="heading-icon purple"><i class="bi bi-calendar2-week"></i></span><span><p class="card-kicker">CURRENT REGISTRATION</p><h2><?= portal_escape($registration['semester_name'] ?? 'No term yet') ?></h2></span></div>
            <?php if ($registration): ?>
                <div class="term-year"><?= portal_escape($registration['academic_year'] ?? 'Academic year not set') ?></div>
                <div class="term-details"><span class="status-pill <?= $registration['status'] === 'ACTIVE' ? 'status-good' : 'status-pending' ?>"><span></span><?= portal_escape(ucfirst(strtolower($registration['status']))) ?></span><span class="type-chip"><?= portal_escape(ucwords(strtolower($studentType ?? 'Type not set'))) ?></span></div>
            <?php else: ?>
                <p class="muted-copy">Your registrar has not added a term registration yet.</p>
            <?php endif; ?>
        </article>
    </section>

    <section class="section-heading">
        <div><p class="eyebrow">YOUR WEEK AT A GLANCE</p><h2>Published class schedule</h2></div>
        <span class="schedule-count"><i class="bi bi-calendar-check"></i><?= count($scheduleRows) ?> <?= count($scheduleRows) === 1 ? 'class' : 'classes' ?></span>
    </section>

    <?php if (!$registration): ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-calendar-plus"></i></span><h3>No term registration found</h3><p>Your schedule will appear after the registrar adds your term registration.</p></section>
    <?php elseif (!in_array($registration['status'], ['PENDING', 'ACTIVE'], true)): ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-calendar-x"></i></span><h3>This registration is <?= portal_escape(strtolower($registration['status'])) ?></h3><p>Schedules are shown for pending or active registrations only.</p></section>
    <?php elseif ($scheduleRows): ?>
        <div class="schedule-grid">
            <?php foreach ($scheduleRows as $index => $row): ?>
                <article class="schedule-card portal-card schedule-accent-<?= ($index % 4) + 1 ?>">
                    <div class="schedule-day"><span class="day-dot"></span><?= portal_escape(ucfirst(strtolower($row['day_of_week']))) ?><span class="schedule-time"><?= portal_escape(portal_format_time($row['start_time'])) ?> – <?= portal_escape(portal_format_time($row['end_time'])) ?></span></div>
                    <div class="schedule-subject"><span class="subject-code"><?= portal_escape($row['subject_code']) ?></span><h3><?= portal_escape($row['subject_name']) ?></h3></div>
                    <div class="schedule-meta"><span><i class="bi bi-geo-alt-fill"></i><?= portal_escape($row['room_code']) ?> · <?= portal_escape($row['room_name']) ?></span><span><i class="bi bi-people-fill"></i><?= portal_escape($row['section_code']) ?></span></div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php elseif ($hasAssignedSubjects): ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-hourglass-split"></i></span><h3>Your subject assignments are being scheduled</h3><p>Once the assigned classes are published, they will appear here.</p></section>
    <?php elseif (in_array($studentType, ['IRREGULAR', 'TRANSFEREE', 'RETURNEE'], true)): ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-journal-bookmark"></i></span><h3>Your subjects are assigned individually</h3><p>Your timetable will appear here after your subjects and class sections are assigned and published.</p></section>
    <?php else: ?>
        <section class="portal-card empty-state compact"><span class="empty-icon"><i class="bi bi-calendar2-minus"></i></span><h3>No published classes yet</h3><p>Your class schedule will appear here after it is published.</p></section>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../portal/footer.php'; ?>
