<?php
require_once __DIR__ . '/functions.php';

$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['STUDENT', 'INSTRUCTOR'], true)) {
    header('Location: ' . portal_dashboard_path($role));
    exit;
}
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$profile = null;
$extra = [];

if ($role === 'STUDENT') {
    $stmt = $pdo->prepare("
        SELECT s.*, p.program_code, p.program_name, yl.year_name,
               sec.section_code, sec.section_name
        FROM students s
        LEFT JOIN programs p ON p.id = s.program_id
        LEFT JOIN year_levels yl ON yl.id = s.year_level_id
        LEFT JOIN sections sec ON sec.id = s.section_id
        WHERE s.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $profile = $stmt->fetch() ?: null;
    if ($profile) {
        $registrationStmt = $pdo->prepare("
            SELECT sr.student_type, sr.status, ay.academic_year, sem.semester_name
            FROM student_registrations sr
            LEFT JOIN academic_years ay ON ay.id = sr.academic_year_id
            LEFT JOIN semesters sem ON sem.id = sr.semester_id
            WHERE sr.student_id = ?
            ORDER BY sr.registered_at DESC, sr.id DESC
            LIMIT 1
        ");
        $registrationStmt->execute([(int)$profile['id']]);
        $extra['registration'] = $registrationStmt->fetch() ?: null;
    }
} else {
    $stmt = $pdo->prepare("SELECT * FROM instructors WHERE user_id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $profile = $stmt->fetch() ?: null;
}

$profileName = $profile ? portal_full_name($profile) : (string)($_SESSION['fullname'] ?? 'User');
$pageTitle = 'My profile';
require __DIR__ . '/header.php';
?>
<section class="profile-hero">
    <div class="profile-cover-shape shape-one"></div><div class="profile-cover-shape shape-two"></div>
    <div class="profile-hero-content">
        <span class="profile-hero-avatar"><?= portal_escape(portal_initials($profileName)) ?></span>
        <div class="profile-hero-copy"><p class="eyebrow">YOUR ACCOUNT</p><h1><?= portal_escape($profileName) ?></h1><p><?= portal_escape(portal_role_name($role)) ?> <span>·</span> <?= portal_escape($_SESSION['username'] ?? '') ?></p></div>
        <span class="profile-readonly"><i class="bi bi-shield-lock"></i> Official record</span>
    </div>
</section>

<?php if (!$profile): ?>
    <section class="portal-card empty-state"><span class="empty-icon"><i class="bi bi-person-exclamation"></i></span><h2>No linked <?= portal_escape(strtolower(portal_role_name($role))) ?> record</h2><p>Ask the school administrator to link this account to your official record.</p></section>
<?php else: ?>
    <section class="profile-layout">
        <article class="portal-card profile-panel">
            <div class="profile-panel-heading"><span class="heading-icon <?= $role === 'STUDENT' ? 'purple' : 'blue' ?>"><i class="bi <?= $role === 'STUDENT' ? 'bi-mortarboard-fill' : 'bi-person-workspace' ?>"></i></span><div><p class="card-kicker">SCHOOL RECORD</p><h2><?= portal_escape(portal_role_name($role)) ?> information</h2></div></div>
            <div class="profile-fields">
                <?php if ($role === 'STUDENT'): ?>
                    <div class="profile-field"><span>Student ID</span><strong><?= portal_escape($profile['student_number']) ?></strong></div>
                    <div class="profile-field"><span>Program</span><strong><?= portal_escape(trim(($profile['program_code'] ?? '') . ' · ' . ($profile['program_name'] ?? ''), ' ·') ?: 'Not assigned') ?></strong></div>
                    <div class="profile-field"><span>Year level</span><strong><?= portal_escape($profile['year_name'] ?? 'Not assigned') ?></strong></div>
                    <div class="profile-field"><span>Section</span><strong><?= portal_escape($profile['section_code'] ?? 'Not assigned') ?></strong></div>
                    <div class="profile-field"><span>Student status</span><strong><?= portal_escape(ucfirst(strtolower($profile['status']))) ?></strong></div>
                    <div class="profile-field"><span>Student type</span><strong><?= portal_escape(ucwords(strtolower($extra['registration']['student_type'] ?? 'Not set'))) ?></strong></div>
                    <div class="profile-field"><span>Current registration</span><strong><?= portal_escape(isset($extra['registration']) ? ucfirst(strtolower($extra['registration']['status'])) . ' · ' . ($extra['registration']['semester_name'] ?? '') . ' ' . ($extra['registration']['academic_year'] ?? '') : 'No registration yet') ?></strong></div>
                <?php else: ?>
                    <div class="profile-field"><span>Employee number</span><strong><?= portal_escape($profile['employee_number'] ?: 'Not assigned') ?></strong></div>
                    <div class="profile-field"><span>Department</span><strong><?= portal_escape($profile['department'] ?: 'Not assigned') ?></strong></div>
                    <div class="profile-field"><span>Employment type</span><strong><?= portal_escape(ucwords(strtolower(str_replace('_', ' ', $profile['employment_status'])))) ?></strong></div>
                    <div class="profile-field"><span>Instructor status</span><strong><?= portal_escape(ucfirst(strtolower($profile['status']))) ?></strong></div>
                <?php endif; ?>
            </div>
        </article>
        <article class="portal-card profile-panel contact-panel">
            <div class="profile-panel-heading"><span class="heading-icon coral"><i class="bi bi-person-lines-fill"></i></span><div><p class="card-kicker">CONTACT & LOGIN</p><h2>Account details</h2></div></div>
            <div class="profile-fields">
                <div class="profile-field"><span>Full name</span><strong><?= portal_escape($profileName) ?></strong></div>
                <div class="profile-field"><span>Email</span><strong><?= portal_escape($profile['email'] ?: 'Not provided') ?></strong></div>
                <div class="profile-field"><span>Contact number</span><strong><?= portal_escape($profile['contact_number'] ?: 'Not provided') ?></strong></div>
                <div class="profile-field"><span>Username</span><strong><?= portal_escape($_SESSION['username'] ?? '') ?></strong></div>
                <div class="profile-note"><i class="bi bi-info-circle-fill"></i><p>This page shows information linked to your official school record. Contact the registrar or administrator to correct record details.</p></div>
            </div>
        </article>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/footer.php'; ?>
