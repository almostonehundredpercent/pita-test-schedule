<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/student-number.php';

startApplicationSession();

require_once __DIR__ . '/../config/database.php';

$errors = [];
$fieldErrors = [];
$success = '';
$studentNumber = '';
$email = '';
$contactNumber = '';
$username = '';
$usernamePattern = '[A-Za-z0-9._ \-]{4,50}';
$usernameHint = 'Use 4–50 characters. Letters, numbers, spaces, periods, underscores and hyphens are allowed.';


function registrationFieldNote(string $field): string
{
    global $fieldErrors;
    if (!isset($fieldErrors[$field])) {
        return '';
    }
    return '<div class="field-error" id="' . htmlspecialchars($field . '_help', ENT_QUOTES, 'UTF-8') . '">' .
        htmlspecialchars((string)$fieldErrors[$field], ENT_QUOTES, 'UTF-8') .
        '</div>';
}

function registrationFieldDescribedBy(string $field): string
{
    global $fieldErrors;
    return isset($fieldErrors[$field])
        ? 'aria-describedby="' . htmlspecialchars($field . '_help', ENT_QUOTES, 'UTF-8') . '"'
        : '';
}

function registrationFieldClass(string $field): string
{
    global $fieldErrors;
    return isset($fieldErrors[$field]) ? 'is-invalid' : '';
}

function registrationFieldInvalid(string $field): string
{
    global $fieldErrors;
    return isset($fieldErrors[$field]) ? 'true' : 'false';
}

if (empty($_SESSION['student_register_csrf'])) {
    $_SESSION['student_register_csrf'] = bin2hex(random_bytes(32));
}

