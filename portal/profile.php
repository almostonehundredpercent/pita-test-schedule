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
require_once __DIR__ . '/../config/student-number.php';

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

function verifyStudentIdImages(
    array $frontFile,
    array $backFile,
    string $studentNumber,
    string $firstName,
    string $lastName
): array {
    $images = [];
    foreach ([['front', $frontFile], ['back', $backFile]] as [$side, $file]) {
        if (!isset($file['error'], $file['tmp_name'], $file['size']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'message' => 'Upload a clear photo of the ID ' . $side . ' side.'];
        }

        $path = (string)$file['tmp_name'];
        $size = (int)$file['size'];
        if ($size <= 0 || $size > 5 * 1024 * 1024 || !is_uploaded_file($path)) {
            return ['valid' => false, 'message' => 'Each ID photo must be a valid upload no larger than 5 MB.'];
        }

        $imageInfo = @getimagesize($path);
        if ($imageInfo === false || !in_array((int)$imageInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return ['valid' => false, 'message' => 'Upload JPEG, PNG, or WebP images for the front and back of the ID.'];
        }

        $width = (int)$imageInfo[0];
        $height = (int)$imageInfo[1];
        if ($width < 240 || $height < 120 || $width > 8000 || $height > 8000 || $width * $height > 24000000) {
            return ['valid' => false, 'message' => 'One ID photo has unsupported dimensions. Upload clear, cropped card photos.'];
        }

        $images[] = ['side' => $side, 'path' => $path, 'hash' => hash_file('sha256', $path)];
    }

    if (hash_equals((string)$images[0]['hash'], (string)$images[1]['hash'])) {
        return ['valid' => false, 'message' => 'Upload separate photos of the front and back of the ID.'];
    }
    if (!function_exists('exec')) {
        error_log('Student ID verification is unavailable: PHP exec is disabled.');
        return ['valid' => false, 'message' => 'Automatic ID reading is temporarily unavailable. Please try again later.'];
    }

    $ocrTexts = [];
    foreach ($images as $image) {
        $command = 'timeout 8s tesseract ' . escapeshellarg((string)$image['path']) . ' stdout -l eng --psm 6 2>/dev/null';
        $output = [];
        $exitCode = 1;
        exec($command, $output, $exitCode);
        if ($exitCode !== 0 || $output === []) {
            return ['valid' => false, 'message' => 'The system could not read the ID ' . $image['side'] . ' side. Retake it in good light and keep the text in focus.'];
        }
        $ocrTexts[(string)$image['side']] = implode("\n", $output);
    }

    $frontText = trim((string)($ocrTexts['front'] ?? ''));
    $backText = trim((string)($ocrTexts['back'] ?? ''));
    preg_match_all('/(?<!\d)(\d{2})[\s\-‐‑–—]{0,3}(\d{4})(?!\d)/u', $frontText, $numberMatches, PREG_SET_ORDER);
    $detectedNumbers = [];
    foreach ($numberMatches as $match) {
        $detectedNumbers[] = $match[1] . '-' . $match[2];
    }
    if (!in_array($studentNumber, $detectedNumbers, true)) {
        return ['valid' => false, 'message' => 'The student number read from the ID does not match the number on this account.'];
    }

    $normalizeText = static function (string $value): string {
        $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : $value;
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$ascii)) ?? '';
    };
    $normalizedFront = $normalizeText($frontText);
    $normalizedBack = $normalizeText($backText);
    $firstNameKey = $normalizeText($firstName);
    $lastNameKey = $normalizeText($lastName);
    if (strlen($firstNameKey) < 2 || strlen($lastNameKey) < 2
        || strpos($normalizedFront, $firstNameKey) === false
        || strpos($normalizedFront, $lastNameKey) === false) {
        return ['valid' => false, 'message' => 'The name on the front of the ID could not be matched to the official roster. Retake a clearer photo.'];
    }
    if (strpos($normalizedBack, 'INSTITUTE') === false || strpos($normalizedBack, 'TABACO') === false) {
        return ['valid' => false, 'message' => 'The back photo could not be recognized as a PITA student ID. Retake a clear photo of the card back.'];
    }

    return ['valid' => true];
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$profile = null;
$registration = null;
$studentClaim = null;
$verificationErrors = [];
$verificationSuccess = '';
$roleLabel = $role === 'STUDENT' ? 'Student' : 'Instructor';
$dashboardPath = $role === 'STUDENT' ? '/student/dashboard.php' : '/instructor/dashboard.php';

