<?php

session_start();

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';

/*
|---------------------------------------------------------------------------
| ROSTER LOOKUP
|---------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['lookup'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    $studentNumberLookup = trim((string)($_GET['student_number'] ?? ''));
    $emailLookup = trim((string)($_GET['email'] ?? ''));

    if (
        $studentNumberLookup === '' ||
        !filter_var($emailLookup, FILTER_VALIDATE_EMAIL)
    ) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Enter your student ID and the email address on your roster.'
        ]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT
                s.id,
                s.user_id,
                s.student_number,
                s.first_name,
                s.middle_name,
                s.last_name,
                s.email,
                s.contact_number,
                s.program_id,
                s.year_level_id,
                s.section_id,
                p.program_code,
                p.program_name,
                yl.year_name,
                sec.section_code,
                sec.section_name
            FROM students s
            LEFT JOIN programs p ON p.id = s.program_id
            LEFT JOIN year_levels yl ON yl.id = s.year_level_id
            LEFT JOIN sections sec ON sec.id = s.section_id
            WHERE s.student_number = ?
              AND LOWER(TRIM(s.email)) = LOWER(TRIM(?))
              AND s.status = 'ACTIVE'
            LIMIT 1
        ");
        $stmt->execute([$studentNumberLookup, $emailLookup]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student || $student['user_id'] !== null) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'We could not verify this student record. Check your ID and roster email, or contact the registrar.'
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'student' => [
                'student_number' => $student['student_number'],
                'first_name' => $student['first_name'],
                'middle_name' => $student['middle_name'] ?? '',
                'last_name' => $student['last_name'],
                'email' => $student['email'],
                'contact_number' => $student['contact_number'] ?? '',
                'program_id' => (int)($student['program_id'] ?? 0),
                'year_level_id' => (int)($student['year_level_id'] ?? 0),
                'section_id' => (int)($student['section_id'] ?? 0),
                'program_label' => trim(($student['program_code'] ?? '') . ' - ' . ($student['program_name'] ?? '')),
                'year_label' => $student['year_name'] ?? 'Not assigned',
                'section_label' => $student['section_code'] ?? 'Not assigned'
            ]
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Unable to check the student roster right now. Please try again.'
        ]);
    }

    exit;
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
    $studentNumber = trim((string)($_POST['student_number'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($studentNumber === '') {
        $errors[] = 'Student ID is required.';
    }

    if ($email === '') {
        $errors[] = 'Use the email address already recorded by the registrar.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($username === '') {
        $errors[] = 'Username is required.';
    } elseif (strlen($username) < 4) {
        $errors[] = 'Username must contain at least 4 characters.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                LIMIT 1
            ");
            $stmt->execute([$username]);

            if ($stmt->fetch()) {
                $errors[] = 'This username is already taken.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Unable to validate your account information.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Lock the roster record and recheck it before linking an account.
            $stmt = $pdo->prepare("
                SELECT id, user_id
                FROM students
                WHERE student_number = ?
                  AND LOWER(TRIM(email)) = LOWER(TRIM(?))
                  AND status = 'ACTIVE'
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([$studentNumber, $email]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                throw new RuntimeException(
                    'We could not verify this student record. Check your ID and roster email, or contact the registrar.'
                );
            }

            if ($student['user_id'] !== null) {
                throw new RuntimeException(
                    'This student record already has an account. Contact the registrar if you need help signing in.'
                );
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO users (
                    username,
                    password_hash,
                    role,
                    status
                )
                VALUES (?, ?, 'STUDENT', 'ACTIVE')
            ");
            $stmt->execute([$username, $passwordHash]);

            $userId = $pdo->lastInsertId();

            $stmt = $pdo->prepare("
                UPDATE students
                SET user_id = ?
                WHERE id = ?
                  AND user_id IS NULL
                  AND status = 'ACTIVE'
            ");
            $stmt->execute([$userId, $student['id']]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    'This student record has already been linked to an account.'
                );
            }

            $pdo->commit();

            $success = 'Your student account has been created successfully. You may now log in.';
            $studentNumber = '';
            $email = '';
            $username = '';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Registration failed. Please try again.';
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
        href="../assets/img/pita.ico"
        rel="icon"
    >

    <link
        href="../assets/img/pita.png"
        rel="apple-touch-icon"
    >


    <!-- Google Fonts -->

    <link
        href="https://fonts.gstatic.com"
        rel="preconnect"
    >

    <link
        href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,600,600i,700,700i|Nunito:300,300i,400,400i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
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
        href="../assets/css/style.css"
        rel="stylesheet"
    >


    <style>

        body {
            background: #f6f9ff;
        }

        .register-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
        }

        .register-container {
            width: 100%;
            max-width: 950px;
        }

        .register-card {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 30px rgba(1, 41, 112, 0.10);
        }

        .register-header {
            background: #00005B;
            color: #fff;
            padding: 28px 30px;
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
            font-size: 16px;
            font-weight: 700;
            color: #00005B;
            margin-bottom: 18px;
            padding-bottom: 10px;
            border-bottom: 1px solid #edf1f7;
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

        .required {
            color: #dc3545;
        }

        .register-button {
            min-height: 48px;
            border-radius: 8px;
            font-weight: 600;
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

    </style>

</head>

<body>


<div class="register-wrapper">

    <div class="register-container">

        <div class="card register-card">


            <!-- =================================================
                 HEADER
            ================================================== -->

            <div class="register-header">

                <div class="register-brand">

                    <img
                        src="../assets/img/pita.png"
                        alt="PITA Logo"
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

                <?php if (!empty($errors)): ?>

                    <div class="alert alert-danger">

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

                        <div class="col-md-6">

                            <label
                                for="student_number"
                                class="form-label"
                            >

                                Student ID
                                <span class="required">*</span>

                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="student_number"
                                name="student_number"
                                value="<?= htmlspecialchars($studentNumber ?? '') ?>"
                                placeholder="Enter student ID"
                                required
                            >

                        </div>


                        <!-- EMAIL -->

                        <div class="col-md-6">

                            <label
                                for="email"
                                class="form-label"
                            >

                                Email Address
                                <span class="required">*</span>

                            </label>

                            <input
                                type="email"
                                class="form-control"
                                id="email"
                                name="email"
                                value="<?= htmlspecialchars($email ?? '') ?>"
                                placeholder="Email recorded by the registrar"
                                required
                            >

                            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="verifyStudentButton">
                                    <i class="bi bi-search me-1"></i>Find student record
                                </button>
                                <span id="studentLookupMessage" class="small text-muted" role="status" aria-live="polite">
                                    Enter your student ID and roster email to load your saved information.
                                </span>
                            </div>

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
                                class="form-control"
                                id="first_name"
                                name="first_name"
                                disabled
                                value="<?= htmlspecialchars($firstName ?? '') ?>"
                                placeholder="First name"
                                required
                            >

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
                                class="form-control"
                                id="middle_name"
                                name="middle_name"
                                disabled
                                value="<?= htmlspecialchars($middleName ?? '') ?>"
                                placeholder="Middle name"
                            >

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
                                class="form-control"
                                id="last_name"
                                name="last_name"
                                disabled
                                value="<?= htmlspecialchars($lastName ?? '') ?>"
                                placeholder="Last name"
                                required
                            >

                        </div>


                        <!-- CONTACT -->

                        <div class="col-md-6">

                            <label
                                for="contact_number"
                                class="form-label"
                            >

                                Contact Number

                            </label>

                            <input
                                type="text"
                                class="form-control"
                                id="contact_number"
                                name="contact_number"
                                disabled
                                value="<?= htmlspecialchars($contactNumber ?? '') ?>"
                                placeholder="09XXXXXXXXX"
                            >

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
                            >

                                Program
                                <span class="required">*</span>

                            </label>

                            <select
                                class="form-select"
                                id="program_id"
                                name="program_id"
                                disabled
                                required
                            >

                                <option value="">
                                    Select Program
                                </option>

                                <?php foreach ($programs as $program): ?>

                                    <option
                                        value="<?= (int) $program['id'] ?>"
                                        <?= (($programId ?? 0) == $program['id']) ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($program['program_code']) ?>
                                        -
                                        <?= htmlspecialchars($program['program_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- YEAR LEVEL -->

                        <div class="col-md-4">

                            <label
                                for="year_level_id"
                                class="form-label"
                            >

                                Year Level
                                <span class="required">*</span>

                            </label>

                            <select
                                class="form-select"
                                id="year_level_id"
                                name="year_level_id"
                                disabled
                                required
                            >

                                <option value="">
                                    Select Year Level
                                </option>

                                <?php foreach ($yearLevels as $yearLevel): ?>

                                    <option
                                        value="<?= (int) $yearLevel['id'] ?>"
                                        <?= (($yearLevelId ?? 0) == $yearLevel['id']) ? 'selected' : '' ?>
                                    >

                                        <?= htmlspecialchars($yearLevel['year_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- SECTION -->

                        <div class="col-md-4">

                            <label
                                for="section_id"
                                class="form-label"
                            >

                                Section / Block
                                <span class="required">*</span>

                            </label>

                            <select
                                class="form-select"
                                id="section_id"
                                name="section_id"
                                disabled
                                required
                            >

                                <option value="">
                                    Select Program and Year Level First
                                </option>

                            </select>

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
                                class="form-control"
                                id="username"
                                name="username"
                                value="<?= htmlspecialchars($username ?? '') ?>"
                                placeholder="Create username"
                                required
                            >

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
                                class="form-control"
                                id="password"
                                name="password"
                                placeholder="Create password"
                                minlength="8"
                                required
                            >

                            <div class="password-note">
                                Minimum of 8 characters.
                            </div>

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
                                class="form-control"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Confirm password"
                                minlength="8"
                                required
                            >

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

    const programSelect = document.getElementById('program_id');
    const yearLevelSelect = document.getElementById('year_level_id');
    const sectionSelect = document.getElementById('section_id');
    const studentNumberInput = document.getElementById('student_number');
    const emailInput = document.getElementById('email');
    const verifyStudentButton = document.getElementById('verifyStudentButton');
    const lookupMessage = document.getElementById('studentLookupMessage');
    let studentVerified = false;

    async function verifyStudent() {
        const studentNumber = studentNumberInput.value.trim();
        const email = emailInput.value.trim();

        if (!studentNumber || !emailInput.checkValidity()) {
            lookupMessage.textContent = 'Enter your student ID and a valid roster email first.';
            lookupMessage.className = 'small text-danger';
            return;
        }

        lookupMessage.textContent = 'Checking the student roster...';
        lookupMessage.className = 'small text-muted';
        verifyStudentButton.disabled = true;

        try {
            const response = await fetch(
                'register.php?lookup=1&student_number=' +
                encodeURIComponent(studentNumber) +
                '&email=' +
                encodeURIComponent(email)
            );
            const data = await response.json();

            if (!response.ok || !data.success) {
                lookupMessage.textContent =
                    data.message ||
                    'We could not verify this student record. Contact the registrar.';
                lookupMessage.className = 'small text-danger';
                return;
            }

            const student = data.student;
            studentNumberInput.value = student.student_number;
            emailInput.value = student.email;
            document.getElementById('first_name').value = student.first_name;
            document.getElementById('middle_name').value = student.middle_name || '';
            document.getElementById('last_name').value = student.last_name;
            document.getElementById('contact_number').value = student.contact_number || '';

            programSelect.value = String(student.program_id || '');
            yearLevelSelect.value = String(student.year_level_id || '');
            loadSections(student.section_id);

            studentNumberInput.readOnly = true;
            emailInput.readOnly = true;
            studentVerified = true;
            verifyStudentButton.textContent = 'Change ID / email';
            lookupMessage.textContent =
                'Record found: ' +
                (student.program_label || 'Program not assigned') +
                ', ' +
                student.year_label +
                ', ' +
                student.section_label +
                '. Your saved details are read-only.';
            lookupMessage.className = 'small text-success';
        } catch (error) {
            lookupMessage.textContent = 'Unable to check the roster right now. Please try again.';
            lookupMessage.className = 'small text-danger';
        } finally {
            verifyStudentButton.disabled = false;
        }
    }

    verifyStudentButton.addEventListener('click', function () {
        if (studentVerified) {
            studentVerified = false;
            studentNumberInput.readOnly = false;
            emailInput.readOnly = false;
            studentNumberInput.value = '';
            emailInput.value = '';
            document.getElementById('first_name').value = '';
            document.getElementById('middle_name').value = '';
            document.getElementById('last_name').value = '';
            document.getElementById('contact_number').value = '';
            programSelect.value = '';
            yearLevelSelect.value = '';
            sectionSelect.innerHTML = '<option value="">Find your student record first</option>';
            verifyStudentButton.textContent = 'Find student record';
            lookupMessage.textContent = 'Enter your student ID and roster email to load your saved information.';
            lookupMessage.className = 'small text-muted';
            return;
        }

        verifyStudent();
    });

    if (studentNumberInput.value.trim() && emailInput.value.trim()) {
        verifyStudent();
    }

    /*
    |--------------------------------------------------------------------------
    | Load Sections
    |--------------------------------------------------------------------------
    */

    function loadSections(selectedSectionId = '') {

        const programId = programSelect.value;
        const yearLevelId = yearLevelSelect.value;

        sectionSelect.innerHTML = '';

        if (!programId || !yearLevelId) {

            const option = document.createElement('option');

            option.value = '';
            option.textContent = 'Select Program and Year Level First';

            sectionSelect.appendChild(option);

            return;
        }

        const loadingOption = document.createElement('option');

        loadingOption.value = '';
        loadingOption.textContent = 'Loading sections...';

        sectionSelect.appendChild(loadingOption);


        return fetch(
            'get-sections.php?program_id=' +
            encodeURIComponent(programId) +
            '&year_level_id=' +
            encodeURIComponent(yearLevelId)
        )

        .then(response => response.json())

        .then(data => {

            sectionSelect.innerHTML = '';

            if (!data.success || data.sections.length === 0) {

                const option = document.createElement('option');

                option.value = '';
                option.textContent = 'No sections available';

                sectionSelect.appendChild(option);

                return;
            }


            const defaultOption = document.createElement('option');

            defaultOption.value = '';
            defaultOption.textContent = 'Select Section / Block';

            sectionSelect.appendChild(defaultOption);


            data.sections.forEach(section => {

                const option = document.createElement('option');

                option.value = section.id;

                option.textContent =
                    section.section_code +
                    ' - ' +
                    section.section_name;

                sectionSelect.appendChild(option);

            });

            if (selectedSectionId) {
                sectionSelect.value = String(selectedSectionId);
            }
        })

        .catch(error => {

            console.error(error);

            sectionSelect.innerHTML = '';

            const option = document.createElement('option');

            option.value = '';
            option.textContent = 'Unable to load sections';

            sectionSelect.appendChild(option);

        });

    }


    programSelect.addEventListener(
        'change',
        loadSections
    );

    yearLevelSelect.addEventListener(
        'change',
        loadSections
    );


    /*
    |--------------------------------------------------------------------------
    | Password Match
    |--------------------------------------------------------------------------
    */

    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');

    function checkPasswordMatch() {

        if (
            confirmPassword.value !== '' &&
            password.value !== confirmPassword.value
        ) {

            confirmPassword.setCustomValidity(
                'Passwords do not match.'
            );

        } else {

            confirmPassword.setCustomValidity('');

        }

    }

    password.addEventListener(
        'input',
        checkPasswordMatch
    );

    confirmPassword.addEventListener(
        'input',
        checkPasswordMatch
    );

});

</script>

</body>
</html>