$setFieldError = static function (string $field, string $message) use (&$fieldErrors, &$errors): void {
    $fieldErrors[$field] = $message;
    if (!in_array($message, $errors, true)) {
        $errors[] = $message;
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentNumber = normalizeStudentNumber(trim((string)($_POST['student_number'] ?? '')));
    $email = trim((string)($_POST['email'] ?? ''));
    $contactNumber = trim((string)($_POST['contact_number'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals((string)$_SESSION['student_register_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        $errors[] = 'This registration form expired. Refresh the page and try again.';
    }

    if ($studentNumber === '') {
        $setFieldError('student_number', 'Enter your official student number.');
    } elseif (!hasValidStudentNumberFormat($studentNumber)) {
        $setFieldError('student_number', 'Use the format 00-0000: two digits, a hyphen, then four digits.');
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $setFieldError('email', 'Enter a valid email address, or leave this optional field blank.');
    } elseif (strlen($email) > 150) {
        $setFieldError('email', 'Email address must be 150 characters or fewer.');
    }

    if (strlen($contactNumber) > 30) {
        $setFieldError('contact_number', 'Contact number must be 30 characters or fewer.');
    }

    if ($username === '') {
        $setFieldError('username', 'Create a username.');
    } elseif (!preg_match('/^' . $usernamePattern . '$/', $username)) {
        $setFieldError('username', $usernameHint);
    }

    if (strlen($password) < 8) {
        $setFieldError('password', 'Password must contain at least 8 characters.');
    }
    if ($confirmPassword === '') {
        $setFieldError('confirm_password', 'Re-enter your password to confirm it.');
    } elseif ($password !== $confirmPassword) {
        $setFieldError('password', 'Passwords do not match. Enter a new password.');
        $setFieldError('confirm_password', 'Passwords do not match. Re-enter the same password.');
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            if ($stmt->fetchColumn()) {
                $setFieldError('username', 'This username is already taken. Choose another username.');
            }

            if ($email !== '') {
                $stmt = $pdo->prepare('SELECT id FROM students WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                if ($stmt->fetchColumn()) {
                    $setFieldError('email', 'This email address is already used by another student. Use another address or leave it blank.');
                }
            }

            if (empty($errors)) {
                $pdo->beginTransaction();
                $verifiedStudentStmt = $pdo->prepare('SELECT user_id, id_card_verified_at FROM students WHERE student_number = ? LIMIT 1 FOR UPDATE');
                $verifiedStudentStmt->execute([$studentNumber]);
                $verifiedStudent = $verifiedStudentStmt->fetch(PDO::FETCH_ASSOC);

                $verifiedClaimStmt = $pdo->prepare("SELECT user_id FROM student_account_claims WHERE student_number = ? AND verification_status = 'VERIFIED' LIMIT 1 FOR UPDATE");
                $verifiedClaimStmt->execute([$studentNumber]);
                $verifiedClaimUserId = $verifiedClaimStmt->fetchColumn();

                if (($verifiedStudent && (!empty($verifiedStudent['user_id']) || !empty($verifiedStudent['id_card_verified_at'])))
                    || $verifiedClaimUserId !== false) {
                    $pdo->rollBack();
                    $setFieldError('student_number', 'This student number has already been verified and cannot be used to create another account. Check the number or contact the registrar if you believe this is an error.');
                } else {
                    $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                    $insertUserSql = "
                        INSERT INTO users (fullname, username, password_hash, role, status)
                        VALUES (?, ?, ?, 'STUDENT', 'ACTIVE')
                    " . ($driver === 'pgsql' ? ' RETURNING id' : '');
                    $stmt = $pdo->prepare($insertUserSql);
                    $stmt->execute(['Unverified Student', $username, password_hash($password, PASSWORD_DEFAULT)]);
                    $userId = $driver === 'pgsql' ? (int)$stmt->fetchColumn() : (int)$pdo->lastInsertId();
                    if ($userId <= 0) {
                        throw new RuntimeException('The account record could not be created.');
                    }

                    $stmt = $pdo->prepare("
                        INSERT INTO student_account_claims (user_id, student_number, email, contact_number)
                        VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''))
                    ");
                    $stmt->execute([$userId, $studentNumber, $email, $contactNumber]);
                    $pdo->commit();

                    $success = 'Your account was created. Student number ' . $studentNumber . ' is unverified. Sign in, open Profile, and upload the front and back of your school ID to verify it.';
                    $studentNumber = $email = $contactNumber = $username = '';
                    $_SESSION['student_register_csrf'] = bin2hex(random_bytes(32));
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorText = strtolower($e->getMessage());
            if (str_contains($errorText, 'uk_users_username')) {
                $setFieldError('username', 'This username is already taken. Choose another username.');
            } else {
                error_log('Student account registration failed: ' . $e->getMessage());
                $errors[] = 'We could not create the account. Please check the details and try again.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Student Registration - PITA Scheduler</title>

    <meta
        name="description"
        content="Student registration for the Polytechnic Institute of Tabaco Smart Class Scheduling System"
    >

    <!-- Favicon -->

    <link
        href="/img/pita.ico"
        rel="icon"
    >

    <link
        href="../assets/img/pita-optimized.png"
        rel="apple-touch-icon"
    >


    <!-- Google Fonts -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:400,500,600,700|Nunito:400,500,600,700|Poppins:400,500,600,700&amp;display=swap"
        rel="stylesheet"
    >


    <!-- Bootstrap -->

    <link
        href="../assets/vendor/bootstrap/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="../assets/vendor/bootstrap-icons/bootstrap-icons.css"
        rel="stylesheet"
    >

    <!-- NiceAdmin -->

    <link
        href="../assets/css/style.min.css"
        rel="stylesheet"
    >


    <style>

        body {
            background: #f6f9ff;
        }

        .field-error {
            margin-top: 5px;
            color: #b42318;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.4;
        }

        .field-error {
            color: #b42318;
            font-weight: 600;
        }

        .section-picker.has-error .section-picker-trigger {
            border-color: #dc3545;
            box-shadow: 0 0 0 .2rem rgba(220, 53, 69, .12);
        }

        .register-wrapper {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: 100vh;
            min-height: 100svh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
            background:
                radial-gradient(ellipse at 76% 18%, rgba(67, 145, 255, .64), transparent 38%),
                radial-gradient(ellipse at 20% 84%, rgba(17, 91, 205, .68), transparent 42%),
                linear-gradient(118deg, #00005B 0%, #063b9d 52%, #0750c0 100%);
            border-bottom: 5px solid #EFF100;
        }

        .register-wrapper::before {
            content: "";
            position: absolute;
            inset: -14%;
            z-index: -1;
            pointer-events: none;
            will-change: transform;
            opacity: .78;
            background:
                radial-gradient(ellipse at 26% 32%, rgba(91, 164, 255, .65), transparent 34%),
                radial-gradient(ellipse at 74% 64%, rgba(12, 98, 224, .6), transparent 38%),
                radial-gradient(ellipse at 84% 18%, rgba(151, 218, 255, .4), transparent 25%);
            animation: register-gradient-drift 10s ease-in-out infinite alternate;
        }

        .register-particle-canvas,
        .register-pointer-glow {
            position: absolute;
            inset: 0;
            z-index: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }

        .register-particle-canvas {
            opacity: .46;
        }

        @keyframes register-gradient-drift {
            from { transform: translate3d(-3%, 2%, 0) scale(1.02); }
            to { transform: translate3d(3%, -2%, 0) scale(1.1); }
        }

        .register-pointer-glow {
            inset: auto;
            top: 50%;
            left: 50%;
            width: clamp(300px, 42vw, 620px);
            aspect-ratio: 1;
            border-radius: 50%;
            opacity: 0;
            background: radial-gradient(circle, rgba(151, 211, 255, .34) 0%, rgba(79, 151, 255, .18) 34%, rgba(28, 97, 221, .08) 52%, transparent 72%);
            filter: blur(8px);
            transform: translate3d(-50%, -50%, 0);
            transition: opacity 220ms ease;
            will-change: left, top;
        }

        .register-wrapper.has-pointer .register-pointer-glow {
            opacity: 1;
        }

        .register-container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 950px;
        }

        @media (prefers-reduced-motion: reduce) {
            .register-pointer-glow { display: none; }
        }

        .register-card {
            border: 1px solid rgba(13, 94, 214, 0.08);
            border-radius: 20px;
            overflow: visible;
            background: #fff;
            box-shadow: 0 22px 60px rgba(1, 41, 112, 0.14);
            animation: register-enter 520ms cubic-bezier(.2,.75,.25,1) both;
        }

        @keyframes register-enter {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (prefers-reduced-motion: reduce) {
            .register-card { animation: none; }
        }

        .register-header {
            position: relative;
            border-radius: 19px 19px 0 0;
            background: linear-gradient(118deg, #00005b 0%, #082d83 58%, #0d5ed7 100%);
            color: #fff;
            padding: 28px 30px;
            border-bottom: 4px solid #f4ea00;
        }

        .register-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .register-brand img {
            width: 48px;
            height: 48px;
            object-fit: contain;
            background: #fff;
            border-radius: 50%;
            padding: 5px;
        }

        .register-brand h4 {
            margin: 0;
            font-weight: 700;
            color: #fff;
        }

        .register-brand span {
            font-size: 12px;
            opacity: 0.8;
        }

        .register-body {
            padding: 32px;
            background: #fff;
        }

        .section-heading {
            display: flex;
            align-items: center;
            font-size: 16px;
            font-weight: 750;
            color: #00005B;
            margin-bottom: 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e4eaf4;
        }

        .section-heading .bi {
            color: #0d5ed7;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: #444;
        }

        .form-control,
        .form-select {
            min-height: 45px;
            border-radius: 8px;
            border: 1px solid #dfe5ec;
            font-size: 14px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #00005B;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.10);
        }

        .password-field {
            position: relative;
        }

        .password-field .form-control {
            padding-right: 46px;
        }

        .password-field .form-control.is-invalid {
            padding-right: 68px;
            background-position: right 46px center;
        }

        .password-field input::-ms-reveal {
            display: none;
        }

        .password-toggle {
            position: absolute;
            inset: 1px 1px 1px auto;
            width: 44px;
            padding: 0;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: var(--theme-muted, #53657f);
            font-size: 18px;
            line-height: 1;
        }

        .password-toggle:hover,
        .password-toggle:focus-visible {
            color: var(--theme-link, #1769d2);
            background: rgba(80, 140, 255, .1);
        }

        .password-toggle:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: -3px;
        }

        .register-body .form-select {
            appearance: none;
            -webkit-appearance: none;
            padding-right: 2.65rem;
            color: #071b55;
            font-weight: 550;
            background-color: #f8faff;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16' fill='none'%3E%3Cpath d='m3 6 5 5 5-5' stroke='%2300005B' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.9rem center;
            background-size: 15px 15px;
            cursor: pointer;
            transition: border-color 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
        }

        .register-body .form-select:hover:not(:disabled) {
            border-color: #7da9f7;
            background-color: #fff;
        }

        .register-body .form-select:focus-visible {
            outline: 3px solid rgba(13, 94, 214, 0.16);
            outline-offset: 1px;
            border-color: #0d5ed7;
            box-shadow: 0 0 0 0.18rem rgba(13, 94, 214, 0.12);
        }

        .register-body .form-select:disabled {
            color: #71809a;
            background-color: #f0f3f8;
            border-color: #e0e6ef;
            cursor: not-allowed;
        }

        .register-body .form-control,
        .register-body .form-select {
            transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
        }

        .register-body .form-control:hover:not(:focus),
        .register-body .form-select:hover:not(:disabled) {
            border-color: #9ab8ed;
        }

        .register-body .form-select option {
            padding: 0.65rem 0.8rem;
            color: #13234a;
            background: #fff;
        }

        .register-body .form-select option:checked {
            color: #fff;
            background: #0d5ed7 linear-gradient(0deg, #0d5ed7, #0d5ed7);
        }

        .register-body .form-select option:disabled {
            color: #71809a;
        }

        .section-picker {
            position: relative;
        }

        .section-picker-trigger {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            width: 100%;
            min-height: 45px;
            padding: 9px 13px;
            border: 1px solid #dfe5ec;
            border-radius: 10px;
            background: #f8faff;
            color: #071b55;
            font: inherit;
            font-size: 14px;
            font-weight: 600;
            text-align: left;
            cursor: pointer;
            transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
        }

        .section-picker-trigger:hover:not(:disabled),
        .section-picker-trigger[aria-expanded="true"] {
            border-color: #7da9f7;
            background: #fff;
        }

        .section-picker-trigger:focus-visible {
            outline: 3px solid rgba(13, 94, 214, 0.16);
            outline-offset: 1px;
            border-color: #0d5ed7;
            box-shadow: 0 0 0 0.18rem rgba(13, 94, 214, 0.12);
        }

        .section-picker-trigger:disabled {
            color: #71809a;
            background: #f0f3f8;
            cursor: not-allowed;
        }

        .section-picker-trigger[aria-invalid="true"] {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.16rem rgba(220, 53, 69, 0.12);
        }

        .section-picker-chevron {
            color: #0d5ed7;
            font-size: 12px;
            transition: transform 160ms ease;
        }

        .section-picker-trigger[aria-expanded="true"] .section-picker-chevron {
            transform: rotate(180deg);
        }

        .section-picker-menu {
            position: absolute;
            z-index: 40;
            top: calc(100% + 7px);
            right: 0;
            left: 0;
            max-height: min(320px, calc(100vh - 24px));
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 8px;
            border: 1px solid #dbe5f4;
            border-radius: 13px;
            background: #fff;
            box-shadow: 0 16px 34px rgba(0, 24, 85, 0.18);
            animation: picker-menu-in 140ms ease-out both;
        }

        .section-picker-menu.opens-up {
            top: auto;
            bottom: calc(100% + 7px);
            animation-name: picker-menu-in-up;
        }

        .section-picker-menu[hidden] {
            display: none;
        }

        @keyframes picker-menu-in {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes picker-menu-in-up {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .section-picker-menu-heading {
            padding: 5px 9px 8px;
            color: #71809a;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .section-picker-option {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 8px 9px;
            border: 1px solid transparent;
            border-radius: 9px;
            background: #fff;
            color: #071b55;
            text-align: left;
            cursor: pointer;
            transition: background-color 130ms ease, border-color 130ms ease, transform 130ms ease;
        }

        .academic-picker .section-picker-option {
            padding: 6px 8px;
        }

        .academic-picker .section-picker-option-copy {
            min-width: 0;
        }

        .academic-picker .section-picker-option-copy strong {
            font-size: 12px;
            line-height: 1.25;
        }

        .academic-picker .section-picker-option-copy small {
            display: none;
        }

        .section-picker-option + .section-picker-option {
            margin-top: 3px;
        }

        .section-picker-option:hover,
        .section-picker-option:focus-visible {
            border-color: #d8e6ff;
            outline: none;
            background: #f1f6ff;
        }

        .section-picker-option[aria-selected="true"] {
            border-color: #c9dcff;
            background: #edf4ff;
        }

        .section-picker-option-copy {
            display: grid;
            flex: 1;
            min-width: 0;
            gap: 1px;
        }

        .section-picker-option-copy strong {
            font-size: 13px;
            font-weight: 700;
        }

        .section-picker-option-copy small {
            color: #71809a;
            font-size: 10px;
        }

        .section-picker-native {
            position: absolute !important;
            width: 1px !important;
            height: 1px !important;
            padding: 0 !important;
            margin: -1px !important;
            overflow: hidden !important;
            clip: rect(0, 0, 0, 0) !important;
            white-space: nowrap !important;
            border: 0 !important;
        }

        .section-picker-message {
            min-height: 0;
            margin-top: 0;
            color: #71809a;
            font-size: 11px;
            line-height: 1.35;
        }

        .section-picker-message:not(:empty) {
            margin-top: 5px;
        }

        .section-picker-message.is-error {
            color: #b42332;
        }

        @media (prefers-reduced-motion: reduce) {
            .section-picker-menu { animation: none; }
            .section-picker-trigger, .section-picker-chevron, .section-picker-option { transition: none; }
        }

        .required {
            color: #dc3545;
        }

        .register-button {
            min-height: 48px;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(115deg, #0d5ed7, #0845ae);
            box-shadow: 0 8px 18px rgba(13, 94, 214, 0.20);
            font-weight: 700;
            transition: transform 160ms ease, box-shadow 160ms ease, filter 160ms ease;
        }

        .register-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 22px rgba(13, 94, 214, 0.26);
            filter: brightness(1.04);
        }

        .register-button:focus-visible {
            outline: 3px solid rgba(13, 94, 214, 0.24);
            outline-offset: 2px;
        }

        .register-button.btn-primary {
            color: #fff;
        }

        .register-button.btn-outline-secondary {
            color: #082d83;
            border: 1px solid #b7c8e4;
            background: #fff;
            box-shadow: none;
        }

        .register-button.btn-outline-secondary:hover {
            color: #082d83;
            border-color: #0d5ed7;
            background: #f2f7ff;
            box-shadow: 0 8px 18px rgba(13, 94, 214, 0.10);
        }

        .login-link {
            color: #4154f1;
            font-weight: 600;
            text-decoration: none;
        }

        .login-link:hover {
            text-decoration: underline;
        }

        .password-note {
            font-size: 11px;
            color: #899bbd;
            margin-top: 5px;
        }

        .alert {
            border-radius: 8px;
            font-size: 14px;
        }

        @media (max-width: 767px) {

            .register-wrapper {
                padding: 15px;
            }

            .register-header {
                padding: 22px;
            }

            .register-body {
                padding: 22px;
            }

        }


        /* Compact desktop layout keeps the full registration form in view. */
        @media (min-width: 768px) {
            .register-wrapper {
                padding: 10px 18px;
            }

            .register-container {
                max-width: 1100px;
            }

            .register-header {
                padding: 16px 26px;
            }

            .register-body {
                padding: 18px 26px;
            }

            .register-body > .mb-4 {
                margin-bottom: 10px !important;
            }

            .register-body .section-heading {
                font-size: 15px;
                margin-bottom: 9px;
                padding-bottom: 6px;
            }

            .register-body .section-heading.mt-4 {
                margin-top: 12px !important;
            }

            .register-body .row.g-3 {
                --bs-gutter-x: 0.75rem;
                --bs-gutter-y: 0.45rem;
            }

            .register-body form > .section-heading:first-child + .row > .col-md-6 {
                width: 33.333333%;
            }

            .register-body .form-label {
                margin-bottom: 0.2rem;
                font-size: 12px;
            }

            .register-body .form-control,
            .register-body .form-select,
            .section-picker-trigger {
                min-height: 38px;
                padding-top: 0.35rem;
                padding-bottom: 0.35rem;
            }

            .register-body .password-note {
                margin-top: 2px;
                line-height: 1.2;
            }

            .register-body .register-button {
                min-height: 40px;
            }

            .register-body form > .row.mt-4 {
                margin-top: 12px !important;
            }

            .register-body form > .row.mt-4 > div {
                margin-bottom: 0 !important;
            }
        }

    </style>

</head>

<body>


<div class="register-wrapper">

    <canvas class="register-particle-canvas" aria-hidden="true"></canvas>
    <span class="register-pointer-glow" aria-hidden="true"></span>

    <div class="register-container">

        <div class="card register-card">


            <!-- =================================================
                 HEADER
            ================================================== -->

            <div class="register-header">

                <div class="register-brand">

                    <img
                        src="../assets/img/pita-optimized.png"
                        alt="PITA Logo"
                        width="48" height="48"
                    >

                    <div>

                        <h4>
                            PITA - Student Registration Form
                        </h4>

                        <span>
                            Student Registration
                        </span>

                    </div>

                </div>

            </div>


            <!-- =================================================
                 BODY
            ================================================== -->

            <div class="register-body">


                <div class="mb-4">

                    <h5 class="fw-bold text-primary mb-1">
                        Create Student Account
                    </h5>

                    <p class="text-muted small mb-0">
                        Register your student information to access the
                        Smart Class Scheduling System.
                    </p>

                </div>


                <!-- =================================================
                     ERRORS
                ================================================== -->

                <?php if (!empty($errors) && empty($fieldErrors)): ?>

                    <div class="alert alert-danger" role="alert" aria-live="assertive">

                        <div class="fw-semibold mb-2">
                            Please correct the following:
                        </div>

                        <ul class="mb-0">

                            <?php foreach ($errors as $error): ?>

                                <li>
                                    <?= htmlspecialchars($error) ?>
                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                <?php endif; ?>


                <!-- =================================================
                     SUCCESS
                ================================================== -->

                <?php if ($success !== ''): ?>

                    <div class="alert alert-success">

                        <i class="bi bi-check-circle me-2"></i>

                        <?= htmlspecialchars($success) ?>

                        <div class="mt-3">

                            <a
                                href="../login.php"
                                class="btn btn-success btn-sm"
                            >

                                <i class="bi bi-box-arrow-in-right me-1"></i>

                                Go to Login

                            </a>

                        </div>

                    </div>

                <?php endif; ?>


                <!-- =================================================
                     REGISTRATION FORM
                ================================================== -->

                <?php if ($success === ''): ?>

                <form method="POST" action="" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['student_register_csrf'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="section-heading">
                        <i class="bi bi-person-vcard me-2"></i>
                        Create Your Student Account
                    </div>

                    <div class="alert alert-info border-0" role="note">
                        Create your account with your student number. It will be labeled <strong>Unverified</strong> until you sign in, open Profile, and upload clear photos of the front and back of your school ID.
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="student_number" class="form-label">Student Number <span class="required">*</span></label>
                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('student_number') ?>"
                                aria-invalid="<?= registrationFieldInvalid('student_number') ?>"
                                <?= registrationFieldDescribedBy('student_number') ?>
                                id="student_number"
                                name="student_number"
                                value="<?= htmlspecialchars($studentNumber ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                inputmode="numeric"
                                autocomplete="off"
                                pattern="[0-9]{2}-[0-9]{4}"
                                title="Enter two digits, a hyphen, then four digits."
                                maxlength="7"
                                placeholder="20-0075"
                                required
                            >
                            <?= registrationFieldNote('student_number') ?>
                        </div>
                    </div>

                    <div class="section-heading mt-4">
                        <i class="bi bi-person-lines-fill me-2"></i>
                        Contact Information <span class="small text-muted ms-2">(optional)</span>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="email" class="form-label">Email Address</label>
                            <input
                                type="email"
                                class="form-control <?= registrationFieldClass('email') ?>"
                                aria-invalid="<?= registrationFieldInvalid('email') ?>"
                                <?= registrationFieldDescribedBy('email') ?>
                                id="email"
                                name="email"
                                value="<?= htmlspecialchars($email ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                placeholder="Personal email (optional)"
                            >
                            <div class="form-text">No school email or email verification is required.</div>
                            <?= registrationFieldNote('email') ?>
                        </div>

                        <div class="col-md-6">
                            <label for="contact_number" class="form-label">Contact Number</label>
                            <input
                                type="tel"
                                class="form-control <?= registrationFieldClass('contact_number') ?>"
                                aria-invalid="<?= registrationFieldInvalid('contact_number') ?>"
                                <?= registrationFieldDescribedBy('contact_number') ?>
                                id="contact_number"
                                name="contact_number"
                                value="<?= htmlspecialchars($contactNumber ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="30"
                                inputmode="tel"
                                placeholder="09XXXXXXXXX"
                            >
                            <?= registrationFieldNote('contact_number') ?>
                        </div>
                    </div>

                    <div class="section-heading mt-4">
                        <i class="bi bi-shield-lock me-2"></i>
                        Create Your Login
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="username" class="form-label">Username <span class="required">*</span></label>
                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('username') ?>"
                                aria-invalid="<?= registrationFieldInvalid('username') ?>"
                                <?= registrationFieldDescribedBy('username') ?>
                                id="username"
                                name="username"
                                value="<?= htmlspecialchars($username ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                pattern="<?= htmlspecialchars($usernamePattern, ENT_QUOTES, 'UTF-8') ?>"
                                title="<?= htmlspecialchars($usernameHint, ENT_QUOTES, 'UTF-8') ?>"
                                autocapitalize="none"
                                spellcheck="false"
                                minlength="4"
                                maxlength="50"
                                placeholder="e.g. Juan D. Cruz"
                                required
                            >
                            <?= registrationFieldNote('username') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="password" class="form-label">Password <span class="required">*</span></label>
                            <div class="password-field">
                                <input
                                    type="password"
                                    class="form-control <?= registrationFieldClass('password') ?>"
                                    aria-invalid="<?= registrationFieldInvalid('password') ?>"
                                    <?= registrationFieldDescribedBy('password') ?>
                                    id="password"
                                    name="password"
                                    autocomplete="new-password"
                                    placeholder="At least 8 characters"
                                    minlength="8"
                                    required
                                >
                                <button type="button" class="password-toggle" aria-controls="password" aria-label="Show password" hidden>
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <?= registrationFieldNote('password') ?>
                        </div>

                        <div class="col-md-4">
                            <label for="confirm_password" class="form-label">Confirm Password <span class="required">*</span></label>
                            <div class="password-field">
                                <input
                                    type="password"
                                    class="form-control <?= registrationFieldClass('confirm_password') ?>"
                                    aria-invalid="<?= registrationFieldInvalid('confirm_password') ?>"
                                    <?= registrationFieldDescribedBy('confirm_password') ?>
                                    id="confirm_password"
                                    name="confirm_password"
                                    autocomplete="new-password"
                                    placeholder="Repeat password"
                                    minlength="8"
                                    required
                                >
                                <button type="button" class="password-toggle" aria-controls="confirm_password" aria-label="Show password confirmation" hidden>
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <?= registrationFieldNote('confirm_password') ?>
                        </div>
                    </div>

                    <div class="row mt-4">
                        <div class="col-md-6 mb-2">
                            <button type="submit" class="btn btn-primary w-100 register-button">
                                <i class="bi bi-person-check me-2"></i>
                                Create Account
                            </button>
                        </div>
                        <div class="col-md-6 mb-2">
                            <a href="../login.php" class="btn btn-outline-secondary w-100 register-button d-flex align-items-center justify-content-center">
                                <i class="bi bi-arrow-left me-2"></i>
                                Back to Login
                            </a>
                        </div>
                    </div>

                    <div class="text-center mt-3">
                        <p class="small mb-0">
                            Already have an account?
                            <a href="../login.php" class="login-link">Sign in</a>
                        </p>
                    </div>
                </form>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     JAVASCRIPT
====================================================== -->

<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const studentNumberInput = document.getElementById('student_number');
    studentNumberInput?.addEventListener('input', function () {
        const digits = this.value.replace(/\D/g, '').slice(0, 6);
        this.value = digits.length > 2
            ? digits.slice(0, 2) + '-' + digits.slice(2)
            : digits;
    });

    const username = document.getElementById('username');
    username?.addEventListener('change', function () {
        this.value = this.value.trim();
    });

    document.querySelectorAll('.password-toggle').forEach(button => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const icon = button.querySelector('i');
        const fieldName = input.id === 'password' ? 'password' : 'password confirmation';
        button.hidden = false;
        button.addEventListener('click', () => {
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !reveal);
            icon.classList.toggle('bi-eye-slash', reveal);
            button.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + fieldName);
        });
    });

    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');
    if (password && confirmPassword) {
        const checkPasswordMatch = () => {
            confirmPassword.setCustomValidity(
                confirmPassword.value !== '' && password.value !== confirmPassword.value
                    ? 'Passwords do not match.'
                    : ''
            );
        };
        password.addEventListener('input', checkPasswordMatch);
        confirmPassword.addEventListener('input', checkPasswordMatch);
    }
});
</script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const surface = document.querySelector(".register-wrapper");
    const canvas = surface?.querySelector(".register-particle-canvas");
    const glow = surface?.querySelector(".register-pointer-glow");
    if (!surface || !canvas) return;

    const context = canvas.getContext("2d");
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const finePointer = window.matchMedia("(pointer: fine)").matches;
    let pointerX = 0;
    let pointerY = 0;
    let pointerActive = false;

    if (glow && finePointer && !reducedMotion) {
        let pointerFrame = 0;
        surface.addEventListener("pointermove", function (event) {
            const bounds = surface.getBoundingClientRect();
            pointerX = event.clientX - bounds.left;
            pointerY = event.clientY - bounds.top;

            if (!pointerFrame) {
                pointerFrame = window.requestAnimationFrame(function () {
                    glow.style.left = pointerX + "px";
                    glow.style.top = pointerY + "px";
                    surface.classList.add("has-pointer");
                    pointerFrame = 0;
                });
            }
            pointerActive = true;
        }, { passive: true });

        surface.addEventListener("pointerleave", function () {
            pointerActive = false;
            surface.classList.remove("has-pointer");
        }, { passive: true });
    }

    if (!context) return;

    const spacing = 34;
    let particles = [];
    let width = 0;
    let height = 0;
    let pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
    const startedAt = performance.now();

    function resizeCanvas() {
        const bounds = surface.getBoundingClientRect();
        width = bounds.width;
        height = bounds.height;
        pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * pixelRatio);
        canvas.height = Math.round(height * pixelRatio);
        context.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
        particles = [];

        for (let y = -spacing; y < height + spacing; y += spacing) {
            for (let x = -spacing; x < width + spacing; x += spacing) {
                particles.push({ x, y, drawX: x, drawY: y });
            }
        }
    }

    function animateParticles(now) {
        context.clearRect(0, 0, width, height);
        const drift = ((now - startedAt) * .0011) % spacing;
        const driftY = (spacing - drift) % spacing;

        for (const particle of particles) {
            let baseX = particle.x + drift;
            let baseY = particle.y + driftY;
            if (baseX > width + spacing) baseX -= width + spacing * 2;
            if (baseY > height + spacing) baseY -= height + spacing * 2;

            let targetX = baseX;
            let targetY = baseY;
            if (pointerActive) {
                const dx = baseX - pointerX;
                const dy = baseY - pointerY;
                const distance = Math.sqrt(dx * dx + dy * dy);
                const influence = Math.pow(Math.max(0, 1 - distance / 300), 2);
                const compression = 1 - influence * .42;
                targetX = pointerX + dx * compression;
                targetY = pointerY + dy * compression;
            }

            particle.drawX += (targetX - particle.drawX) * .12;
            particle.drawY += (targetY - particle.drawY) * .12;
            const dx = pointerActive ? particle.drawX - pointerX : 0;
            const dy = pointerActive ? particle.drawY - pointerY : 0;
            const distance = Math.sqrt(dx * dx + dy * dy);
            const focus = pointerActive ? Math.max(0, 1 - distance / 300) : 0;
            context.beginPath();
            context.arc(particle.drawX, particle.drawY, 1.05 + focus * .22, 0, Math.PI * 2);
            context.fillStyle = "rgba(255, 255, 255, " + (.42 + focus * .28) + ")";
            context.fill();
        }

        if (!reducedMotion) window.requestAnimationFrame(animateParticles);
    }

    resizeCanvas();
    window.addEventListener("resize", resizeCanvas, { passive: true });
    window.requestAnimationFrame(animateParticles);
});
</script>

<script>document.documentElement.dataset.theme="light";</script><link rel="stylesheet" href="/css/theme-mode.min.css?v=25">
</body>
</html>