if ($role === 'STUDENT') {
    if (empty($_SESSION['profile_verify_csrf'])) {
        $_SESSION['profile_verify_csrf'] = bin2hex(random_bytes(32));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!hash_equals((string)$_SESSION['profile_verify_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
                throw new RuntimeException('This verification form expired. Refresh the page and try again.');
            }
            if ((string)($_POST['action'] ?? '') !== 'verify_account') {
                throw new RuntimeException('Unknown profile action. Refresh the page and try again.');
            }

            $claimStmt = $pdo->prepare('SELECT student_number, email, contact_number, verification_status FROM student_account_claims WHERE user_id = ? LIMIT 1');
            $claimStmt->execute([$userId]);
            $claim = $claimStmt->fetch(PDO::FETCH_ASSOC);
            if (!$claim || strtoupper((string)$claim['verification_status']) !== 'UNVERIFIED') {
                throw new RuntimeException('There is no unverified student number to check on this account.');
            }

            $rosterStmt = $pdo->prepare('SELECT id, user_id, student_number, first_name, middle_name, last_name, status FROM students WHERE student_number = ? LIMIT 1');
            $rosterStmt->execute([(string)$claim['student_number']]);
            $rosterStudent = $rosterStmt->fetch(PDO::FETCH_ASSOC);
            if (!$rosterStudent) {
                throw new RuntimeException('This student number is not on the official PITA roster. Check it with the registrar.');
            }
            if (strtoupper((string)$rosterStudent['status']) !== 'ACTIVE') {
                throw new RuntimeException('This student record is inactive. Contact the registrar.');
            }
            if (!empty($rosterStudent['user_id']) && (int)$rosterStudent['user_id'] !== $userId) {
                throw new RuntimeException('This student number is already linked to another account. Contact the registrar.');
            }

            $idCheck = verifyStudentIdImages(
                $_FILES['id_front'] ?? [],
                $_FILES['id_back'] ?? [],
                (string)$claim['student_number'],
                (string)$rosterStudent['first_name'],
                (string)$rosterStudent['last_name']
            );
            if (!$idCheck['valid']) {
                throw new RuntimeException((string)($idCheck['message'] ?? 'The uploaded ID could not be verified.'));
            }

            $pdo->beginTransaction();
            $lockedStudentStmt = $pdo->prepare('SELECT id, user_id, status, first_name, middle_name, last_name FROM students WHERE student_number = ? LIMIT 1 FOR UPDATE');
            $lockedStudentStmt->execute([(string)$claim['student_number']]);
            $lockedStudent = $lockedStudentStmt->fetch(PDO::FETCH_ASSOC);
            if (!$lockedStudent || strtoupper((string)$lockedStudent['status']) !== 'ACTIVE') {
                throw new RuntimeException('The official student record is no longer active. Contact the registrar.');
            }
            if (!hash_equals(profileName($rosterStudent), profileName($lockedStudent))) {
                throw new RuntimeException('The official student record changed during verification. Refresh your profile and try again.');
            }

            $lockedClaimStmt = $pdo->prepare('SELECT student_number, email, contact_number, verification_status FROM student_account_claims WHERE user_id = ? LIMIT 1 FOR UPDATE');
            $lockedClaimStmt->execute([$userId]);
            $lockedClaim = $lockedClaimStmt->fetch(PDO::FETCH_ASSOC);
            if (!$lockedClaim || strtoupper((string)$lockedClaim['verification_status']) !== 'UNVERIFIED'
                || !hash_equals((string)$claim['student_number'], (string)$lockedClaim['student_number'])) {
                throw new RuntimeException('The student number claim changed. Refresh your profile and try again.');
            }
            if (!empty($lockedStudent['user_id']) && (int)$lockedStudent['user_id'] !== $userId) {
                throw new RuntimeException('This student number was linked to another account. Contact the registrar.');
            }

            if (empty($lockedStudent['user_id'])) {
                $linkStmt = $pdo->prepare("
                    UPDATE students
                    SET user_id = ?,
                        email = COALESCE(NULLIF(?, ''), email),
                        contact_number = COALESCE(NULLIF(?, ''), contact_number),
                        id_card_verified_at = CURRENT_TIMESTAMP,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND user_id IS NULL
                ");
                $linkStmt->execute([$userId, (string)($lockedClaim['email'] ?? ''), (string)($lockedClaim['contact_number'] ?? ''), (int)$lockedStudent['id']]);
                if ($linkStmt->rowCount() !== 1) {
                    throw new RuntimeException('The student record could not be linked. Please retry.');
                }
            } else {
                $pdo->prepare('UPDATE students SET id_card_verified_at = COALESCE(id_card_verified_at, CURRENT_TIMESTAMP), updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([(int)$lockedStudent['id']]);
            }

            $verificationStmt = $pdo->prepare("UPDATE student_account_claims SET verification_status = 'VERIFIED', verified_at = CURRENT_TIMESTAMP WHERE user_id = ? AND verification_status = 'UNVERIFIED'");
            $verificationStmt->execute([$userId]);
            if ($verificationStmt->rowCount() !== 1) {
                throw new RuntimeException('The verification status could not be saved. Please retry.');
            }

            $officialName = trim(implode(' ', array_filter([
                (string)$rosterStudent['first_name'],
                (string)($rosterStudent['middle_name'] ?? ''),
                (string)$rosterStudent['last_name'],
            ], static fn(string $part): bool => trim($part) !== '')));
            $pdo->prepare('UPDATE users SET fullname = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$officialName, $userId]);

            $rejectClaimsStmt = $pdo->prepare("UPDATE student_account_claims SET verification_status = 'REJECTED', verified_at = CURRENT_TIMESTAMP WHERE student_number = ? AND user_id <> ? AND verification_status = 'UNVERIFIED'");
            $rejectClaimsStmt->execute([(string)$lockedClaim['student_number'], $userId]);
            if ($rejectClaimsStmt->rowCount() > 0) {
                $deactivateClaimsStmt = $pdo->prepare("UPDATE users SET status = 'INACTIVE', updated_at = CURRENT_TIMESTAMP WHERE id IN (SELECT user_id FROM student_account_claims WHERE student_number = ? AND user_id <> ? AND verification_status = 'REJECTED')");
                $deactivateClaimsStmt->execute([(string)$lockedClaim['student_number'], $userId]);
            }
            $pdo->commit();

            $_SESSION['fullname'] = $officialName;
            $_SESSION['profile_verify_csrf'] = bin2hex(random_bytes(32));
            $verificationSuccess = 'Your ID matches the official student roster. Your student account is verified.';
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $verificationErrors[] = $e->getMessage();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Student profile ID verification failed: ' . $e->getMessage());
            $verificationErrors[] = 'The system could not complete verification. Please try again with clear photos.';
        }
    }
}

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
    if (!$profile) {
        $claimStmt = $pdo->prepare('SELECT student_number, email, contact_number, verification_status, created_at FROM student_account_claims WHERE user_id = ? LIMIT 1');
        $claimStmt->execute([$userId]);
        $studentClaim = $claimStmt->fetch(PDO::FETCH_ASSOC) ?: null;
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
$isStudentVerified = $role !== 'STUDENT' || $profile !== null;
?>
<!doctype html>
<html lang="en">
<head>
<?php require __DIR__ . '/../config/speed-insights.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f7ff">
    <title>My Profile | PITA Smart Scheduler</title>
    <link rel="icon" href="/img/pita.ico">
    <link rel="stylesheet" href="/bootstrap-icons/portal-icons.css?v=1">
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f7ff;color:#18243b;font:15px Inter,system-ui,-apple-system,"Segoe UI",sans-serif}.topbar{min-height:76px;padding:12px clamp(16px,5vw,64px);display:flex;align-items:center;justify-content:space-between;gap:20px;background:rgba(255,255,255,.92);border-bottom:1px solid #e4e8f3;position:relative;z-index:1}.brand{display:flex;align-items:center;gap:12px;color:#172554;text-decoration:none;font-weight:800}.brand img{width:46px;height:46px;object-fit:contain}.brand small{display:block;color:#77839b;font-size:11px;letter-spacing:.08em;text-transform:uppercase}.nav{display:flex;align-items:center;gap:10px}.nav a{border-radius:999px;padding:10px 14px;color:#45536d;text-decoration:none;font-weight:650}.nav a.active{background:#e9edff;color:#293d9b}.nav a.logout{background:#fff0f0;color:#8f3440}.page{max-width:1100px;margin:34px auto 60px;padding:0 20px}.hero{position:relative;overflow:hidden;border-radius:28px;padding:clamp(24px,5vw,48px);background:linear-gradient(120deg,#253a98,#5b53c8 58%,#a25fbb);color:#fff;box-shadow:0 24px 60px rgba(52,58,145,.2)}.hero:after,.hero:before{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.11)}.hero:after{width:260px;height:260px;right:-55px;top:-90px}.hero:before{width:180px;height:180px;right:150px;bottom:-135px}.hero-content{position:relative;z-index:1;display:flex;align-items:center;gap:22px}.avatar{width:84px;height:84px;display:grid;place-items:center;flex:0 0 auto;border:3px solid rgba(255,255,255,.8);border-radius:26px;background:linear-gradient(145deg,#fff,#dce6ff);color:#34449d;font-size:27px;font-weight:850;box-shadow:0 10px 28px rgba(21,26,84,.2)}.eyebrow{margin:0 0 7px;color:#d9dcff;font-size:11px;font-weight:800;letter-spacing:.16em}.hero h1{margin:0;font-size:clamp(27px,4vw,40px);letter-spacing:-.04em}.hero p:last-child{margin:7px 0 0;color:#eceeff}.record-chip{margin-left:auto;border:1px solid rgba(255,255,255,.38);border-radius:999px;padding:10px 15px;background:rgba(255,255,255,.12);white-space:nowrap;font-size:13px;font-weight:700}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:20px}.card{min-width:0;border:1px solid #e6eaf3;border-radius:22px;padding:24px;background:#fff;box-shadow:0 12px 34px rgba(34,49,86,.055)}.card-heading{display:flex;align-items:center;gap:13px;margin-bottom:18px}.card-icon{width:44px;height:44px;display:grid;place-items:center;border-radius:14px;background:#eef0ff;color:#4d51b8;font-size:19px}.contact .card-icon{background:#fff0ec;color:#bd5c52}.card-heading small{display:block;color:#8a94aa;font-size:10px;font-weight:800;letter-spacing:.14em}.card-heading h2{margin:3px 0 0;font-size:18px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}.field{min-width:0;padding:13px 0;border-bottom:1px solid #eff1f6}.field span{display:block;margin-bottom:5px;color:#8590a6;font-size:12px}.field strong{display:block;overflow-wrap:anywhere;color:#25314a;font-size:14px}.field.full{grid-column:1/-1}.note{display:flex;gap:10px;margin-top:17px;padding:13px 14px;border-radius:14px;background:#f4f6ff;color:#65708b;font-size:12px;line-height:1.55}.note i{color:#5965c5}.empty{margin-top:20px;text-align:center}.empty h2{margin:12px 0 6px}.empty p{color:#77839b}.back{display:inline-flex;align-items:center;gap:8px;margin-top:20px;color:#4252a8;text-decoration:none;font-weight:700}.back:hover{text-decoration:underline}@media(max-width:700px){.topbar{align-items:flex-start;flex-direction:column;padding:13px 17px;gap:10px}.nav{width:100%;flex-wrap:wrap}.nav a{padding:9px 12px}.page{margin:22px auto 42px;padding:0 14px}.hero{border-radius:22px;padding:23px 20px}.hero-content{align-items:flex-start;gap:15px;flex-wrap:wrap}.avatar{width:65px;height:65px;border-radius:20px;font-size:22px}.record-chip{margin:0}.grid{grid-template-columns:1fr;gap:14px}.card{padding:19px}.fields{gap:0 12px}}@media(max-width:380px){.fields{grid-template-columns:1fr}.field.full{grid-column:auto}}
    </style>
    <style>
        .message{margin:18px 0;padding:14px 16px;border-radius:14px;line-height:1.5}.message.success{background:#e8f8f0;color:#17603d}.message.error{background:#fff0ee;color:#982f35}.verify-card{border-color:#e2e6ff;background:linear-gradient(180deg,#fff,#f8f9ff)}.verify-state{display:inline-flex;align-items:center;gap:7px;padding:8px 12px;border-radius:999px;background:#fff3d8;color:#8b5a05;font-size:12px;font-weight:800}.verify-intro{color:#66728b;line-height:1.6;margin:14px 0 20px}.upload-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.upload-field label{display:block;margin-bottom:7px;color:#34415c;font-size:13px;font-weight:750}.upload-field input{display:block;width:100%;padding:10px;border:1px solid #d7deed;border-radius:12px;background:#fff;color:#516079}.upload-help{display:block;margin-top:6px;color:#8792a6;font-size:11px;line-height:1.45}.verify-button{margin-top:17px;border:0;border-radius:12px;padding:12px 18px;background:linear-gradient(105deg,#234db7,#4a5ed5);color:#fff;font:inherit;font-weight:750;box-shadow:0 8px 18px rgba(53,77,176,.18);cursor:pointer}.verify-button:hover{filter:brightness(1.06)}@media(max-width:600px){.upload-grid{grid-template-columns:1fr}.verify-button{width:100%}}
    </style>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= profileEscape($isStudentVerified ? $dashboardPath : '/portal/profile.php') ?>">
        <img src="/img/pita-optimized.webp" alt="">
        <span>PITA<small>Smart Class Scheduling</small></span>
    </a>
    <nav class="nav" aria-label="Profile navigation">
        <?php if ($isStudentVerified): ?><a href="<?= profileEscape($dashboardPath) ?>"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i> My schedule</a><?php endif; ?>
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
            <span class="record-chip"><i class="bi <?= $isStudentVerified ? 'bi-shield-lock-fill' : 'bi-shield-exclamation' ?>" aria-hidden="true"></i> <?= $isStudentVerified ? 'Official record' : 'Verification required' ?></span>
        </div>
    </section>

    <?php if ($verificationSuccess !== ''): ?><div class="message success" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> <?= profileEscape($verificationSuccess) ?></div><?php endif; ?>
    <?php if ($verificationErrors): ?><div class="message error" role="alert"><strong>Verification was not completed:</strong><ul class="mb-0 mt-2"><?php foreach ($verificationErrors as $error): ?><li><?= profileEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

    <?php if ($role === 'STUDENT' && !$profile && $studentClaim && strtoupper((string)$studentClaim['verification_status']) === 'REJECTED'): ?>
        <section class="card profile-card verify-card" aria-labelledby="verify-account-title">
            <div class="card-body">
                <div class="card-heading"><span class="card-icon"><i class="bi bi-person-vcard-fill" aria-hidden="true"></i></span><div><small>STUDENT ACCOUNT</small><h2 id="verify-account-title">Student number already used</h2></div></div>
                <span class="verify-state"><i class="bi bi-x-circle" aria-hidden="true"></i> Rejected</span>
                <div class="field"><span>Student number</span><strong><?= profileEscape($studentClaim['student_number']) ?></strong></div>
                <p class="verify-intro">This student number has already been verified on another account. This account cannot be used for student access. Use your own student number or contact the registrar if you believe this is an error.</p>
            </div>
        </section>
    <?php elseif ($role === 'STUDENT' && !$profile && $studentClaim && strtoupper((string)$studentClaim['verification_status']) === 'UNVERIFIED'): ?>
        <div class="grid">
            <section class="card verify-card" aria-labelledby="verify-account-title">
                <div class="card-heading"><span class="card-icon"><i class="bi bi-person-vcard-fill" aria-hidden="true"></i></span><div><small>STUDENT ACCOUNT</small><h2 id="verify-account-title">Verify your account</h2></div></div>
                <span class="verify-state"><i class="bi bi-clock-history" aria-hidden="true"></i> Unverified</span>
                <div class="field"><span>Student number</span><strong><?= profileEscape($studentClaim['student_number']) ?></strong></div>
                <p class="verify-intro">Upload clear photos of both sides of your PITA student ID. The system matches the front's number and name against the active roster and checks the back for PITA card markers. No admin approval or school email is required. Photos are processed for this check and not stored.</p>
                <form method="post" action="/portal/profile.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= profileEscape($_SESSION['profile_verify_csrf'] ?? '') ?>">
                    <input type="hidden" name="action" value="verify_account">
                    <div class="upload-grid">
                        <div class="upload-field">
                            <label for="id_front">Front of student ID <span aria-hidden="true">*</span></label>
                            <input type="file" id="id_front" name="id_front" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                            <small class="upload-help">JPEG, PNG, or WebP, up to 5 MB. Keep the full front side in focus.</small>
                        </div>
                        <div class="upload-field">
                            <label for="id_back">Back of student ID <span aria-hidden="true">*</span></label>
                            <input type="file" id="id_back" name="id_back" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                            <small class="upload-help">JPEG, PNG, or WebP, up to 5 MB. Use a separate photo of the back.</small>
                        </div>
                    </div>
                    <button class="verify-button" type="submit"><i class="bi bi-shield-check" aria-hidden="true"></i> Verify account</button>
                </form>
            </section>
            <section class="card contact" aria-labelledby="account-details-title">
                <div class="card-heading"><span class="card-icon"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></span><div><small>CONTACT & LOGIN</small><h2 id="account-details-title">Account details</h2></div></div>
                <div class="fields">
                    <div class="field full"><span>Account name</span><strong><?= profileEscape($displayName) ?></strong></div>
                    <div class="field full"><span>Email</span><strong><?= profileEscape($studentClaim['email'] ?: 'Not provided') ?></strong></div>
                    <div class="field full"><span>Contact number</span><strong><?= profileEscape($studentClaim['contact_number'] ?: 'Not provided') ?></strong></div>
                    <div class="field full"><span>Username</span><strong><?= profileEscape($username ?: 'Not available') ?></strong></div>
                </div>
                <div class="note"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><span>Your student schedule becomes available after the system verifies and links your official student record.</span></div>
            </section>
        </div>
    <?php elseif (!$profile): ?>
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
    <?php if ($isStudentVerified): ?><a class="back" href="<?= profileEscape($dashboardPath) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to my schedule</a><?php endif; ?>
</main>
</body>
</html>

