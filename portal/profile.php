<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';

if (!hasApplicationSession()) {
    redirect('login');
}

startApplicationSession();

$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['STUDENT', 'INSTRUCTOR'], true)) {
    redirect('login');
}

require_once __DIR__ . '/../config/database.php';

function profileEscape(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function profileName(array $record): string
{
    return trim(implode(' ', array_filter([
        trim((string)($record['first_name'] ?? '')),
        trim((string)($record['middle_name'] ?? '')),
        trim((string)($record['last_name'] ?? '')),
    ], static fn(string $part): bool => $part !== '')));
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$profile = null;
$registration = null;
$roleLabel = $role === 'STUDENT' ? 'Student' : 'Instructor';
$dashboardPath = $role === 'STUDENT' ? '/student/dashboard.php' : '/instructor/dashboard.php';

if ($role === 'STUDENT') {
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT s.id, s.student_number, s.first_name, s.middle_name, s.last_name,
               s.email, s.contact_number, s.status, s.id_card_verified_at,
               p.program_code, p.program_name, yl.year_name, sec.section_code,
               sr.enrollment_type, sr.status AS registration_status,
               ay.academic_year, sem.semester_name
        FROM students s
        LEFT JOIN student_registrations sr ON sr.id = (
            SELECT latest.id
            FROM student_registrations latest
            WHERE latest.student_id = s.id
            ORDER BY latest.registered_at DESC, latest.id DESC
            LIMIT 1
        )
        LEFT JOIN programs p ON p.id = COALESCE(sr.program_id, s.program_id)
        LEFT JOIN year_levels yl ON yl.id = COALESCE(sr.year_level_id, s.year_level_id)
        LEFT JOIN sections sec ON sec.id = COALESCE(sr.section_id, s.section_id)
        LEFT JOIN academic_years ay ON ay.id = sr.academic_year_id
        LEFT JOIN semesters sem ON sem.id = sr.semester_id
        WHERE s.user_id = ?
        LIMIT 1
    SQL);
    $stmt->execute([$userId]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($profile && !empty($profile['enrollment_type'])) {
        $registration = $profile;
    }
} else {
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT id, employee_number, first_name, middle_name, last_name,
               email, contact_number, department, employment_status, status
        FROM instructors
        WHERE user_id = ?
        LIMIT 1
    SQL);
    $stmt->execute([$userId]);
    $profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$displayName = $profile ? profileName($profile) : (string)($_SESSION['fullname'] ?? $_SESSION['username'] ?? $roleLabel);
$initials = '';
foreach (preg_split('/\s+/', trim($displayName)) ?: [] as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
$initials = substr($initials ?: 'P', 0, 2);
$username = (string)($_SESSION['username'] ?? '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f7ff">
    <title>My Profile | PITA Smart Scheduler</title>
    <link rel="icon" href="/img/pita.ico">
    <link rel="stylesheet" href="/bootstrap-icons/portal-icons.css?v=1">
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f7ff;color:#18243b;font:15px Inter,system-ui,-apple-system,"Segoe UI",sans-serif}.topbar{min-height:76px;padding:12px clamp(16px,5vw,64px);display:flex;align-items:center;justify-content:space-between;gap:20px;background:rgba(255,255,255,.92);border-bottom:1px solid #e4e8f3;position:relative;z-index:1}.brand{display:flex;align-items:center;gap:12px;color:#172554;text-decoration:none;font-weight:800}.brand img{width:46px;height:46px;object-fit:contain}.brand small{display:block;color:#77839b;font-size:11px;letter-spacing:.08em;text-transform:uppercase}.nav{display:flex;align-items:center;gap:10px}.nav a{border-radius:999px;padding:10px 14px;color:#45536d;text-decoration:none;font-weight:650}.nav a.active{background:#e9edff;color:#293d9b}.nav a.logout{background:#fff0f0;color:#8f3440}.page{max-width:1100px;margin:34px auto 60px;padding:0 20px}.hero{position:relative;overflow:hidden;border-radius:28px;padding:clamp(24px,5vw,48px);background:linear-gradient(120deg,#253a98,#5b53c8 58%,#a25fbb);color:#fff;box-shadow:0 24px 60px rgba(52,58,145,.2)}.hero:after,.hero:before{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.11)}.hero:after{width:260px;height:260px;right:-55px;top:-90px}.hero:before{width:180px;height:180px;right:150px;bottom:-135px}.hero-content{position:relative;z-index:1;display:flex;align-items:center;gap:22px}.avatar{width:84px;height:84px;display:grid;place-items:center;flex:0 0 auto;border:3px solid rgba(255,255,255,.8);border-radius:26px;background:linear-gradient(145deg,#fff,#dce6ff);color:#34449d;font-size:27px;font-weight:850;box-shadow:0 10px 28px rgba(21,26,84,.2)}.eyebrow{margin:0 0 7px;color:#d9dcff;font-size:11px;font-weight:800;letter-spacing:.16em}.hero h1{margin:0;font-size:clamp(27px,4vw,40px);letter-spacing:-.04em}.hero p:last-child{margin:7px 0 0;color:#eceeff}.record-chip{margin-left:auto;border:1px solid rgba(255,255,255,.38);border-radius:999px;padding:10px 15px;background:rgba(255,255,255,.12);white-space:nowrap;font-size:13px;font-weight:700}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:20px}.card{min-width:0;border:1px solid #e6eaf3;border-radius:22px;padding:24px;background:#fff;box-shadow:0 12px 34px rgba(34,49,86,.055)}.card-heading{display:flex;align-items:center;gap:13px;margin-bottom:18px}.card-icon{width:44px;height:44px;display:grid;place-items:center;border-radius:14px;background:#eef0ff;color:#4d51b8;font-size:19px}.contact .card-icon{background:#fff0ec;color:#bd5c52}.card-heading small{display:block;color:#8a94aa;font-size:10px;font-weight:800;letter-spacing:.14em}.card-heading h2{margin:3px 0 0;font-size:18px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}.field{min-width:0;padding:13px 0;border-bottom:1px solid #eff1f6}.field span{display:block;margin-bottom:5px;color:#8590a6;font-size:12px}.field strong{display:block;overflow-wrap:anywhere;color:#25314a;font-size:14px}.field.full{grid-column:1/-1}.note{display:flex;gap:10px;margin-top:17px;padding:13px 14px;border-radius:14px;background:#f4f6ff;color:#65708b;font-size:12px;line-height:1.55}.note i{color:#5965c5}.empty{margin-top:20px;text-align:center}.empty h2{margin:12px 0 6px}.empty p{color:#77839b}.back{display:inline-flex;align-items:center;gap:8px;margin-top:20px;color:#4252a8;text-decoration:none;font-weight:700}.back:hover{text-decoration:underline}@media(max-width:700px){.topbar{align-items:flex-start;flex-direction:column;padding:13px 17px;gap:10px}.nav{width:100%;flex-wrap:wrap}.nav a{padding:9px 12px}.page{margin:22px auto 42px;padding:0 14px}.hero{border-radius:22px;padding:23px 20px}.hero-content{align-items:flex-start;gap:15px;flex-wrap:wrap}.avatar{width:65px;height:65px;border-radius:20px;font-size:22px}.record-chip{margin:0}.grid{grid-template-columns:1fr;gap:14px}.card{padding:19px}.fields{gap:0 12px}}@media(max-width:380px){.fields{grid-template-columns:1fr}.field.full{grid-column:auto}}
    </style>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= profileEscape($dashboardPath) ?>">
        <img src="/img/pita-optimized.webp" alt="">
        <span>PITA<small>Smart Class Scheduling</small></span>
    </a>
    <nav class="nav" aria-label="Profile navigation">
        <a href="<?= profileEscape($dashboardPath) ?>"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i> My schedule</a>
        <a class="active" href="/portal/profile.php" aria-current="page"><i class="bi bi-person-circle" aria-hidden="true"></i> Profile</a>
        <a class="logout" href="/logout.php"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Log out</a>
    </nav>
</header>
<main class="page">
    <section class="hero" aria-labelledby="profile-title">
        <div class="hero-content">
            <div class="avatar" aria-hidden="true"><?= profileEscape($initials) ?></div>
            <div>
                <p class="eyebrow">YOUR PITA ACCOUNT</p>
                <h1 id="profile-title"><?= profileEscape($displayName) ?></h1>
                <p><?= profileEscape($roleLabel) ?><?= $username !== '' ? ' · ' . profileEscape($username) : '' ?></p>
            </div>
            <span class="record-chip"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Official record</span>
        </div>
    </section>

    <?php if (!$profile): ?>
        <section class="card empty">
            <div class="card-icon" style="margin:auto"><i class="bi bi-person-exclamation" aria-hidden="true"></i></div>
            <h2>No linked <?= profileEscape(strtolower($roleLabel)) ?> record</h2>
            <p>Contact the school administrator to link your account to your official record.</p>
        </section>
    <?php else: ?>
        <div class="grid">
            <section class="card" aria-labelledby="school-record-title">
                <div class="card-heading"><span class="card-icon"><i class="bi <?= $role === 'STUDENT' ? 'bi-mortarboard-fill' : 'bi-person-workspace' ?>" aria-hidden="true"></i></span><div><small>SCHOOL RECORD</small><h2 id="school-record-title"><?= profileEscape($roleLabel) ?> information</h2></div></div>
                <div class="fields">
                    <?php if ($role === 'STUDENT'): ?>
                        <div class="field"><span>Student ID</span><strong><?= profileEscape($profile['student_number']) ?></strong></div>
                        <div class="field"><span>Student status</span><strong><?= profileEscape(ucfirst(strtolower((string)$profile['status']))) ?></strong></div>
                        <div class="field full"><span>Program</span><strong><?= profileEscape(trim((string)($profile['program_code'] ?? '') . ' · ' . (string)($profile['program_name'] ?? ''), ' ·') ?: 'Not assigned') ?></strong></div>
                        <div class="field"><span>Year level</span><strong><?= profileEscape($profile['year_name'] ?: 'Not assigned') ?></strong></div>
                        <div class="field"><span>Section</span><strong><?= profileEscape($profile['section_code'] ?: 'Not assigned') ?></strong></div>
                        <div class="field"><span>Student type</span><strong><?= profileEscape($registration ? ucwords(strtolower(str_replace('_', ' ', (string)$registration['enrollment_type']))) : 'No registration yet') ?></strong></div>
                        <div class="field"><span>Current registration</span><strong><?= profileEscape($registration ? ucfirst(strtolower((string)$registration['registration_status'])) . ' · ' . trim((string)($registration['semester_name'] ?? '') . ' ' . (string)($registration['academic_year'] ?? '')) : 'No registration yet') ?></strong></div>
                        <div class="field full"><span>Student ID check</span><strong><?= !empty($profile['id_card_verified_at']) ? 'Verified against the official student roster' : 'Not recorded' ?></strong></div>
                    <?php else: ?>
                        <div class="field"><span>Employee number</span><strong><?= profileEscape($profile['employee_number'] ?: 'Not assigned') ?></strong></div>
                        <div class="field"><span>Instructor status</span><strong><?= profileEscape(ucfirst(strtolower((string)$profile['status']))) ?></strong></div>
                        <div class="field full"><span>Department</span><strong><?= profileEscape($profile['department'] ?: 'Not assigned') ?></strong></div>
                        <div class="field full"><span>Employment type</span><strong><?= profileEscape(ucwords(strtolower(str_replace('_', ' ', (string)$profile['employment_status']))) ?: 'Not assigned') ?></strong></div>
                    <?php endif; ?>
                </div>
            </section>
            <section class="card contact" aria-labelledby="account-details-title">
                <div class="card-heading"><span class="card-icon"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></span><div><small>CONTACT & LOGIN</small><h2 id="account-details-title">Account details</h2></div></div>
                <div class="fields">
                    <div class="field full"><span>Full name</span><strong><?= profileEscape($displayName) ?></strong></div>
                    <div class="field full"><span>Email</span><strong><?= profileEscape($profile['email'] ?: 'Not provided') ?></strong></div>
                    <div class="field full"><span>Contact number</span><strong><?= profileEscape($profile['contact_number'] ?: 'Not provided') ?></strong></div>
                    <div class="field full"><span>Username</span><strong><?= profileEscape($username ?: 'Not available') ?></strong></div>
                </div>
                <div class="note"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><span>This page displays information from your official school record. Contact the registrar or administrator to correct record details.</span></div>
            </section>
        </div>
    <?php endif; ?>
    <a class="back" href="<?= profileEscape($dashboardPath) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to my schedule</a>
</main>
</body>
</html>
