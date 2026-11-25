<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/student-number.php';

startApplicationSession();

require_once __DIR__ . '/../config/database.php';

$errors = [];
$fieldErrors = [];
$success = '';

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

/*
|--------------------------------------------------------------------------
| Load Programs
|--------------------------------------------------------------------------
*/

$programs = [];

try {
    $stmt = $pdo->query("
        SELECT
            id,
            program_code,
            program_name
        FROM programs
        WHERE status = 'ACTIVE'
          AND program_code IN ('BSEE', 'BSIT', 'BSBA', 'BEED')
        ORDER BY program_code ASC
    ");

    $programs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errors[] = 'Unable to load academic programs.';
}


/*
|--------------------------------------------------------------------------
| Load Year Levels
|--------------------------------------------------------------------------
*/

$yearLevels = [];

try {
    $stmt = $pdo->query("
        SELECT
            id,
            year_number,
            year_name
        FROM year_levels
        ORDER BY year_number ASC
    ");

    $yearLevels = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $errors[] = 'Unable to load year levels.';
}


/*
|--------------------------------------------------------------------------
| Registration
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $studentNumber = normalizeStudentNumber(trim($_POST['student_number'] ?? ''));
    $firstName     = trim($_POST['first_name'] ?? '');
    $middleName    = trim($_POST['middle_name'] ?? '');
    $lastName      = trim($_POST['last_name'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $contactNumber = trim($_POST['contact_number'] ?? '');

    $programId     = (int) ($_POST['program_id'] ?? 0);
    $yearLevelId   = (int) ($_POST['year_level_id'] ?? 0);
    $sectionId     = (int) ($_POST['section_id'] ?? 0);

    $username      = trim($_POST['username'] ?? '');
    $password      = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $setFieldError = static function (string $field, string $message) use (&$fieldErrors, &$errors): void {
        $fieldErrors[$field] = $message;
        if (!in_array($message, $errors, true)) {
            $errors[] = $message;
        }
    };

    /*
    |--------------------------------------------------------------------------
    | Validation
    |--------------------------------------------------------------------------
    */

    if ($studentNumber === '') {
        $setFieldError('student_number', 'Enter your official student number.');
    } elseif (!hasValidStudentNumberFormat($studentNumber)) {
        $setFieldError('student_number', 'Use the format 00-0000: two digits, a hyphen, then four digits.');
    }

    if ($firstName === '') {
        $setFieldError('first_name', 'Enter your given name.');
    } elseif ((function_exists('mb_strlen') ? mb_strlen($firstName, 'UTF-8') : strlen($firstName)) > 100) {
        $setFieldError('first_name', 'First name must be 100 characters or fewer.');
    }

    if ($middleName !== '' && (function_exists('mb_strlen') ? mb_strlen($middleName, 'UTF-8') : strlen($middleName)) > 100) {
        $setFieldError('middle_name', 'Middle name must be 100 characters or fewer.');
    }

    if ($lastName === '') {
        $setFieldError('last_name', 'Enter your family name.');
    } elseif ((function_exists('mb_strlen') ? mb_strlen($lastName, 'UTF-8') : strlen($lastName)) > 100) {
        $setFieldError('last_name', 'Last name must be 100 characters or fewer.');
    }

    if ($email === '') {
        $setFieldError('email', 'Enter an email address you can access.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $setFieldError('email', 'Enter a valid email address, such as name@example.com.');
    } elseif (strlen($email) > 150) {
        $setFieldError('email', 'Email address must be 150 characters or fewer.');
    }

    if ($programId <= 0) {
        $setFieldError('program_id', 'Choose your program: BSEE, BSIT, BSBA, or BEED.');
    }

    if ($yearLevelId <= 0) {
        $setFieldError('year_level_id', 'Choose your current year level.');
    }

    if ($sectionId <= 0) {
        $setFieldError('section_id', 'Choose the section/block assigned to you.');
    }

    if ($username === '') {
        $setFieldError('username', 'Create a username.');
    } elseif (!preg_match('/^[A-Za-z0-9._-]{4,50}$/', $username)) {
        $setFieldError('username', 'Use 4–50 characters: letters, numbers, periods, underscores, or hyphens.');
    }

    if ($password === '') {
        $setFieldError('password', 'Enter a password with at least 8 characters.');
    } elseif (strlen($password) < 8) {
        $setFieldError('password', 'Password must contain at least 8 characters.');
    }

    if ($confirmPassword === '') {
        $setFieldError('confirm_password', 'Re-enter your password to confirm it.');
    } elseif ($password !== $confirmPassword) {
        $setFieldError('password', 'Passwords do not match. Enter a new password.');
        $setFieldError('confirm_password', 'Passwords do not match. Re-enter the same password.');
    }

    /*
    |--------------------------------------------------------------------------
    | Check Existing Accounts
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            /*
             * Check student number
             */

            $stmt = $pdo->prepare("
                SELECT id
                FROM students
                WHERE student_number = ?
                LIMIT 1
            ");

            $stmt->execute([$studentNumber]);

            if ($stmt->fetch()) {
                $setFieldError('student_number', 'This student number is already registered. Check it or contact the registrar.');
            }


            /*
             * Check username
             */

            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $stmt->execute([$username]);

            if ($stmt->fetch()) {
                $setFieldError('username', 'This username is already taken. Choose another username.');
            }


            /*
             * Check email
             */

            $stmt = $pdo->prepare("
                SELECT id
                FROM students
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                $setFieldError('email', 'This email address is already registered. Use another email or contact the registrar.');
            }

        } catch (PDOException $e) {

            $errors[] = 'Unable to validate registration information.';
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Validate Section
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                SELECT s.id
                FROM sections AS s
                INNER JOIN programs AS p ON p.id = s.program_id
                WHERE s.id = ?
                  AND s.program_id = ?
                  AND s.year_level_id = ?
                  AND s.status = 'ACTIVE'
                  AND p.status = 'ACTIVE'
                  AND p.program_code IN ('BSEE', 'BSIT', 'BSBA', 'BEED')
                LIMIT 1
            ");

            $stmt->execute([
                $sectionId,
                $programId,
                $yearLevelId
            ]);

            if (!$stmt->fetch()) {
                $setFieldError('section_id', 'That section does not match the selected program and year level. Choose a matching section.');
            }

        } catch (PDOException $e) {

            $errors[] = 'Unable to validate the selected section.';
        }
    }


    $fullName = trim(implode(' ', array_filter([$firstName, $middleName, $lastName], static fn($part) => trim((string)$part) !== '')));
    if ((function_exists('mb_strlen') ? mb_strlen($fullName, 'UTF-8') : strlen($fullName)) > 150) {
        $setFieldError('last_name', 'Your complete name must be 150 characters or fewer.');
    }

    /*
    |--------------------------------------------------------------------------
    | Create Account
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();


            /*
             * Create USER account
             */

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

            $insertUserSql = "
                INSERT INTO users (
                    fullname,
                    username,
                    password_hash,
                    role,
                    status
                )
                VALUES (
                    ?,
                    ?,
                    ?,
                    'STUDENT',
                    'ACTIVE'
                )" . ($driver === 'pgsql' ? ' RETURNING id' : '');

            $stmt = $pdo->prepare($insertUserSql);
            $stmt->execute([
                $fullName,
                $username,
                $passwordHash
            ]);

            $userId = $driver === 'pgsql'
                ? (int)$stmt->fetchColumn()
                : (int)$pdo->lastInsertId();
            if ($userId <= 0) {
                throw new RuntimeException('The account record could not be created.');
            }


            /*
             * Create STUDENT record
             */

            $stmt = $pdo->prepare("
                INSERT INTO students (
                    user_id,
                    student_number,
                    first_name,
                    middle_name,
                    last_name,
                    email,
                    contact_number,
                    program_id,
                    year_level_id,
                    section_id,
                    status
                )
                VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    'ACTIVE'
                )
            ");

            $stmt->execute([
                $userId,
                $studentNumber,
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $email,
                $contactNumber !== '' ? $contactNumber : null,
                $programId,
                $yearLevelId,
                $sectionId
            ]);


            /*
             * Commit
             */

            $pdo->commit();


            /*
             * Success message
             */

            $success = 'Your student account has been created successfully. You may now log in.';


            /*
             * Clear form
             */

            $studentNumber = '';
            $firstName = '';
            $middleName = '';
            $lastName = '';
            $email = '';
            $contactNumber = '';
            $programId = 0;
            $yearLevelId = 0;
            $sectionId = 0;
            $username = '';

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errorText = strtolower($e->getMessage());
            if (str_contains($errorText, 'uk_student_number')) {
                $setFieldError('student_number', 'This student number is already registered.');
            } elseif (str_contains($errorText, 'uk_users_username')) {
                $setFieldError('username', 'This username is already taken.');
            } else {
                error_log('Student registration save failed: ' . $e->getMessage());
                $errors[] = 'We could not create the account just now. Your other details were kept; please try again in a moment.';
            }
        }
    }
}

foreach ($fieldErrors as $field => $message) {
    if ($field === 'student_number') $studentNumber = '';
    if ($field === 'email') $email = '';
    if ($field === 'first_name') $firstName = '';
    if ($field === 'middle_name') $middleName = '';
    if ($field === 'last_name') $lastName = '';
    if ($field === 'contact_number') $contactNumber = '';
    if ($field === 'program_id') $programId = 0;
    if ($field === 'year_level_id') $yearLevelId = 0;
    if ($field === 'section_id') $sectionId = 0;
    if ($field === 'username') $username = '';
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
        href="../assets/img/pita.ico"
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

                <form
                    method="POST"
                    action=""
                    autocomplete="off"
                    novalidate
                >


                    <!-- =================================================
                         STUDENT INFORMATION
                    ================================================== -->

                    <div class="section-heading">

                        <i class="bi bi-person-vcard me-2"></i>

                        Student Information

                    </div>


                    <div class="row g-3">


                        <!-- STUDENT NUMBER -->

                        <div class="col-md-4">

                            <label
                                for="student_number"
                                class="form-label"
                            >

                                Student Number
                                <span class="required">*</span>

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('student_number') ?>"
                                aria-invalid="<?= registrationFieldInvalid('student_number') ?>"
                                <?= registrationFieldDescribedBy('student_number') ?>
                                id="student_number"
                                name="student_number"
                                value="<?= htmlspecialchars($studentNumber ?? '') ?>"
                                inputmode="numeric"
                                autocomplete="off"
                                pattern="[0-9]{2}-[0-9]{4}"
                                title="Enter two digits, a hyphen, then four digits."
                                maxlength="7"
                                placeholder="00-0000"
                                required
                            >


                            <?= registrationFieldNote('student_number') ?>
                        </div>


                        <!-- EMAIL -->

                        <div class="col-md-4">

                            <label
                                for="email"
                                class="form-label"
                            >

                                Email Address
                                <span class="required">*</span>

                            </label>

                            <input
                                type="email"
                                class="form-control <?= registrationFieldClass('email') ?>"
                                aria-invalid="<?= registrationFieldInvalid('email') ?>"
                                <?= registrationFieldDescribedBy('email') ?>
                                id="email"
                                name="email"
                                value="<?= htmlspecialchars($email ?? '') ?>"
                                maxlength="150"
                                placeholder="name@example.com"
                                required
                            >


                            <?= registrationFieldNote('email') ?>
                        </div>


                        <!-- CONTACT -->

                        <div class="col-md-4">

                            <label
                                for="contact_number"
                                class="form-label"
                            >

                                Contact Number

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('contact_number') ?>"
                                aria-invalid="<?= registrationFieldInvalid('contact_number') ?>"
                                <?= registrationFieldDescribedBy('contact_number') ?>
                                id="contact_number"
                                name="contact_number"
                                value="<?= htmlspecialchars($contactNumber ?? '') ?>"
                                maxlength="30" inputmode="tel"
                                placeholder="09XXXXXXXXX"
                            >


                            <?= registrationFieldNote('contact_number') ?>
                        </div>


                        


                        <!-- FIRST NAME -->

                        <div class="col-md-4">

                            <label
                                for="first_name"
                                class="form-label"
                            >

                                First Name
                                <span class="required">*</span>

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('first_name') ?>"
                                aria-invalid="<?= registrationFieldInvalid('first_name') ?>"
                                <?= registrationFieldDescribedBy('first_name') ?>
                                id="first_name"
                                name="first_name"
                                value="<?= htmlspecialchars($firstName ?? '') ?>"
                                maxlength="100"
                                placeholder="Given name"
                                required
                            >


                            <?= registrationFieldNote('first_name') ?>
                        </div>


                        <!-- MIDDLE NAME -->

                        <div class="col-md-4">

                            <label
                                for="middle_name"
                                class="form-label"
                            >

                                Middle Name

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('middle_name') ?>"
                                aria-invalid="<?= registrationFieldInvalid('middle_name') ?>"
                                <?= registrationFieldDescribedBy('middle_name') ?>
                                id="middle_name"
                                name="middle_name"
                                value="<?= htmlspecialchars($middleName ?? '') ?>"
                                maxlength="100"
                                placeholder="Middle name (optional)"
                            >


                            <?= registrationFieldNote('middle_name') ?>
                        </div>


                        <!-- LAST NAME -->

                        <div class="col-md-4">

                            <label
                                for="last_name"
                                class="form-label"
                            >

                                Last Name
                                <span class="required">*</span>

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('last_name') ?>"
                                aria-invalid="<?= registrationFieldInvalid('last_name') ?>"
                                <?= registrationFieldDescribedBy('last_name') ?>
                                id="last_name"
                                name="last_name"
                                value="<?= htmlspecialchars($lastName ?? '') ?>"
                                maxlength="100"
                                placeholder="Family name"
                                required
                            >


                            <?= registrationFieldNote('last_name') ?>
                        </div>


                        

                    </div>


                    <!-- =================================================
                         ACADEMIC INFORMATION
                    ================================================== -->

                    <div class="section-heading mt-4">

                        <i class="bi bi-mortarboard me-2"></i>

                        Academic Information

                    </div>


                    <div class="row g-3">


                        <!-- PROGRAM -->

                        <div class="col-md-4">

                            <label
                                for="program_id"
                                class="form-label"
                                id="program_picker_label"
                            >

                                Program
                                <span class="required">*</span>

                            </label>

                            <div class="section-picker academic-picker <?= isset($fieldErrors['program_id']) ? 'has-error' : '' ?>" id="program_picker">
                                <button
                                    type="button"
                                    class="section-picker-trigger"
                                    id="program_picker_trigger"
                                    aria-invalid="<?= registrationFieldInvalid('program_id') ?>"
                                    <?= registrationFieldDescribedBy('program_id') ?>
                                    aria-labelledby="program_picker_label program_picker_value"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="program_picker_menu"
                                    aria-required="true"
                                >
                                    <span id="program_picker_value">Select Program</span>
                                    <i class="bi bi-chevron-down section-picker-chevron" aria-hidden="true"></i>
                                </button>
                                <div class="section-picker-menu" id="program_picker_menu" hidden>
                                    <div class="section-picker-menu-heading" id="program_picker_heading">Choose a program</div>
                                    <div id="program_picker_options" role="listbox" aria-labelledby="program_picker_heading"></div>
                                </div>
                                <select class="section-picker-native" id="program_id" name="program_id" tabindex="-1" aria-hidden="true">
                                    <option value="">Select Program</option>
                                    <?php foreach ($programs as $program): ?>
                                        <option
                                            value="<?= (int) $program['id'] ?>"
                                            <?= (($programId ?? 0) == $program['id']) ? 'selected' : '' ?>
                                        ><?= htmlspecialchars($program['program_code']) ?> - <?= htmlspecialchars($program['program_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="section-picker-message" id="program_picker_message" aria-live="polite"></div>
                                <?= registrationFieldNote('program_id') ?>
                            </div>

                        </div>


                        <!-- YEAR LEVEL -->

                        <div class="col-md-4">

                            <label
                                for="year_level_id"
                                class="form-label"
                                id="year_picker_label"
                            >

                                Year Level
                                <span class="required">*</span>

                            </label>

                            <div class="section-picker academic-picker <?= isset($fieldErrors['year_level_id']) ? 'has-error' : '' ?>" id="year_picker">
                                <button
                                    type="button"
                                    class="section-picker-trigger"
                                    id="year_picker_trigger"
                                    aria-invalid="<?= registrationFieldInvalid('year_level_id') ?>"
                                    <?= registrationFieldDescribedBy('year_level_id') ?>
                                    aria-labelledby="year_picker_label year_picker_value"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="year_picker_menu"
                                    aria-required="true"
                                >
                                    <span id="year_picker_value">Select Year Level</span>
                                    <i class="bi bi-chevron-down section-picker-chevron" aria-hidden="true"></i>
                                </button>
                                <div class="section-picker-menu" id="year_picker_menu" hidden>
                                    <div class="section-picker-menu-heading" id="year_picker_heading">Choose a year level</div>
                                    <div id="year_picker_options" role="listbox" aria-labelledby="year_picker_heading"></div>
                                </div>
                                <select class="section-picker-native" id="year_level_id" name="year_level_id" tabindex="-1" aria-hidden="true">
                                    <option value="">Select Year Level</option>
                                    <?php foreach ($yearLevels as $yearLevel): ?>
                                        <option
                                            value="<?= (int) $yearLevel['id'] ?>"
                                            <?= (($yearLevelId ?? 0) == $yearLevel['id']) ? 'selected' : '' ?>
                                        ><?= htmlspecialchars($yearLevel['year_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="section-picker-message" id="year_picker_message" aria-live="polite"></div>
                                <?= registrationFieldNote('year_level_id') ?>
                            </div>

                        </div>


                        <!-- SECTION -->

                        <div class="col-md-4">

                            <label
                                for="section_id"
                                class="form-label"
                                id="section_label"
                            >

                                Section / Block
                                <span class="required">*</span>

                            </label>

                            <div
                                class="section-picker <?= isset($fieldErrors['section_id']) ? 'has-error' : '' ?>"
                                id="section_picker"
                                data-selected-section="<?= (int) ($sectionId ?? 0) ?>"
                            >
                                <button
                                    type="button"
                                    class="section-picker-trigger"
                                    id="section_picker_trigger"
                                    aria-invalid="<?= registrationFieldInvalid('section_id') ?>"
                                    <?= registrationFieldDescribedBy('section_id') ?>
                                    aria-labelledby="section_label section_picker_value"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="section_picker_menu"
                                    aria-required="true"
                                    disabled
                                >
                                    <span id="section_picker_value">Select program and year level first</span>
                                    <i class="bi bi-chevron-down section-picker-chevron" aria-hidden="true"></i>
                                </button>

                                <div
                                    class="section-picker-menu"
                                    id="section_picker_menu"
                                    hidden
                                >
                                    <div class="section-picker-menu-heading" id="section_picker_menu_heading">Choose a block</div>
                                    <div
                                        id="section_picker_options"
                                        role="listbox"
                                        aria-labelledby="section_picker_menu_heading"
                                    ></div>
                                </div>

                                <select
                                    class="section-picker-native"
                                    id="section_id"
                                    name="section_id"
                                    tabindex="-1"
                                    aria-hidden="true"
                                    disabled
                                ></select>
                                <div class="section-picker-message" id="section_picker_message" aria-live="polite"></div>
                                <?= registrationFieldNote('section_id') ?>
                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                         ACCOUNT INFORMATION
                    ================================================== -->

                    <div class="section-heading mt-4">

                        <i class="bi bi-shield-lock me-2"></i>

                        Login Information

                    </div>


                    <div class="row g-3">


                        <!-- USERNAME -->

                        <div class="col-md-4">

                            <label
                                for="username"
                                class="form-label"
                            >

                                Username
                                <span class="required">*</span>

                            </label>

                            <input
                                type="text"
                                class="form-control <?= registrationFieldClass('username') ?>"
                                aria-invalid="<?= registrationFieldInvalid('username') ?>"
                                <?= registrationFieldDescribedBy('username') ?>
                                id="username"
                                name="username"
                                value="<?= htmlspecialchars($username ?? '') ?>"
                                maxlength="50"
                                placeholder="4+ chars: letters, numbers, . _ -"
                                required
                            >


                            <?= registrationFieldNote('username') ?>
                        </div>


                        <!-- PASSWORD -->

                        <div class="col-md-4">

                            <label
                                for="password"
                                class="form-label"
                            >

                                Password
                                <span class="required">*</span>

                            </label>

                            <input
                                type="password"
                                class="form-control <?= registrationFieldClass('password') ?>"
                                aria-invalid="<?= registrationFieldInvalid('password') ?>"
                                <?= registrationFieldDescribedBy('password') ?>
                                id="password"
                                name="password"
                                placeholder="At least 8 characters"
                                minlength="8"
                                required
                            >


                            <?= registrationFieldNote('password') ?>

                        </div>


                        <!-- CONFIRM PASSWORD -->

                        <div class="col-md-4">

                            <label
                                for="confirm_password"
                                class="form-label"
                            >

                                Confirm Password
                                <span class="required">*</span>

                            </label>

                            <input
                                type="password"
                                class="form-control <?= registrationFieldClass('confirm_password') ?>"
                                aria-invalid="<?= registrationFieldInvalid('confirm_password') ?>"
                                <?= registrationFieldDescribedBy('confirm_password') ?>
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Repeat password"
                                minlength="8"
                                required
                            >


                            <?= registrationFieldNote('confirm_password') ?>
                        </div>

                    </div>


                    <!-- =================================================
                         BUTTONS
                    ================================================== -->

                    <div class="row mt-4">

                        <div class="col-md-6 mb-2">

                            <button
                                type="submit"
                                class="btn btn-primary w-100 register-button"
                            >

                                <i class="bi bi-person-plus me-2"></i>

                                Create Student Account

                            </button>

                        </div>

                        <div class="col-md-6 mb-2">

                            <a
                                href="../login.php"
                                class="btn btn-outline-secondary w-100 register-button d-flex align-items-center justify-content-center"
                            >

                                <i class="bi bi-arrow-left me-2"></i>

                                Back to Login

                            </a>

                        </div>

                    </div>


                    <!-- LOGIN -->

                    <div class="text-center mt-3">

                        <p class="small mb-0">

                            Already have an account?

                            <a
                                href="../login.php"
                                class="login-link"
                            >

                                Sign in

                            </a>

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

    const programSelect = document.getElementById('program_id');
    const yearLevelSelect = document.getElementById('year_level_id');
    const sectionSelect = document.getElementById('section_id');
    const picker = document.getElementById('section_picker');
    const pickerTrigger = document.getElementById('section_picker_trigger');
    const pickerValue = document.getElementById('section_picker_value');
    const pickerMenu = document.getElementById('section_picker_menu');
    const pickerOptions = document.getElementById('section_picker_options');
    const pickerMessage = document.getElementById('section_picker_message');
    const registrationForm = document.querySelector('form[method="POST"]');

    function initializeAcademicPicker(selectId, pickerId, type) {
        const select = document.getElementById(selectId);
        const picker = document.getElementById(pickerId);
        if (!select || !picker) return;

        const trigger = picker.querySelector('.section-picker-trigger');
        const value = picker.querySelector('.section-picker-trigger span');
        const menu = picker.querySelector('.section-picker-menu');
        const list = picker.querySelector('[role="listbox"]');
        const message = picker.querySelector('.section-picker-message');
        const options = Array.from(select.options).filter(option => option.value !== '');

        function close(returnFocus = false) {
            menu.hidden = true;
            menu.classList.remove('opens-up');
            trigger.setAttribute('aria-expanded', 'false');
            if (returnFocus) trigger.focus();
        }

        function open(focusFirst = false) {
            if (trigger.disabled) return;
            menu.hidden = false;
            const rect = trigger.getBoundingClientRect();
            const desiredHeight = menu.scrollHeight;
            const below = window.innerHeight - rect.bottom - 12;
            const above = rect.top - 12;
            menu.classList.toggle('opens-up', desiredHeight > below && above > below);
            trigger.setAttribute('aria-expanded', 'true');
            if (focusFirst) list.querySelector('.section-picker-option')?.focus();
        }

        function choose(option, returnFocus = true) {
            select.value = option.dataset.value;
            value.textContent = option.dataset.label;
            trigger.setAttribute('aria-invalid', 'false');
            message.textContent = '';
            list.querySelectorAll('[role="option"]').forEach(item => {
                item.setAttribute('aria-selected', item === option ? 'true' : 'false');
            });
            close(returnFocus);
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        options.forEach((option, index) => {
            const label = option.textContent.trim().replace(/\s+/g, ' ');
            const parts = type === 'program' ? label.split(/\s+-\s+/, 2) : [label.match(/^\d+(?:st|nd|rd|th)?/i)?.[0] || 'Year', label];
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'section-picker-option';
            button.id = pickerId + '-option-' + index;
            button.dataset.value = option.value;
            button.dataset.label = label;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', option.selected ? 'true' : 'false');
            button.innerHTML = '<span class="section-picker-option-copy"><strong></strong><small></small></span>';
            button.querySelector('.section-picker-option-copy strong').textContent = label;
            button.querySelector('.section-picker-option-copy small').textContent = type === 'program' ? 'Program' : 'Year level';
            button.addEventListener('click', () => choose(button));
            list.appendChild(button);
            if (option.selected) value.textContent = label;
        });

        trigger.addEventListener('click', () => menu.hidden ? open(true) : close());
        trigger.addEventListener('keydown', event => {
            if (['ArrowDown', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                open(true);
            }
        });
        list.addEventListener('keydown', event => {
            const items = Array.from(list.querySelectorAll('.section-picker-option'));
            const current = items.indexOf(document.activeElement);
            let next = current;
            if (event.key === 'ArrowDown') next = (current + 1) % items.length;
            else if (event.key === 'ArrowUp') next = (current - 1 + items.length) % items.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = items.length - 1;
            else if (event.key === 'Escape') {
                event.preventDefault();
                close(true);
                return;
            } else return;
            event.preventDefault();
            items[next]?.focus();
        });

        document.addEventListener('click', event => {
            if (!picker.contains(event.target)) close();
        });

        return {
            validate() {
                const valid = Boolean(select.value);
                trigger.setAttribute('aria-invalid', valid ? 'false' : 'true');
                message.textContent = valid ? '' : 'Choose ' + (type === 'program' ? 'a program' : 'a year level') + ' to continue.';
                return valid;
            },
            focus() { trigger.focus(); }
        };
    }

    const programPicker = initializeAcademicPicker('program_id', 'program_picker', 'program');
    const yearPicker = initializeAcademicPicker('year_level_id', 'year_picker', 'year');

    if (programSelect && yearLevelSelect && sectionSelect && picker) {
        const initialSectionId = picker.dataset.selectedSection || '';
        let activeRequest = 0;

        function closePicker(returnFocus = false) {
            pickerMenu.hidden = true;
            pickerTrigger.setAttribute('aria-expanded', 'false');
            if (returnFocus) pickerTrigger.focus();
        }

        function openPicker(focusFirst = false) {
            if (pickerTrigger.disabled) return;
            pickerMenu.hidden = false;
            const rect = pickerTrigger.getBoundingClientRect();
            const desiredHeight = pickerMenu.scrollHeight;
            const below = window.innerHeight - rect.bottom - 12;
            const above = rect.top - 12;
            pickerMenu.classList.toggle('opens-up', desiredHeight > below && above > below);
            pickerTrigger.setAttribute('aria-expanded', 'true');
            if (focusFirst) pickerOptions.querySelector('.section-picker-option')?.focus();
        }

        function setMessage(message, isError = false) {
            pickerMessage.textContent = message;
            pickerMessage.classList.toggle('is-error', isError);
        }

        function chooseSection(id, label) {
            sectionSelect.value = id;
            pickerValue.textContent = label;
            pickerTrigger.setAttribute('aria-invalid', 'false');
            setMessage('');
            pickerOptions.querySelectorAll('[role="option"]').forEach(option => {
                option.setAttribute('aria-selected', option.dataset.value === id ? 'true' : 'false');
            });
            closePicker(true);
        }

        function renderSections(sections) {
            pickerOptions.replaceChildren();
            sectionSelect.replaceChildren(new Option('', ''));

            if (!sections.length) {
                pickerTrigger.disabled = true;
                sectionSelect.disabled = true;
                pickerValue.textContent = 'No blocks available';
                setMessage('No blocks are available for this program and year.');
                return;
            }

            sections.forEach((section, index) => {
                const letter = String(section.section_name || '').trim().toUpperCase();
                const label = 'Block ' + letter;
                const option = new Option(label, String(section.id));
                sectionSelect.add(option);

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'section-picker-option';
                button.id = 'section-picker-option-' + index;
                button.dataset.value = String(section.id);
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', 'false');
                button.innerHTML = '<span class="section-picker-option-copy"><strong></strong><small>Class block</small></span>';
                button.querySelector('.section-picker-option-copy strong').textContent = label;
                button.addEventListener('click', () => chooseSection(String(section.id), label));
                pickerOptions.appendChild(button);
            });

            sectionSelect.disabled = false;
            pickerTrigger.disabled = false;
            pickerValue.textContent = 'Select Section / Block';
            setMessage('');

            const savedOption = Array.from(sectionSelect.options).find(option => option.value === initialSectionId);
            if (savedOption) chooseSection(savedOption.value, savedOption.textContent);
        }

        async function loadSections() {
            const requestId = ++activeRequest;
            const programId = programSelect.value;
            const yearLevelId = yearLevelSelect.value;
            sectionSelect.disabled = true;
            sectionSelect.replaceChildren(new Option('', ''));
            pickerOptions.replaceChildren();
            pickerTrigger.disabled = true;
            pickerTrigger.setAttribute('aria-invalid', 'false');
            closePicker();

            if (!programId || !yearLevelId) {
                pickerValue.textContent = 'Select program and year level first';
                setMessage('');
                return;
            }

            pickerValue.textContent = 'Loading blocks…';
            setMessage('Loading available blocks');

            try {
                const response = await fetch(
                    'get-sections.php?program_id=' + encodeURIComponent(programId) +
                    '&year_level_id=' + encodeURIComponent(yearLevelId),
                    { headers: { 'Accept': 'application/json' } }
                );
                if (!response.ok) throw new Error('Section lookup returned ' + response.status);
                const data = await response.json();
                if (requestId !== activeRequest) return;
                if (!data.success) throw new Error(data.message || 'Unable to load blocks');
                renderSections(Array.isArray(data.sections) ? data.sections : []);
            } catch (error) {
                if (requestId !== activeRequest) return;
                console.error(error);
                pickerValue.textContent = 'Blocks unavailable';
                setMessage('Could not load blocks. Please try again.', true);
            }
        }

        pickerTrigger.addEventListener('click', () => {
            pickerMenu.hidden ? openPicker(true) : closePicker();
        });

        pickerTrigger.addEventListener('keydown', event => {
            if (['ArrowDown', 'Enter', ' '].includes(event.key)) {
                event.preventDefault();
                openPicker(true);
            }
        });

        pickerOptions.addEventListener('keydown', event => {
            const options = Array.from(pickerOptions.querySelectorAll('.section-picker-option'));
            const currentIndex = options.indexOf(document.activeElement);
            let nextIndex = currentIndex;
            if (event.key === 'ArrowDown') nextIndex = (currentIndex + 1) % options.length;
            else if (event.key === 'ArrowUp') nextIndex = (currentIndex - 1 + options.length) % options.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = options.length - 1;
            else if (event.key === 'Escape') {
                event.preventDefault();
                closePicker(true);
                return;
            } else return;
            event.preventDefault();
            options[nextIndex]?.focus();
        });

        document.addEventListener('click', event => {
            if (!picker.contains(event.target)) closePicker();
        });

        programSelect.addEventListener('change', loadSections);
        yearLevelSelect.addEventListener('change', loadSections);

        if (programSelect.value && yearLevelSelect.value) loadSections();

        if (registrationForm) {
            registrationForm.addEventListener('submit', event => {
                const programValid = programPicker ? programPicker.validate() : Boolean(programSelect.value);
                const yearValid = yearPicker ? yearPicker.validate() : Boolean(yearLevelSelect.value);
                if (!programValid || !yearValid) {
                    event.preventDefault();
                    (!programValid ? programPicker : yearPicker)?.focus();
                    return;
                }

                if (!sectionSelect.value) {
                    event.preventDefault();
                    pickerTrigger.setAttribute('aria-invalid', 'true');
                    setMessage('Choose a block to continue.', true);
                    openPicker();
                    pickerTrigger.focus();
                }
            });
        }
    }

    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');
    if (password && confirmPassword) {
        function checkPasswordMatch() {
            confirmPassword.setCustomValidity(
                confirmPassword.value !== '' && password.value !== confirmPassword.value
                    ? 'Passwords do not match.'
                    : ''
            );
        }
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

<script src="/js/theme-mode.min.js?v=23"></script>
</body>
</html>
