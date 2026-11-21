<?php
require_once __DIR__ . '/../config/session.php';

startApplicationSession();
require_once __DIR__ . '/includes/require-admin.php';

// =====================================================
// AUTHENTICATION CHECK
// =====================================================

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// =====================================================
// LOGGED-IN USER INFORMATION
// =====================================================

$fullname = $_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User';
$username = $_SESSION['username'] ?? '';
$role     = $_SESSION['role'] ?? '';

// =====================================================
// DISPLAY ROLE
// =====================================================

switch ($role) {
    case 'SCHEDULING_ADMIN':
        $roleDisplay = 'Scheduling Administrator';
        break;

    default:
        $roleDisplay = $role;
        break;
}

// =====================================================
// FIRST NAME
// =====================================================

$nameParts = preg_split('/\s+/', trim($fullname));
$firstName = $nameParts[0] ?? $fullname;

// =====================================================
// DATABASE
// =====================================================

require_once __DIR__ . '/../config/database.php';

// =====================================================
// FLASH MESSAGE
// =====================================================

$message = '';
$messageType = '';

if (isset($_SESSION['user_flash_message'])) {

    $message =
        $_SESSION['user_flash_message']['message'] ?? '';

    $messageType =
        $_SESSION['user_flash_message']['type'] ?? 'success';

    unset($_SESSION['user_flash_message']);
}

// =====================================================
// FLASH MESSAGE HELPER
// =====================================================

function setUserFlashMessage(
    string $message,
    string $type = 'success'
): void {

    $_SESSION['user_flash_message'] = [
        'message' => $message,
        'type'    => $type
    ];
}

// =====================================================
// ACTIVITY LOG HELPER
// =====================================================

function safeLogActivity(
    PDO $pdo,
    ?int $userId,
    string $action,
    string $module,
    string $description
): void {

    try {

        if (function_exists('logActivity')) {

            logActivity(
                $pdo,
                $userId,
                $action,
                $module,
                $description
            );

            return;
        }

        $stmt = $pdo->prepare("
            INSERT INTO activity_logs
            (
                user_id,
                action,
                module,
                description,
                ip_address,
                user_agent
            )
            VALUES
            (
                :user_id,
                :action,
                :module,
                :description,
                :ip_address,
                :user_agent
            )
        ");

        $stmt->execute([
            ':user_id'    => $userId,
            ':action'     => $action,
            ':module'     => $module,
            ':description'=> $description,
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);

    } catch (Throwable $e) {

        error_log(
            'users.php activity log error: ' .
            $e->getMessage()
        );
    }
}

// =====================================================
// VALIDATE ROLE
// =====================================================

function isValidUserRole(string $role): bool
{
    return in_array(
        $role,
        [
            'SUPER_ADMIN',
            'SCHEDULING_ADMIN',
            'INSTRUCTOR'
        ],
        true
    );
}

// =====================================================
// VALIDATE STATUS
// =====================================================

function isValidUserStatus(string $status): bool
{
    return in_array(
        $status,
        [
            'ACTIVE',
            'INACTIVE',
            'LOCKED'
        ],
        true
    );
}

// =====================================================
// GET INSTRUCTOR NAME
// =====================================================

function getInstructorFullName(array $instructor): string
{
    $parts = [];

    if (!empty($instructor['first_name'])) {
        $parts[] = trim($instructor['first_name']);
    }

    if (!empty($instructor['middle_name'])) {
        $parts[] = trim($instructor['middle_name']);
    }

    if (!empty($instructor['last_name'])) {
        $parts[] = trim($instructor['last_name']);
    }

    return trim(implode(' ', $parts));
}

// =====================================================
// PROCESS FORM SUBMISSIONS
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        // =================================================
        // ADD USER
        // =================================================

        if ($action === 'add') {

            $fullnameInput = trim(
                $_POST['fullname'] ?? ''
            );

            $usernameInput = trim(
                $_POST['username'] ?? ''
            );

            $passwordInput =
                $_POST['password'] ?? '';

            $roleInput = strtoupper(
                trim($_POST['role'] ?? '')
            );

            $statusInput = strtoupper(
                trim($_POST['status'] ?? 'ACTIVE')
            );

            $instructorId =
                intval($_POST['instructor_id'] ?? 0);

            // ---------------------------------------------
            // BASIC VALIDATION
            // ---------------------------------------------

            if (
                $fullnameInput === '' ||
                $usernameInput === '' ||
                $passwordInput === '' ||
                $roleInput === ''
            ) {
                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            if (!isValidUserRole($roleInput)) {

                throw new Exception(
                    'Invalid user role.'
                );
            }

            if (!isValidUserStatus($statusInput)) {

                throw new Exception(
                    'Invalid user status.'
                );
            }

            if (strlen($usernameInput) > 50) {

                throw new Exception(
                    'Username cannot exceed 50 characters.'
                );
            }

            if (strlen($passwordInput) < 6) {

                throw new Exception(
                    'Password must contain at least 6 characters.'
                );
            }

            // ---------------------------------------------
            // INSTRUCTOR VALIDATION
            // ---------------------------------------------

            if ($roleInput === 'INSTRUCTOR') {

                if ($instructorId <= 0) {

                    throw new Exception(
                        'Please select an instructor for this account.'
                    );
                }

                $stmtInstructor =
                    $pdo->prepare("
                        SELECT
                            id,
                            user_id,
                            employee_number,
                            first_name,
                            middle_name,
                            last_name,
                            department,
                            status
                        FROM instructors
                        WHERE id = ?
                        LIMIT 1
                    ");

                $stmtInstructor->execute([
                    $instructorId
                ]);

                $instructor =
                    $stmtInstructor->fetch(
                        PDO::FETCH_ASSOC
                    );

                if (!$instructor) {

                    throw new Exception(
                        'Selected instructor could not be found.'
                    );
                }

                if (
                    !empty($instructor['user_id'])
                ) {

                    throw new Exception(
                        'The selected instructor already has a user account.'
                    );
                }

                if (
                    isset($instructor['status']) &&
                    strtoupper($instructor['status']) !== 'ACTIVE'
                ) {

                    throw new Exception(
                        'The selected instructor is inactive. Please activate the instructor first.'
                    );
                }
            }

            // ---------------------------------------------
            // CHECK DUPLICATE USERNAME
            // ---------------------------------------------

            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                LIMIT 1
            ");

            $check->execute([
                $usernameInput
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Username already exists.'
                );
            }

            // ---------------------------------------------
            // HASH PASSWORD
            // ---------------------------------------------

            $passwordHash = password_hash(
                $passwordInput,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {

                throw new Exception(
                    'Unable to secure the password.'
                );
            }

            // ---------------------------------------------
            // TRANSACTION
            // ---------------------------------------------

            $pdo->beginTransaction();

            try {

                // -----------------------------------------
                // INSERT USER
                // -----------------------------------------

                $stmt = $pdo->prepare("
                    INSERT INTO users
                    (
                        fullname,
                        username,
                        password_hash,
                        role,
                        status
                    )
                    VALUES
                    (
                        :fullname,
                        :username,
                        :password_hash,
                        :role,
                        :status
                    )
                ");

                $stmt->execute([
                    ':fullname'      => $fullnameInput,
                    ':username'      => $usernameInput,
                    ':password_hash' => $passwordHash,
                    ':role'          => $roleInput,
                    ':status'        => $statusInput
                ]);

                $newUserId =
                    intval($pdo->lastInsertId());

                if ($newUserId <= 0) {

                    throw new Exception(
                        'Unable to create the user account.'
                    );
                }

                // -----------------------------------------
                // LINK INSTRUCTOR
                // -----------------------------------------

                if ($roleInput === 'INSTRUCTOR') {

                    $linkStmt = $pdo->prepare("
                        UPDATE instructors
                        SET user_id = ?
                        WHERE id = ?
                        AND (user_id IS NULL OR user_id = 0)
                    ");

                    $linkStmt->execute([
                        $newUserId,
                        $instructorId
                    ]);

                    if ($linkStmt->rowCount() !== 1) {

                        throw new Exception(
                            'Unable to link the instructor to the new user account.'
                        );
                    }
                }

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            // ---------------------------------------------
            // ACTIVITY LOG
            // ---------------------------------------------

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'CREATE',
                'USERS',
                'Created user account "' .
                $usernameInput .
                '"' .
                (
                    $roleInput === 'INSTRUCTOR'
                        ? ' and linked an instructor profile.'
                        : '.'
                )
            );

            setUserFlashMessage(
                $roleInput === 'INSTRUCTOR'
                    ? 'Instructor user account successfully created and linked.'
                    : 'User successfully added.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // EDIT USER
        // =================================================

        elseif ($action === 'edit') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $fullnameInput = trim(
                $_POST['fullname'] ?? ''
            );

            $usernameInput = trim(
                $_POST['username'] ?? ''
            );

            $roleInput = strtoupper(
                trim($_POST['role'] ?? '')
            );

            $statusInput = strtoupper(
                trim($_POST['status'] ?? 'ACTIVE')
            );

            $instructorId =
                intval($_POST['instructor_id'] ?? 0);

            if ($id <= 0) {

                throw new Exception(
                    'Invalid user.'
                );
            }

            if (
                $fullnameInput === '' ||
                $usernameInput === '' ||
                $roleInput === ''
            ) {

                throw new Exception(
                    'Please complete all required fields.'
                );
            }

            if (!isValidUserRole($roleInput)) {

                throw new Exception(
                    'Invalid user role.'
                );
            }

            if (!isValidUserStatus($statusInput)) {

                throw new Exception(
                    'Invalid user status.'
                );
            }

            if (strlen($usernameInput) > 50) {

                throw new Exception(
                    'Username cannot exceed 50 characters.'
                );
            }

            // ---------------------------------------------
            // GET CURRENT USER
            // ---------------------------------------------

            $currentStmt = $pdo->prepare("
                SELECT
                    id,
                    fullname,
                    username,
                    role,
                    status
                FROM users
                WHERE id = ?
                LIMIT 1
            ");

            $currentStmt->execute([
                $id
            ]);

            $currentUser =
                $currentStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            if (!$currentUser) {

                throw new Exception(
                    'User could not be found.'
                );
            }

            // ---------------------------------------------
            // PREVENT SELF ROLE/STATUS LOCKOUT
            // ---------------------------------------------

            if (
                intval($_SESSION['user_id']) === $id &&
                $statusInput !== 'ACTIVE'
            ) {

                throw new Exception(
                    'You cannot deactivate or lock your own account.'
                );
            }

            // ---------------------------------------------
            // CHECK DUPLICATE USERNAME
            // ---------------------------------------------

            $check = $pdo->prepare("
                SELECT id
                FROM users
                WHERE username = ?
                AND id != ?
                LIMIT 1
            ");

            $check->execute([
                $usernameInput,
                $id
            ]);

            if ($check->fetch()) {

                throw new Exception(
                    'Another user already uses this username.'
                );
            }

            // ---------------------------------------------
            // FIND CURRENT INSTRUCTOR LINK
            // ---------------------------------------------

            $currentInstructorStmt =
                $pdo->prepare("
                    SELECT
                        id,
                        user_id
                    FROM instructors
                    WHERE user_id = ?
                    LIMIT 1
                ");

            $currentInstructorStmt->execute([
                $id
            ]);

            $currentInstructor =
                $currentInstructorStmt->fetch(
                    PDO::FETCH_ASSOC
                );

            $currentInstructorId =
                $currentInstructor
                    ? intval($currentInstructor['id'])
                    : 0;

            // ---------------------------------------------
            // VALIDATE NEW INSTRUCTOR LINK
            // ---------------------------------------------

            if ($roleInput === 'INSTRUCTOR') {

                if ($instructorId <= 0) {

                    throw new Exception(
                        'Please select an instructor for this account.'
                    );
                }

                $stmtInstructor =
                    $pdo->prepare("
                        SELECT
                            id,
                            user_id,
                            employee_number,
                            first_name,
                            middle_name,
                            last_name,
                            department,
                            status
                        FROM instructors
                        WHERE id = ?
                        LIMIT 1
                    ");

                $stmtInstructor->execute([
                    $instructorId
                ]);

                $instructor =
                    $stmtInstructor->fetch(
                        PDO::FETCH_ASSOC
                    );

                if (!$instructor) {

                    throw new Exception(
                        'Selected instructor could not be found.'
                    );
                }

                $existingInstructorUserId =
                    intval($instructor['user_id'] ?? 0);

                if (
                    $existingInstructorUserId > 0 &&
                    $existingInstructorUserId !== $id
                ) {

                    throw new Exception(
                        'The selected instructor is already linked to another user account.'
                    );
                }

                if (
                    isset($instructor['status']) &&
                    strtoupper($instructor['status']) !== 'ACTIVE'
                ) {

                    throw new Exception(
                        'The selected instructor is inactive. Please activate the instructor first.'
                    );
                }
            }

            // ---------------------------------------------
            // TRANSACTION
            // ---------------------------------------------

            $pdo->beginTransaction();

            try {

                // -----------------------------------------
                // UPDATE USER
                // -----------------------------------------

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        fullname = :fullname,
                        username = :username,
                        role = :role,
                        status = :status
                    WHERE id = :id
                ");

                $stmt->execute([
                    ':fullname' => $fullnameInput,
                    ':username' => $usernameInput,
                    ':role'     => $roleInput,
                    ':status'   => $statusInput,
                    ':id'       => $id
                ]);

                // -----------------------------------------
                // ROLE = INSTRUCTOR
                // -----------------------------------------

                if ($roleInput === 'INSTRUCTOR') {

                    // Remove old instructor link if changing
                    if (
                        $currentInstructorId > 0 &&
                        $currentInstructorId !== $instructorId
                    ) {

                        $unlinkStmt = $pdo->prepare("
                            UPDATE instructors
                            SET user_id = NULL
                            WHERE id = ?
                            AND user_id = ?
                        ");

                        $unlinkStmt->execute([
                            $currentInstructorId,
                            $id
                        ]);
                    }

                    // Link selected instructor
                    $linkStmt = $pdo->prepare("
                        UPDATE instructors
                        SET user_id = ?
                        WHERE id = ?
                        AND (
                            user_id IS NULL
                            OR user_id = ?
                        )
                    ");

                    $linkStmt->execute([
                        $id,
                        $instructorId,
                        $id
                    ]);

                    if ($linkStmt->rowCount() !== 1) {

                        throw new Exception(
                            'Unable to link the selected instructor.'
                        );
                    }

                }

                // -----------------------------------------
                // ROLE NO LONGER INSTRUCTOR
                // -----------------------------------------

                else {

                    if ($currentInstructorId > 0) {

                        $unlinkStmt = $pdo->prepare("
                            UPDATE instructors
                            SET user_id = NULL
                            WHERE id = ?
                            AND user_id = ?
                        ");

                        $unlinkStmt->execute([
                            $currentInstructorId,
                            $id
                        ]);
                    }
                }

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'UPDATE',
                'USERS',
                'Updated user account "' .
                $usernameInput .
                '"' .
                (
                    $roleInput === 'INSTRUCTOR'
                        ? ' and updated its instructor link.'
                        : '.'
                )
            );

            setUserFlashMessage(
                $roleInput === 'INSTRUCTOR'
                    ? 'Instructor user account successfully updated.'
                    : 'User successfully updated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // CHANGE PASSWORD
        // =================================================

        elseif ($action === 'change_password') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            $newPassword =
                $_POST['new_password'] ?? '';

            $confirmPassword =
                $_POST['confirm_password'] ?? '';

            if ($id <= 0) {

                throw new Exception(
                    'Invalid user.'
                );
            }

            if ($newPassword === '') {

                throw new Exception(
                    'Please enter a new password.'
                );
            }

            if (strlen($newPassword) < 6) {

                throw new Exception(
                    'Password must contain at least 6 characters.'
                );
            }

            if ($newPassword !== $confirmPassword) {

                throw new Exception(
                    'Passwords do not match.'
                );
            }

            $check = $pdo->prepare("
                SELECT id, username
                FROM users
                WHERE id = ?
                LIMIT 1
            ");

            $check->execute([
                $id
            ]);

            $userToChange =
                $check->fetch(
                    PDO::FETCH_ASSOC
                );

            if (!$userToChange) {

                throw new Exception(
                    'User could not be found.'
                );
            }

            $passwordHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {

                throw new Exception(
                    'Unable to secure the password.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET password_hash = :password_hash
                WHERE id = :id
            ");

            $stmt->execute([
                ':password_hash' => $passwordHash,
                ':id'            => $id
            ]);

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'UPDATE',
                'USERS',
                'Changed password for user "' .
                ($userToChange['username'] ?? '') .
                '".'
            );

            setUserFlashMessage(
                'Password successfully changed.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // DEACTIVATE USER
        // =================================================

        elseif ($action === 'delete') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid user.'
                );
            }

            if (
                intval($_SESSION['user_id']) === $id
            ) {

                throw new Exception(
                    'You cannot deactivate your own account.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'INACTIVE'
                WHERE id = ?
            ");

            $stmt->execute([
                $id
            ]);

            if ($stmt->rowCount() === 0) {

                throw new Exception(
                    'User could not be deactivated.'
                );
            }

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'DEACTIVATE',
                'USERS',
                'Deactivated user account ID #' . $id . '.'
            );

            setUserFlashMessage(
                'User has been deactivated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // LOCK USER
        // =================================================

        elseif ($action === 'lock') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid user.'
                );
            }

            if (
                intval($_SESSION['user_id']) === $id
            ) {

                throw new Exception(
                    'You cannot lock your own account.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'LOCKED'
                WHERE id = ?
            ");

            $stmt->execute([
                $id
            ]);

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'LOCK',
                'USERS',
                'Locked user account ID #' . $id . '.'
            );

            setUserFlashMessage(
                'User account has been locked.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }

        // =================================================
        // ACTIVATE USER
        // =================================================

        elseif ($action === 'activate') {

            $id = intval(
                $_POST['id'] ?? 0
            );

            if ($id <= 0) {

                throw new Exception(
                    'Invalid user.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = 'ACTIVE'
                WHERE id = ?
            ");

            $stmt->execute([
                $id
            ]);

            safeLogActivity(
                $pdo,
                intval($_SESSION['user_id']),
                'ACTIVATE',
                'USERS',
                'Activated user account ID #' . $id . '.'
            );

            setUserFlashMessage(
                'User account has been activated.',
                'success'
            );

            header(
                'Location: ' . $_SERVER['PHP_SELF']
            );

            exit;
        }
    }

    catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'users.php PDO error: ' .
            $e->getMessage()
        );

        setUserFlashMessage(
            'A database error occurred. Please try again.',
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;
    }

    catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'users.php error: ' .
            $e->getMessage()
        );

        setUserFlashMessage(
            $e->getMessage(),
            'danger'
        );

        header(
            'Location: ' . $_SERVER['PHP_SELF']
        );

        exit;
    }
}

// =====================================================
// FETCH INSTRUCTORS
// =====================================================

$instructors = [];

try {

    $stmt = adminPreparedQuery($pdo, "
        SELECT
            id,
            user_id,
            employee_number,
            first_name,
            middle_name,
            last_name,
            email,
            department,
            employment_status,
            status
        FROM instructors
        ORDER BY
            last_name ASC,
            first_name ASC
    ");

    $instructors =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        'users.php instructor loading error: ' .
        $e->getMessage()
    );

    $instructors = [];
}

// =====================================================
// FETCH USERS
// =====================================================

$users = [];

try {

    $stmt = adminPreparedQuery($pdo, "
        SELECT
            u.id,
            u.fullname,
            u.username,
            u.role,
            u.status,
            u.last_login,
            u.created_at,
            u.updated_at,

            i.id AS instructor_id,
            i.employee_number AS instructor_employee_number,
            i.first_name AS instructor_first_name,
            i.middle_name AS instructor_middle_name,
            i.last_name AS instructor_last_name,
            i.department AS instructor_department

        FROM users u

        LEFT JOIN instructors i
            ON i.user_id = u.id

        ORDER BY
            u.fullname ASC
    ");

    $users =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

} catch (PDOException $e) {

    error_log(
        'users.php user loading error: ' .
        $e->getMessage()
    );

    $message =
        'Unable to load users from the database.';

    $messageType = 'danger';

    $users = [];
}

// =====================================================
// STATISTICS
// =====================================================

$totalUsers = count($users);

$activeUsers = 0;
$inactiveUsers = 0;
$lockedUsers = 0;

foreach ($users as $user) {

    if ($user['status'] === 'ACTIVE') {

        $activeUsers++;

    } elseif ($user['status'] === 'LOCKED') {

        $lockedUsers++;

    } else {

        $inactiveUsers++;
    }
}

// =====================================================
// ROLE DISPLAY HELPER
// =====================================================

function getUserRoleDisplay(string $role): string
{
    switch ($role) {

        case 'SUPER_ADMIN':
            return 'Super Administrator';

        case 'SCHEDULING_ADMIN':
            return 'Scheduling Administrator';

        case 'INSTRUCTOR':
            return 'Instructor';

        default:
            return $role;
    }
}

// =====================================================
// STATUS DISPLAY HELPER
// =====================================================

function getUserStatusClass(string $status): string
{
    switch ($status) {

        case 'ACTIVE':
            return 'active';

        case 'LOCKED':
            return 'locked';

        default:
            return 'inactive';
    }
}

function getUserStatusText(string $status): string
{
    switch ($status) {

        case 'ACTIVE':
            return 'Active';

        case 'LOCKED':
            return 'Locked';

        default:
            return 'Inactive';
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

<title>
    Users Management - PITA Smart Scheduler
</title>

<meta
    name="description"
    content="Users Management for Polytechnic Institute of Tabaco Smart Class Scheduling System"
>

<link
    href="../img/pita.ico"
    rel="icon"
>

<link
    href="../img/pita-optimized.png"
    rel="apple-touch-icon"
>

<link
    href="https://fonts.gstatic.com"
    rel="preconnect"
>

<link
    href="https://fonts.googleapis.com/css?family=Open+Sans:300,300i,400,400i,500,500i,600,600i,700,700i|Nunito:300,300i,400,400i,500,500i,600,600i,700,700i|Poppins:300,300i,400,400i,500,500i,600,600i,700,700i"
    rel="stylesheet"
>

<link
    href="../bootstrap/css/bootstrap.min.css"
    rel="stylesheet"
>

<link
    href="../bootstrap-icons/bootstrap-icons.css"
    rel="stylesheet"
>

<link
    href="../assets/vendor/boxicons/css/boxicons.min.css"
    rel="stylesheet"
>

<link
    href="../assets/vendor/quill/quill.snow.css"
    rel="stylesheet"
>

<link
    href="../assets/vendor/quill/quill.bubble.css"
    rel="stylesheet"
>

<link
    href="../assets/vendor/remixicon/remixicon.css"
    rel="stylesheet"
>

<link
    href="../assets/vendor/simple-datatables/style.css"
    rel="stylesheet"
>

<link
    href="../css/style.min.css"
    rel="stylesheet"
>

<style>

body {
    background: #f6f9ff;
}

.main {
    padding-top: 90px;
}

.pagetitle h1 {
    font-weight: 700;
    color: #012970;
}

.header {
    box-shadow:
        0 2px 12px
        rgba(1, 41, 112, 0.08);
}

.header .logo img {
    max-height: 38px;
    margin-right: 8px;
}

.header .logo span {
    font-size: 18px;
    font-weight: 700;
    color: #012970;
}

.sidebar {
    box-shadow:
        0 0 20px
        rgba(1, 41, 112, 0.05);
}

.sidebar-nav .nav-link {
    margin: 5px 10px;
    border-radius: 8px;
    font-weight: 600;
}

.sidebar-nav .nav-link i {
    font-size: 18px;
}

.user-card {
    border: 0;
    border-radius: 14px;
    box-shadow:
        0 4px 18px
        rgba(1, 41, 112, 0.06);
}

.user-card .card-body {
    padding: 24px;
}

.user-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.user-toolbar-left {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.user-search {
    position: relative;
    min-width: 280px;
}

.user-search i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #899bbd;
    font-size: 17px;
}

.user-search input {
    padding-left: 40px;
    height: 42px;
    border-radius: 8px;
    border: 1px solid #dce4ef;
    font-size: 13px;
}

.user-search input:focus {
    border-color: #0d6efd;
    box-shadow:
        0 0 0 0.15rem
        rgba(13, 110, 253, 0.10);
}

.filter-select {
    height: 42px;
    border-radius: 8px;
    border: 1px solid #dce4ef;
    font-size: 13px;
    min-width: 150px;
}

.btn-add-user {
    height: 42px;
    border-radius: 8px;
    padding: 0 17px;
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.btn-add-user i {
    font-size: 18px;
}

.user-table {
    margin-bottom: 0;
}

.user-table thead th {
    background: #f8faff;
    color: #6c757d;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    border-bottom: 1px solid #e5ebf3;
    padding: 14px 12px;
    white-space: nowrap;
}

.user-table tbody td {
    padding: 15px 12px;
    vertical-align: middle;
    border-bottom: 1px solid #edf1f6;
    font-size: 13px;
}

.user-table tbody tr:last-child td {
    border-bottom: 0;
}

.user-table tbody tr:hover {
    background: #fafcff;
}

.user-avatar {
    width: 38px;
    height: 38px;
    min-width: 38px;
    border-radius: 50%;
    background: #eaf2ff;
    color: #0d6efd;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 700;
}

.user-fullname {
    color: #012970;
    font-weight: 700;
}

.user-username {
    color: #899bbd;
    font-size: 11px;
    margin-top: 2px;
}

.username-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 6px;
    background: #eaf2ff;
    color: #0d6efd;
    font-size: 11px;
    font-weight: 700;
}

.role-badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 6px;
    background: #f3eaff;
    color: #6f42c1;
    font-size: 11px;
    font-weight: 700;
}

.role-badge.super-admin {
    background: #fff0f0;
    color: #dc3545;
}

.role-badge.scheduling-admin {
    background: #fff7df;
    color: #b58105;
}

.role-badge.instructor {
    background: #e9f8f0;
    color: #198754;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.status-badge.active {
    background: #e9f8f0;
    color: #198754;
}

.status-badge.inactive {
    background: #f1f3f5;
    color: #6c757d;
}

.status-badge.locked {
    background: #ffe9e9;
    color: #dc3545;
}

.status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

.last-login {
    color: #6c757d;
    font-size: 12px;
    font-weight: 600;
}

.never-login {
    color: #adb5bd;
    font-size: 11px;
    font-style: italic;
}

.user-actions {
    display: flex;
    align-items: center;
    gap: 5px;
}

.user-action-btn {
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #f4f7fb;
    color: #6c757d;
    transition: all 0.2s ease;
}

.user-action-btn:hover {
    transform: translateY(-1px);
}

.user-action-btn.view:hover {
    background: #eaf2ff;
    color: #0d6efd;
}

.user-action-btn.edit:hover {
    background: #fff7df;
    color: #f6b900;
}

.user-action-btn.password:hover {
    background: #f3eaff;
    color: #6f42c1;
}

.user-action-btn.delete:hover {
    background: #ffe9e9;
    color: #dc3545;
}

.user-action-btn.activate:hover {
    background: #e9f8f0;
    color: #198754;
}

.empty-state {
    text-align: center;
    padding: 55px 20px;
    display: none;
}

.empty-state i {
    font-size: 45px;
    color: #c9d4e5;
    margin-bottom: 12px;
}

.empty-state h5 {
    color: #012970;
    font-weight: 700;
    margin-bottom: 5px;
}

.empty-state p {
    color: #899bbd;
    font-size: 13px;
    margin: 0;
}

/* =====================================================
   PAGINATION
===================================================== */

.user-pagination-wrapper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-top: 20px;
    padding-top: 15px;
    border-top: 1px solid #edf1f6;
}

.user-pagination-info {
    color: #899bbd;
    font-size: 12px;
    font-weight: 600;
}

.user-pagination {
    display: flex;
    align-items: center;
    gap: 5px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.user-page-btn {
    min-width: 34px;
    height: 34px;
    padding: 0 9px;
    border: 1px solid #dce4ef;
    background: #fff;
    color: #495057;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s ease;
}

.user-page-btn:hover:not(:disabled) {
    background: #eaf2ff;
    border-color: #0d6efd;
    color: #0d6efd;
}

.user-page-btn.active {
    background: #0d6efd;
    border-color: #0d6efd;
    color: #fff;
}

.user-page-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.user-page-ellipsis {
    min-width: 28px;
    text-align: center;
    color: #899bbd;
    font-size: 12px;
}

/* =====================================================
   MODAL
===================================================== */

.user-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(1, 41, 112, 0.35);
    backdrop-filter: blur(2px);
    z-index: 2000;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.user-modal-overlay.show {
    display: flex;
}

.user-modal {
    width: 100%;
    max-width: 650px;
    max-height: 90vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 14px;
    box-shadow:
        0 15px 50px
        rgba(1, 41, 112, 0.20);
    animation: modalSlideIn 0.2s ease;
}

@keyframes modalSlideIn {

    from {
        opacity: 0;
        transform: translateY(-10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }

}

.user-modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid #edf1f6;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.user-modal-title {
    margin: 0;
    color: #012970;
    font-size: 18px;
    font-weight: 700;
}

.user-modal-subtitle {
    margin: 3px 0 0;
    color: #899bbd;
    font-size: 11px;
}

.modal-close-btn {
    width: 35px;
    height: 35px;
    border: 0;
    border-radius: 7px;
    background: #f4f7fb;
    color: #6c757d;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.modal-close-btn:hover {
    background: #ffe9e9;
    color: #dc3545;
}

.user-modal-body {
    padding: 24px;
}

.form-label {
    font-size: 12px;
    font-weight: 700;
    color: #495057;
    margin-bottom: 7px;
}

.form-control,
.form-select {
    border-radius: 8px;
    border: 1px solid #dce4ef;
    min-height: 42px;
    font-size: 13px;
}

.form-control:focus,
.form-select:focus {
    border-color: #0d6efd;
    box-shadow:
        0 0 0 0.15rem
        rgba(13, 110, 253, 0.10);
}

.user-modal-footer {
    padding: 16px 24px;
    border-top: 1px solid #edf1f6;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
}

.btn-modal {
    min-height: 40px;
    border-radius: 8px;
    padding: 0 17px;
    font-size: 13px;
    font-weight: 600;
}

.password-help {
    margin-top: 5px;
    color: #899bbd;
    font-size: 10px;
}

/* =====================================================
   INSTRUCTOR LINK
===================================================== */

.instructor-help {
    margin-top: 5px;
    color: #899bbd;
    font-size: 10px;
}

.instructor-link-info {
    margin-top: 7px;
    padding: 8px 10px;
    border-radius: 7px;
    background: #e9f8f0;
    color: #198754;
    font-size: 11px;
    font-weight: 600;
}

/* =====================================================
   VIEW USER
===================================================== */

.view-user-value {
    min-height: 42px;
    padding: 11px 13px;
    border: 1px solid #dce4ef;
    border-radius: 8px;
    background: #f8faff;
    color: #012970;
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
}

/* =====================================================
   CONFIRMATION MODAL
===================================================== */

.confirm-modal {
    max-width: 500px;
}

.confirm-content {
    display: flex;
    align-items: flex-start;
    gap: 18px;
}

.confirm-icon {
    width: 50px;
    height: 50px;
    min-width: 50px;
    border-radius: 50%;
    background: #fff3cd;
    color: #dc3545;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.confirm-text {
    flex: 1;
}

.confirm-text h5 {
    margin: 0 0 6px;
    color: #012970;
    font-size: 16px;
    font-weight: 700;
}

.confirm-text p {
    margin: 0 0 8px;
    color: #6c757d;
    font-size: 13px;
    line-height: 1.5;
}

.confirm-user-name {
    display: inline-block;
    padding: 7px 10px;
    margin-bottom: 10px;
    border-radius: 7px;
    background: #eaf2ff;
    color: #012970;
    font-size: 13px;
    font-weight: 700;
}

.warning-text {
    margin-top: 5px !important;
    font-size: 12px !important;
}

.warning-text strong {
    color: #dc3545;
}

/* =====================================================
   TOAST
===================================================== */

.toast-message {
    position: fixed;
    right: 25px;
    bottom: 25px;
    min-width: 320px;
    max-width: 450px;
    padding: 16px 18px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 12px;
    z-index: 99999;
    box-shadow:
        0 8px 25px
        rgba(0, 0, 0, 0.18);
    animation:
        toastSlideIn 0.35s ease forwards;
    font-size: 14px;
    font-weight: 500;
}

.toast-success {
    background: #ffffff;
    color: #198754;
    border-left: 5px solid #198754;
}

.toast-error {
    background: #ffffff;
    color: #dc3545;
    border-left: 5px solid #dc3545;
}

.toast-icon {
    width: 28px;
    height: 28px;
    min-width: 28px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 15px;
}

.toast-success .toast-icon {
    background: #198754;
    color: #ffffff;
}

.toast-error .toast-icon {
    background: #dc3545;
    color: #ffffff;
}

.toast-text {
    flex: 1;
    line-height: 1.5;
}

.toast-close {
    border: none;
    background: transparent;
    font-size: 22px;
    line-height: 1;
    cursor: pointer;
    padding: 0 2px;
    color: #777;
}

.toast-close:hover {
    color: #222;
}

@keyframes toastSlideIn {

    from {
        opacity: 0;
        transform: translateX(100%);
    }

    to {
        opacity: 1;
        transform: translateX(0);
    }

}

@keyframes toastSlideOut {

    from {
        opacity: 1;
        transform: translateX(0);
    }

    to {
        opacity: 0;
        transform: translateX(100%);
    }

}

.toast-message.hide {
    animation:
        toastSlideOut 0.3s ease forwards;
}

/* =====================================================
   FOOTER
===================================================== */

.footer {
    margin-top: 30px;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 576px) {

    .toast-message {
        left: 15px;
        right: 15px;
        bottom: 15px;
        min-width: auto;
        max-width: none;
    }

    .user-pagination-wrapper {
        justify-content: center;
    }

    .user-pagination-info {
        width: 100%;
        text-align: center;
    }

}

@media (max-width: 767px) {

    .main {
        padding-top: 80px;
    }

    .user-toolbar {
        align-items: stretch;
    }

    .user-toolbar-left {
        width: 100%;
    }

    .user-search {
        width: 100%;
        min-width: 0;
    }

    .filter-select {
        flex: 1;
    }

    .btn-add-user {
        width: 100%;
        justify-content: center;
    }

    .user-card .card-body {
        padding: 16px;
    }

    .user-table-wrapper {
        overflow-x: auto;
    }

    .user-table {
        min-width: 1000px;
    }

}

</style>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../css/admin-theme.min.css?v=1" rel="stylesheet">
</head>

<body>

<header
    id="header"
    class="header fixed-top d-flex align-items-center"
>

<div
    class="d-flex align-items-center justify-content-between"
>

    <a
        href="dashboard.php"
        class="logo d-flex align-items-center"
    >

        <img
            src="../img/pita-optimized.png"
            alt="Polytechnic Institute of Tabaco Logo"
            width="60" height="60"
        >

        <span class="d-none d-lg-block">
            PITA - Smart Scheduler
        </span>

    </a>

    <i class="bi bi-list toggle-sidebar-btn"></i>

</div>

</header>

<?php

include __DIR__ . '/includes/sidebar.php';

?>

<main
    id="main"
    class="main"
>

<div class="pagetitle">

    <h1>
        Users Management
    </h1>

    <nav>

        <ol class="breadcrumb">

            <li class="breadcrumb-item">

                <a href="dashboard.php">
                    Home
                </a>

            </li>

            <li class="breadcrumb-item">
                System Management
            </li>

            <li class="breadcrumb-item active">

                <a href="users.php">
                    Users
                </a>

            </li>

        </ol>

    </nav>

</div>

<!-- =================================================
     TOAST MESSAGE
================================================== -->

<?php if ($message !== ''): ?>

<div
    id="toastMessage"
    class="toast-message <?= $messageType === 'success' ? 'toast-success' : 'toast-error' ?>"
    role="alert"
    aria-live="polite"
>

    <div class="toast-icon">

        <?= $messageType === 'success' ? '✓' : '!' ?>

    </div>

    <div class="toast-text">

        <?= htmlspecialchars($message) ?>

    </div>

    <button
        type="button"
        class="toast-close"
        onclick="closeToast()"
        aria-label="Close"
    >

        &times;

    </button>

</div>

<?php endif; ?>

<!-- =================================================
     STATISTICS
================================================== -->

<section class="section">

<div class="row">

    <!-- TOTAL -->

    <div class="col-lg-3 col-md-6">

        <div class="card user-card">

            <div class="card-body">

                <div class="d-flex align-items-center">

                    <div
                        class="rounded-circle d-flex align-items-center justify-content-center"
                        style="
                            width:45px;
                            height:45px;
                            background:#eaf2ff;
                            color:#0d6efd;
                        "
                    >

                        <i class="bi bi-people"></i>

                    </div>

                    <div class="ms-3">

                        <div
                            class="text-muted"
                            style="font-size:12px;"
                        >
                            Total Users
                        </div>

                        <div
                            class="fw-bold"
                            style="
                                font-size:22px;
                                color:#012970;
                            "
                        >

                            <?= $totalUsers ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- ACTIVE -->

    <div class="col-lg-3 col-md-6">

        <div class="card user-card">

            <div class="card-body">

                <div class="d-flex align-items-center">

                    <div
                        class="rounded-circle d-flex align-items-center justify-content-center"
                        style="
                            width:45px;
                            height:45px;
                            background:#e9f8f0;
                            color:#198754;
                        "
                    >

                        <i class="bi bi-check-circle"></i>

                    </div>

                    <div class="ms-3">

                        <div
                            class="text-muted"
                            style="font-size:12px;"
                        >
                            Active Users
                        </div>

                        <div
                            class="fw-bold"
                            style="
                                font-size:22px;
                                color:#198754;
                            "
                        >

                            <?= $activeUsers ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- INACTIVE -->

    <div class="col-lg-3 col-md-6">

        <div class="card user-card">

            <div class="card-body">

                <div class="d-flex align-items-center">

                    <div class="d-flex align-items-center">

                        <div
                            class="rounded-circle d-flex align-items-center justify-content-center"
                            style="
                                width:45px;
                                height:45px;
                                background:#f1f3f5;
                                color:#6c757d;
                            "
                        >

                            <i class="bi bi-person-x"></i>

                        </div>

                        <div class="ms-3">

                            <div
                                class="text-muted"
                                style="font-size:12px;"
                            >
                                Inactive Users
                            </div>

                            <div
                                class="fw-bold"
                                style="
                                    font-size:22px;
                                    color:#6c757d;
                                "
                            >

                                <?= $inactiveUsers ?>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- LOCKED -->

    <div class="col-lg-3 col-md-6">

        <div class="card user-card">

            <div class="card-body">

                <div class="d-flex align-items-center">

                    <div
                        class="rounded-circle d-flex align-items-center justify-content-center"
                        style="
                            width:45px;
                            height:45px;
                            background:#ffe9e9;
                            color:#dc3545;
                        "
                    >

                        <i class="bi bi-lock"></i>

                    </div>

                    <div class="ms-3">

                        <div
                            class="text-muted"
                            style="font-size:12px;"
                        >
                            Locked Users
                        </div>

                        <div
                            class="fw-bold"
                            style="
                                font-size:22px;
                                color:#dc3545;
                            "
                        >

                            <?= $lockedUsers ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

</section>

<!-- =================================================
     USERS TABLE
================================================== -->

<section class="section">

<div class="row">

<div class="col-12">

<div class="card user-card">

<div class="card-body">

<div class="user-toolbar">

<div class="user-toolbar-left">

<div class="user-search">

    <i class="bi bi-search"></i>

    <input
        type="text"
        id="userSearch"
        class="form-control"
        placeholder="Search users..."
    >

</div>

<select
    id="roleFilter"
    class="form-select filter-select"
>

    <option value="ALL">
        All Roles
    </option>

    <option value="SUPER_ADMIN">
        Super Administrator
    </option>

    <option value="SCHEDULING_ADMIN">
        Scheduling Administrator
    </option>

    <option value="INSTRUCTOR">
        Instructor
    </option>

</select>

<select
    id="statusFilter"
    class="form-select filter-select"
>

    <option value="ALL">
        All Status
    </option>

    <option value="ACTIVE">
        Active
    </option>

    <option value="INACTIVE">
        Inactive
    </option>

    <option value="LOCKED">
        Locked
    </option>

</select>

</div>

<button
    type="button"
    class="btn btn-primary btn-add-user"
    id="addUserBtn"
>

    <i class="bi bi-person-plus"></i>

    Add User

</button>

</div>

<div class="user-table-wrapper">

<table
    class="table user-table"
    id="userTable"
>

<thead>

<tr>

    <th>User</th>

    <th>Username</th>

    <th>Role</th>

    <th>Status</th>

    <th>Last Login</th>

    <th>Created</th>

    <th>Actions</th>

</tr>

</thead>

<tbody id="userTableBody">

<?php if (empty($users)): ?>

<tr id="noUsersRow">

<td
    colspan="7"
    class="text-center text-muted py-4"
>

    No users have been added yet.

</td>

</tr>

<?php else: ?>

<?php foreach ($users as $user): ?>

<?php

$userRole =
    $user['role'] ?? '';

$userStatus =
    $user['status'] ?? '';

$roleClass =
    strtolower(
        str_replace(
            '_',
            '-',
            $userRole
        )
    );

$statusClass =
    getUserStatusClass(
        $userStatus
    );

$statusText =
    getUserStatusText(
        $userStatus
    );

$roleText =
    getUserRoleDisplay(
        $userRole
    );

$userFullname =
    $user['fullname'] ?? '';

$initial =
    strtoupper(
        substr(
            trim(
                $userFullname
            ),
            0,
            1
        )
    );

$linkedInstructorName = '';

if (
    !empty($user['instructor_id'])
) {

    $linkedInstructorName =
        trim(
            implode(
                ' ',
                array_filter([
                    $user['instructor_first_name'] ?? '',
                    $user['instructor_middle_name'] ?? '',
                    $user['instructor_last_name'] ?? ''
                ])
            )
        );
}

$searchData =
    strtolower(
        implode(
            ' ',
            [
                $user['fullname'] ?? '',
                $user['username'] ?? '',
                $roleText,
                $userRole,
                $statusText,
                $user['instructor_employee_number'] ?? '',
                $linkedInstructorName,
                $user['instructor_department'] ?? ''
            ]
        )
    );

?>

<tr
    data-user-row="1"
    data-role="<?= htmlspecialchars($userRole) ?>"
    data-status="<?= htmlspecialchars($userStatus) ?>"
    data-search="<?= htmlspecialchars($searchData) ?>"
>

<td>

<div class="d-flex align-items-center gap-2">

<div class="user-avatar">

<?= htmlspecialchars(
    $initial ?: 'U'
) ?>

</div>

<div>

<div class="user-fullname">

<?= htmlspecialchars(
    $userFullname
) ?>

</div>

<div class="user-username">

ID #<?= intval($user['id']) ?>

<?php if ($userRole === 'INSTRUCTOR' && !empty($linkedInstructorName)): ?>

<span class="ms-1">
    • <?= htmlspecialchars($user['instructor_employee_number'] ?? '') ?>
</span>

<?php endif; ?>

</div>

</div>

</div>

</td>

<td>

<span class="username-badge">

@<?= htmlspecialchars(
    $user['username']
) ?>

</span>

</td>

<td>

<span
    class="role-badge <?= htmlspecialchars($roleClass) ?>"
>

<?= htmlspecialchars(
    $roleText
) ?>

</span>

<?php if ($userRole === 'INSTRUCTOR' && !empty($linkedInstructorName)): ?>

<div
    style="
        font-size:10px;
        color:#899bbd;
        margin-top:4px;
        font-weight:600;
    "
>

<?= htmlspecialchars(
    $linkedInstructorName
) ?>

</div>

<?php endif; ?>

</td>

<td>

<span
    class="status-badge <?= htmlspecialchars($statusClass) ?>"
>

<span class="status-dot"></span>

<?= htmlspecialchars(
    $statusText
) ?>

</span>

</td>

<td>

<?php if (!empty($user['last_login'])): ?>

<span class="last-login">

<?= htmlspecialchars(
    date(
        'M d, Y h:i A',
        strtotime(
            $user['last_login']
        )
    )
) ?>

</span>

<?php else: ?>

<span class="never-login">
    Never
</span>

<?php endif; ?>

</td>

<td>

<span class="last-login">

<?= htmlspecialchars(
    date(
        'M d, Y',
        strtotime(
            $user['created_at']
        )
    )
) ?>

</span>

</td>

<td>

<div class="user-actions">

<button
    type="button"
    class="user-action-btn view"
    title="View"
    onclick='viewUser(<?= json_encode(
        $user,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

    <i class="bi bi-eye"></i>

</button>

<button
    type="button"
    class="user-action-btn edit"
    title="Edit"
    onclick='editUser(<?= json_encode(
        $user,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

    <i class="bi bi-pencil"></i>

</button>

<button
    type="button"
    class="user-action-btn password"
    title="Change Password"
    onclick='changePassword(<?= json_encode(
        $user,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

    <i class="bi bi-key"></i>

</button>

<?php if ($userStatus === 'ACTIVE'): ?>

<button
    type="button"
    class="user-action-btn delete"
    title="Deactivate"
    onclick='deleteUser(<?= json_encode(
        $user,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

    <i class="bi bi-person-x"></i>

</button>

<?php else: ?>

<button
    type="button"
    class="user-action-btn activate"
    title="Activate"
    onclick='activateUser(<?= json_encode(
        $user,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    ) ?>)'
>

    <i class="bi bi-person-check"></i>

</button>

<?php endif; ?>

</div>

</td>

</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

<div class="user-pagination-wrapper">

<div
    id="userPaginationInfo"
    class="user-pagination-info"
></div>

<div
    id="userPagination"
    class="user-pagination"
></div>

</div>

<div
    id="emptyState"
    class="empty-state"
>

<i class="bi bi-people"></i>

<h5>
    No Users Found
</h5>

<p>
    No users match your current search or filters.
</p>

</div>

</div>

</div>

</div>

</div>

</section>

</main>

<!-- =====================================================
     ADD / EDIT USER MODAL
====================================================== -->

<div
    id="userModalOverlay"
    class="user-modal-overlay"
>

<div class="user-modal">

<div class="user-modal-header">

<div>

<h5
    class="user-modal-title"
    id="userModalTitle"
>
    Add User
</h5>

<p class="user-modal-subtitle">
    Configure a system user account.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closeUserModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="user-modal-body">

<form
    id="userForm"
    method="POST"
    action=""
>

<input
    type="hidden"
    id="userId"
    name="id"
    value=""
>

<input
    type="hidden"
    id="formAction"
    name="action"
    value="add"
>

<div class="row g-3">

<div class="col-12">

<label
    class="form-label"
    for="fullname"
>
    Full Name
</label>

<input
    type="text"
    id="fullname"
    name="fullname"
    class="form-control"
    placeholder="Enter full name"
    maxlength="150"
    required
>

</div>

<div class="col-md-6">

<label
    class="form-label"
    for="username"
>
    Username
</label>

<input
    type="text"
    id="username"
    name="username"
    class="form-control"
    placeholder="Enter username"
    maxlength="50"
    required
>

</div>

<div
    class="col-md-6"
    id="passwordFieldWrapper"
>

<label
    class="form-label"
    for="password"
>
    Password
</label>

<input
    type="password"
    id="password"
    name="password"
    class="form-control"
    placeholder="Enter password"
    minlength="6"
>

<div class="password-help">
    Minimum of 6 characters.
</div>

</div>

<div class="col-md-6">

<label
    class="form-label"
    for="userRole"
>
    Role
</label>

<select
    id="userRole"
    name="role"
    class="form-select"
    required
>

<option value="">
    Select role
</option>

<option value="SCHEDULING_ADMIN">
    Scheduling Administrator
</option>

<option value="INSTRUCTOR">
    Instructor
</option>

</select>

</div>

<div class="col-md-6">

<label
    class="form-label"
    for="userStatus"
>
    Status
</label>

<select
    id="userStatus"
    name="status"
    class="form-select"
    required
>

<option value="ACTIVE">
    Active
</option>

<option value="INACTIVE">
    Inactive
</option>

<option value="LOCKED">
    Locked
</option>

</select>

</div>

<!-- =================================================
     INSTRUCTOR SELECTION
================================================== -->

<div
    class="col-12"
    id="instructorFieldWrapper"
    style="display:none;"
>

<label
    class="form-label"
    for="instructorId"
>
    Instructor
</label>

<select
    id="instructorId"
    name="instructor_id"
    class="form-select"
>

<option value="">
    Select instructor
</option>

<?php foreach ($instructors as $instructor): ?>

<?php

$instructorName =
    getInstructorFullName(
        $instructor
    );

$hasAccount =
    !empty($instructor['user_id']);

?>

<option
    value="<?= intval($instructor['id']) ?>"
    <?= $hasAccount ? 'data-has-account="1"' : 'data-has-account="0"' ?>
>

<?= htmlspecialchars(
    $instructorName
) ?>

<?php if (!empty($instructor['employee_number'])): ?>

 — <?= htmlspecialchars(
     $instructor['employee_number']
 ) ?>

<?php endif; ?>

<?php if (!empty($instructor['department'])): ?>

 — <?= htmlspecialchars(
     $instructor['department']
 ) ?>

<?php endif; ?>

<?= $hasAccount ? ' — Account already linked' : '' ?>

</option>

<?php endforeach; ?>

</select>

<div class="instructor-help">
    Select the instructor profile that will use this login account.
</div>

<div
    id="instructorLinkInfo"
    class="instructor-link-info"
    style="display:none;"
>
    This instructor is already linked to this account.
</div>

</div>

</div>

</form>

</div>

<div class="user-modal-footer">

<button
    type="button"
    class="btn btn-light btn-modal"
    id="cancelUserModal"
>

Cancel

</button>

<button
    type="submit"
    form="userForm"
    class="btn btn-primary btn-modal"
>

<i class="bi bi-check-lg me-1"></i>

Save User

</button>

</div>

</div>

</div>

<!-- =====================================================
     VIEW USER MODAL
====================================================== -->

<div
    id="viewUserModalOverlay"
    class="user-modal-overlay"
>

<div class="user-modal">

<div class="user-modal-header">

<div>

<h5 class="user-modal-title">
    User Information
</h5>

<p class="user-modal-subtitle">
    View system user details.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closeViewUserModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="user-modal-body">

<div class="row g-3">

<div class="col-12">

<label class="form-label">
    Full Name
</label>

<div
    class="view-user-value"
    id="viewFullname"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Username
</label>

<div
    class="view-user-value"
    id="viewUsername"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Role
</label>

<div
    class="view-user-value"
    id="viewRole"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Status
</label>

<div
    id="viewStatus"
    style="
        min-height:42px;
        display:flex;
        align-items:center;
    "
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Last Login
</label>

<div
    class="view-user-value"
    id="viewLastLogin"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Created
</label>

<div
    class="view-user-value"
    id="viewCreated"
>
    —
</div>

</div>

<div class="col-md-6">

<label class="form-label">
    Updated
</label>

<div
    class="view-user-value"
    id="viewUpdated"
>
    —
</div>

</div>

<div
    class="col-12"
    id="viewInstructorWrapper"
    style="display:none;"
>

<label class="form-label">
    Linked Instructor
</label>

<div
    class="view-user-value"
    id="viewInstructor"
>
    —
</div>

</div>

</div>

</div>

<div class="user-modal-footer">

<button
    type="button"
    class="btn btn-light btn-modal"
    id="closeViewUserModalButton"
>

Close

</button>

</div>

</div>

</div>

<!-- =====================================================
     CHANGE PASSWORD MODAL
====================================================== -->

<div
    id="passwordModalOverlay"
    class="user-modal-overlay"
>

<div class="user-modal">

<div class="user-modal-header">

<div>

<h5 class="user-modal-title">
    Change Password
</h5>

<p class="user-modal-subtitle">
    Set a new password for this user account.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closePasswordModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="user-modal-body">

<div
    style="
        background:#f8faff;
        border:1px solid #dce4ef;
        border-radius:8px;
        padding:12px 14px;
        margin-bottom:20px;
    "
>

<div
    style="
        font-size:11px;
        color:#899bbd;
        font-weight:600;
    "
>
    USER ACCOUNT
</div>

<div
    id="passwordUserName"
    style="
        font-size:14px;
        color:#012970;
        font-weight:700;
        margin-top:2px;
    "
>
    —
</div>

</div>

<form
    id="passwordForm"
    method="POST"
    action=""
>

<input
    type="hidden"
    name="action"
    value="change_password"
>

<input
    type="hidden"
    id="passwordUserId"
    name="id"
    value=""
>

<div class="row g-3">

<div class="col-12">

<label
    class="form-label"
    for="newPassword"
>
    New Password
</label>

<input
    type="password"
    id="newPassword"
    name="new_password"
    class="form-control"
    minlength="6"
    placeholder="Enter new password"
    required
>

<div class="password-help">
    Minimum of 6 characters.
</div>

</div>

<div class="col-12">

<label
    class="form-label"
    for="confirmPassword"
>
    Confirm New Password
</label>

<input
    type="password"
    id="confirmPassword"
    name="confirm_password"
    class="form-control"
    minlength="6"
    placeholder="Re-enter new password"
    required
>

</div>

</div>

</form>

</div>

<div class="user-modal-footer">

<button
    type="button"
    class="btn btn-light btn-modal"
    id="cancelPasswordModal"
>

Cancel

</button>

<button
    type="submit"
    form="passwordForm"
    class="btn btn-primary btn-modal"
>

<i class="bi bi-key me-1"></i>

Change Password

</button>

</div>

</div>

</div>

<!-- =====================================================
     DEACTIVATE USER MODAL
====================================================== -->

<div
    id="deleteUserModalOverlay"
    class="user-modal-overlay"
>

<div class="user-modal confirm-modal">

<div class="user-modal-header">

<div>

<h5 class="user-modal-title">
    Deactivate User
</h5>

<p class="user-modal-subtitle">
    Confirm that you want to deactivate this account.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closeDeleteUserModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="user-modal-body">

<div class="confirm-content">

<div class="confirm-icon">

<i class="bi bi-exclamation-triangle"></i>

</div>

<div class="confirm-text">

<h5>
    Deactivate this user?
</h5>

<p>
    You are about to deactivate:
</p>

<div
    id="deleteUserName"
    class="confirm-user-name"
>
    —
</div>

<p class="warning-text">

The account will remain in the database
but its status will be changed to
<strong>Inactive</strong>.

</p>

</div>

</div>

</div>

<div class="user-modal-footer">

<button
    type="button"
    class="btn btn-light btn-modal"
    id="cancelDeleteUserModal"
>

Cancel

</button>

<button
    type="button"
    class="btn btn-danger btn-modal"
    id="confirmDeleteUserBtn"
>

<i class="bi bi-person-x me-1"></i>

Deactivate

</button>

</div>

</div>

</div>

<!-- =====================================================
     ACTIVATE USER MODAL
====================================================== -->

<div
    id="activateUserModalOverlay"
    class="user-modal-overlay"
>

<div class="user-modal confirm-modal">

<div class="user-modal-header">

<div>

<h5 class="user-modal-title">
    Activate User
</h5>

<p class="user-modal-subtitle">
    Confirm that you want to activate this account.
</p>

</div>

<button
    type="button"
    class="modal-close-btn"
    id="closeActivateUserModal"
>

<i class="bi bi-x-lg"></i>

</button>

</div>

<div class="user-modal-body">

<div class="confirm-content">

<div
    class="confirm-icon"
    style="
        background:#e9f8f0;
        color:#198754;
    "
>

<i class="bi bi-person-check"></i>

</div>

<div class="confirm-text">

<h5>
    Activate this user?
</h5>

<p>
    You are about to activate:
</p>

<div
    id="activateUserName"
    class="confirm-user-name"
>
    —
</div>

<p class="warning-text">

This account will be changed to
<strong style="color:#198754;">
    Active
</strong>.

</p>

</div>

</div>

</div>

<div class="user-modal-footer">

<button
    type="button"
    class="btn btn-light btn-modal"
    id="cancelActivateUserModal"
>

Cancel

</button>

<button
    type="button"
    class="btn btn-success btn-modal"
    id="confirmActivateUserBtn"
>

<i class="bi bi-person-check me-1"></i>

Activate

</button>

</div>

</div>

</div>

<!-- =====================================================
     FOOTER
====================================================== -->

<footer
    id="footer"
    class="footer"
>

<div class="copyright">

<strong>

<span>
    Smart Class Scheduling and
    Conflict Detection System
</span>

</strong>

</div>

<div class="credits">

Polytechnic Institute of Tabaco

</div>

</footer>

<a
    href="#"
    class="back-to-top d-flex align-items-center justify-content-center"
>

<i class="bi bi-arrow-up-short"></i>

</a>

<!-- =====================================================
     VENDOR JS
====================================================== -->

<script src="../assets/vendor/apexcharts/apexcharts.min.js"></script>

<script src="../bootstrap/js/bootstrap.bundle.min.js"></script>

<script src="../assets/vendor/chart.js/chart.umd.js"></script>

<script src="../assets/vendor/echarts/echarts.min.js"></script>

<script src="../assets/vendor/quill/quill.js"></script>

<script src="../assets/vendor/simple-datatables/simple-datatables.js"></script>

<script src="../assets/vendor/tinymce/tinymce.min.js"></script>

<script src="../assets/vendor/php-email-form/validate.js"></script>

<script src="../js/main.min.js"></script>

<script>

// =====================================================
// GLOBAL USER REFERENCES
// =====================================================

let userToDelete = null;
let userToActivate = null;

// =====================================================
// TOAST
// =====================================================

function closeToast() {

    const toast =
        document.getElementById(
            "toastMessage"
        );

    if (!toast) {
        return;
    }

    toast.classList.add("hide");

    setTimeout(
        function () {

            if (toast) {
                toast.remove();
            }

        },
        300
    );
}

// =====================================================
// ROLE DISPLAY
// =====================================================

function getRoleDisplay(role) {

    switch (role) {

        case "SUPER_ADMIN":
            return "Super Administrator";

        case "SCHEDULING_ADMIN":
            return "Scheduling Administrator";

        case "INSTRUCTOR":
            return "Instructor";

        default:
            return role || "—";
    }
}

// =====================================================
// STATUS DISPLAY
// =====================================================

function getStatusDisplay(status) {

    switch (status) {

        case "ACTIVE":
            return "Active";

        case "LOCKED":
            return "Locked";

        case "INACTIVE":
            return "Inactive";

        default:
            return status || "—";
    }
}

// =====================================================
// VIEW USER
// =====================================================

function viewUser(user) {

    document.getElementById(
        "viewFullname"
    ).textContent =
        user.fullname || "—";

    document.getElementById(
        "viewUsername"
    ).textContent =
        user.username
            ? "@" + user.username
            : "—";

    document.getElementById(
        "viewRole"
    ).textContent =
        getRoleDisplay(
            user.role
        );

    const statusElement =
        document.getElementById(
            "viewStatus"
        );

    const status =
        user.status || "INACTIVE";

    let statusClass =
        "inactive";

    if (status === "ACTIVE") {
        statusClass = "active";
    }
    else if (status === "LOCKED") {
        statusClass = "locked";
    }

    statusElement.innerHTML = `
        <span class="status-badge ${statusClass}">
            <span class="status-dot"></span>
            ${getStatusDisplay(status)}
        </span>
    `;

    document.getElementById(
        "viewLastLogin"
    ).textContent =
        user.last_login
            ? formatDateTime(user.last_login)
            : "Never";

    document.getElementById(
        "viewCreated"
    ).textContent =
        user.created_at
            ? formatDateTime(user.created_at)
            : "—";

    document.getElementById(
        "viewUpdated"
    ).textContent =
        user.updated_at
            ? formatDateTime(user.updated_at)
            : "—";

    const instructorWrapper =
        document.getElementById(
            "viewInstructorWrapper"
        );

    const instructorValue =
        document.getElementById(
            "viewInstructor"
        );

    if (
        user.role === "INSTRUCTOR" &&
        user.instructor_id
    ) {

        const instructorName =
            [
                user.instructor_first_name,
                user.instructor_middle_name,
                user.instructor_last_name
            ]
            .filter(Boolean)
            .join(" ");

        instructorValue.textContent =
            (
                instructorName ||
                "Instructor"
            ) +
            (
                user.instructor_employee_number
                    ? " — " +
                      user.instructor_employee_number
                    : ""
            ) +
            (
                user.instructor_department
                    ? " — " +
                      user.instructor_department
                    : ""
            );

        instructorWrapper.style.display =
            "";

    }
    else {

        instructorWrapper.style.display =
            "none";

        instructorValue.textContent =
            "—";
    }

    document.getElementById(
        "viewUserModalOverlay"
    ).classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}

// =====================================================
// DATE FORMAT
// =====================================================

function formatDateTime(value) {

    if (!value) {
        return "—";
    }

    const date =
        new Date(
            value.replace(
                " ",
                "T"
            )
        );

    if (isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString(
        "en-US",
        {
            month: "short",
            day: "2-digit",
            year: "numeric",
            hour: "2-digit",
            minute: "2-digit"
        }
    );
}

// =====================================================
// CLOSE VIEW USER MODAL
// =====================================================

function closeViewUserModal() {

    const overlay =
        document.getElementById(
            "viewUserModalOverlay"
        );

    overlay.classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";
}

// =====================================================
// INSTRUCTOR FIELD
// =====================================================

function updateInstructorField() {

    const role =
        document.getElementById(
            "userRole"
        ).value;

    const wrapper =
        document.getElementById(
            "instructorFieldWrapper"
        );

    const select =
        document.getElementById(
            "instructorId"
        );

    const info =
        document.getElementById(
            "instructorLinkInfo"
        );

    if (role !== "INSTRUCTOR") {

        wrapper.style.display =
            "none";

        select.required =
            false;

        info.style.display =
            "none";

        return;
    }

    wrapper.style.display =
        "";

    select.required =
        true;

    updateInstructorOptionState();
}

// =====================================================
// UPDATE INSTRUCTOR OPTION STATE
// =====================================================

function updateInstructorOptionState() {

    const select =
        document.getElementById(
            "instructorId"
        );

    const info =
        document.getElementById(
            "instructorLinkInfo"
        );

    const selectedOption =
        select.options[
            select.selectedIndex
        ];

    if (!selectedOption) {

        info.style.display =
            "none";

        return;
    }

    const hasAccount =
        selectedOption.dataset.hasAccount ===
        "1";

    const currentUserId =
        document.getElementById(
            "userId"
        ).value;

    /*
     * An option with an existing account is normally
     * disabled. During edit, the currently linked
     * instructor remains selectable.
     */

    if (hasAccount) {

        const selectedInstructorId =
            select.value;

        let isCurrentLink =
            false;

        const currentLinkedInstructorId =
            select.dataset.currentInstructorId || "";

        if (
            currentLinkedInstructorId !== "" &&
            selectedInstructorId ===
                currentLinkedInstructorId
        ) {

            isCurrentLink =
                true;
        }

        if (isCurrentLink) {

            info.textContent =
                "This instructor is already linked to this account.";

            info.style.display =
                "";

        }
        else {

            info.textContent =
                "This instructor already has another user account.";

            info.style.display =
                "";
        }

    }
    else {

        info.style.display =
            "none";
    }
}

// =====================================================
// EDIT USER
// =====================================================

function editUser(user) {

    const overlay =
        document.getElementById(
            "userModalOverlay"
        );

    document.getElementById(
        "userModalTitle"
    ).textContent =
        "Edit User";

    document.getElementById(
        "userId"
    ).value =
        user.id || "";

    document.getElementById(
        "formAction"
    ).value =
        "edit";

    document.getElementById(
        "fullname"
    ).value =
        user.fullname || "";

    document.getElementById(
        "username"
    ).value =
        user.username || "";

    document.getElementById(
        "userRole"
    ).value =
        user.role || "";

    document.getElementById(
        "userStatus"
    ).value =
        user.status || "ACTIVE";

    document.getElementById(
        "password"
    ).required =
        false;

    document.getElementById(
        "password"
    ).value =
        "";

    document.getElementById(
        "passwordFieldWrapper"
    ).style.display =
        "none";

    const instructorSelect =
        document.getElementById(
            "instructorId"
        );

    instructorSelect.dataset.currentInstructorId =
        user.instructor_id
            ? String(user.instructor_id)
            : "";

    instructorSelect.value =
        user.instructor_id
            ? String(user.instructor_id)
            : "";

    updateInstructorField();

    /*
     * Disable instructors that already belong to
     * another account, but keep the current user's
     * linked instructor selectable.
     */

    Array.from(
        instructorSelect.options
    ).forEach(
        function (option) {

            if (!option.value) {
                return;
            }

            const hasAccount =
                option.dataset.hasAccount ===
                "1";

            const isCurrent =
                option.value ===
                instructorSelect.dataset.currentInstructorId;

            option.disabled =
                hasAccount &&
                !isCurrent;
        }
    );

    updateInstructorOptionState();

    overlay.classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}

// =====================================================
// CHANGE PASSWORD
// =====================================================

function changePassword(user) {

    document.getElementById(
        "passwordUserId"
    ).value =
        user.id || "";

    document.getElementById(
        "passwordUserName"
    ).textContent =
        (
            user.fullname ||
            "Unnamed User"
        ) +
        " — @" +
        (
            user.username ||
            ""
        );

    document.getElementById(
        "newPassword"
    ).value =
        "";

    document.getElementById(
        "confirmPassword"
    ).value =
        "";

    document.getElementById(
        "passwordModalOverlay"
    ).classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}

// =====================================================
// DELETE / DEACTIVATE USER
// =====================================================

function deleteUser(user) {

    userToDelete =
        user;

    document.getElementById(
        "deleteUserName"
    ).textContent =
        (
            user.fullname ||
            "Unnamed User"
        ) +
        " — @" +
        (
            user.username ||
            ""
        );

    document.getElementById(
        "deleteUserModalOverlay"
    ).classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}

// =====================================================
// ACTIVATE USER
// =====================================================

function activateUser(user) {

    userToActivate =
        user;

    document.getElementById(
        "activateUserName"
    ).textContent =
        (
            user.fullname ||
            "Unnamed User"
        ) +
        " — @" +
        (
            user.username ||
            ""
        );

    document.getElementById(
        "activateUserModalOverlay"
    ).classList.add(
        "show"
    );

    document.body.style.overflow =
        "hidden";
}

// =====================================================
// CLOSE DEACTIVATE MODAL
// =====================================================

function closeDeleteUserModal() {

    document.getElementById(
        "deleteUserModalOverlay"
    ).classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

    userToDelete =
        null;
}

// =====================================================
// CLOSE ACTIVATE MODAL
// =====================================================

function closeActivateUserModal() {

    document.getElementById(
        "activateUserModalOverlay"
    ).classList.remove(
        "show"
    );

    document.body.style.overflow =
        "";

    userToActivate =
        null;
}

// =====================================================
// DOM READY
// =====================================================

document.addEventListener(
    "DOMContentLoaded",
    function () {

        // =================================================
        // ELEMENTS
        // =================================================

        const userOverlay =
            document.getElementById(
                "userModalOverlay"
            );

        const addButton =
            document.getElementById(
                "addUserBtn"
            );

        const closeUserButton =
            document.getElementById(
                "closeUserModal"
            );

        const cancelUserButton =
            document.getElementById(
                "cancelUserModal"
            );

        const userForm =
            document.getElementById(
                "userForm"
            );

        const userModalTitle =
            document.getElementById(
                "userModalTitle"
            );

        const passwordFieldWrapper =
            document.getElementById(
                "passwordFieldWrapper"
            );

        const passwordInput =
            document.getElementById(
                "password"
            );

        const roleInput =
            document.getElementById(
                "userRole"
            );

        const instructorSelect =
            document.getElementById(
                "instructorId"
            );

        // =================================================
        // SEARCH / FILTER
        // =================================================

        const searchInput =
            document.getElementById(
                "userSearch"
            );

        const roleFilter =
            document.getElementById(
                "roleFilter"
            );

        const statusFilter =
            document.getElementById(
                "statusFilter"
            );

        const tableBody =
            document.getElementById(
                "userTableBody"
            );

        const emptyState =
            document.getElementById(
                "emptyState"
            );

        // =================================================
        // PAGINATION
        // =================================================

        const pagination =
            document.getElementById(
                "userPagination"
            );

        const paginationInfo =
            document.getElementById(
                "userPaginationInfo"
            );

        const ROWS_PER_PAGE =
            10;

        let currentUserPage =
            1;

        // =================================================
        // VIEW MODAL
        // =================================================

        const viewOverlay =
            document.getElementById(
                "viewUserModalOverlay"
            );

        const closeViewButton =
            document.getElementById(
                "closeViewUserModal"
            );

        const closeViewButtonBottom =
            document.getElementById(
                "closeViewUserModalButton"
            );

        // =================================================
        // PASSWORD MODAL
        // =================================================

        const passwordOverlay =
            document.getElementById(
                "passwordModalOverlay"
            );

        const closePasswordButton =
            document.getElementById(
                "closePasswordModal"
            );

        const cancelPasswordButton =
            document.getElementById(
                "cancelPasswordModal"
            );

        // =================================================
        // DELETE MODAL
        // =================================================

        const deleteOverlay =
            document.getElementById(
                "deleteUserModalOverlay"
            );

        const closeDeleteButton =
            document.getElementById(
                "closeDeleteUserModal"
            );

        const cancelDeleteButton =
            document.getElementById(
                "cancelDeleteUserModal"
            );

        const confirmDeleteButton =
            document.getElementById(
                "confirmDeleteUserBtn"
            );

        // =================================================
        // ACTIVATE MODAL
        // =================================================

        const activateOverlay =
            document.getElementById(
                "activateUserModalOverlay"
            );

        const closeActivateButton =
            document.getElementById(
                "closeActivateUserModal"
            );

        const cancelActivateButton =
            document.getElementById(
                "cancelActivateUserModal"
            );

        const confirmActivateButton =
            document.getElementById(
                "confirmActivateUserBtn"
            );

        // =================================================
        // AUTO CLOSE TOAST
        // =================================================

        const toast =
            document.getElementById(
                "toastMessage"
            );

        if (toast) {

            setTimeout(
                function () {

                    closeToast();

                },
                4000
            );
        }

        // =================================================
        // ROLE CHANGE
        // =================================================

        roleInput.addEventListener(
            "change",
            function () {

                if (
                    roleInput.value !==
                    "INSTRUCTOR"
                ) {

                    instructorSelect.value =
                        "";

                    instructorSelect.dataset.currentInstructorId =
                        "";

                }

                updateInstructorField();

            }
        );

        // =================================================
        // INSTRUCTOR CHANGE
        // =================================================

        instructorSelect.addEventListener(
            "change",
            function () {

                updateInstructorOptionState();

            }
        );

        // =================================================
        // OPEN ADD USER
        // =================================================

        addButton.addEventListener(
            "click",
            function () {

                userForm.reset();

                document.getElementById(
                    "userId"
                ).value =
                    "";

                document.getElementById(
                    "formAction"
                ).value =
                    "add";

                document.getElementById(
                    "userStatus"
                ).value =
                    "ACTIVE";

                instructorSelect.dataset.currentInstructorId =
                    "";

                Array.from(
                    instructorSelect.options
                ).forEach(
                    function (option) {

                        if (!option.value) {
                            return;
                        }

                        option.disabled =
                            option.dataset.hasAccount ===
                            "1";
                    }
                );

                passwordFieldWrapper.style.display =
                    "";

                passwordInput.required =
                    true;

                userModalTitle.textContent =
                    "Add User";

                updateInstructorField();

                userOverlay.classList.add(
                    "show"
                );

                document.body.style.overflow =
                    "hidden";

            }
        );

        // =================================================
        // CLOSE USER MODAL
        // =================================================

        function closeUserModal() {

            userOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

            userForm.reset();

            document.getElementById(
                "userId"
            ).value =
                "";

            document.getElementById(
                "formAction"
            ).value =
                "add";

            passwordFieldWrapper.style.display =
                "";

            passwordInput.required =
                true;

            instructorSelect.dataset.currentInstructorId =
                "";

            Array.from(
                instructorSelect.options
            ).forEach(
                function (option) {

                    if (!option.value) {
                        return;
                    }

                    option.disabled =
                        option.dataset.hasAccount ===
                        "1";
                }
            );

            document.getElementById(
                "instructorLinkInfo"
            ).style.display =
                "none";

            userModalTitle.textContent =
                "Add User";

            updateInstructorField();
        }

        closeUserButton.addEventListener(
            "click",
            closeUserModal
        );

        cancelUserButton.addEventListener(
            "click",
            closeUserModal
        );

        // =================================================
        // FORM SUBMIT VALIDATION
        // =================================================

        userForm.addEventListener(
            "submit",
            function (event) {

                const selectedRole =
                    roleInput.value;

                if (
                    selectedRole ===
                    "INSTRUCTOR"
                ) {

                    if (
                        !instructorSelect.value
                    ) {

                        event.preventDefault();

                        alert(
                            "Please select an instructor."
                        );

                        instructorSelect.focus();

                        return;
                    }

                    const selectedOption =
                        instructorSelect.options[
                            instructorSelect.selectedIndex
                        ];

                    const hasAccount =
                        selectedOption &&
                        selectedOption.dataset.hasAccount ===
                        "1";

                    const currentInstructorId =
                        instructorSelect.dataset.currentInstructorId ||
                        "";

                    if (
                        hasAccount &&
                        instructorSelect.value !==
                            currentInstructorId
                    ) {

                        event.preventDefault();

                        alert(
                            "The selected instructor already has another user account."
                        );

                        instructorSelect.focus();

                        return;
                    }
                }

                if (
                    document.getElementById(
                        "formAction"
                    ).value === "add"
                ) {

                    if (
                        passwordInput.value.length <
                        6
                    ) {

                        event.preventDefault();

                        alert(
                            "Password must contain at least 6 characters."
                        );

                        passwordInput.focus();

                        return;
                    }
                }
            }
        );

        // =================================================
        // CLICK OUTSIDE USER MODAL
        // =================================================

        userOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    userOverlay
                ) {

                    closeUserModal();

                }

            }
        );

        // =================================================
        // VIEW MODAL
        // =================================================

        closeViewButton.addEventListener(
            "click",
            closeViewUserModal
        );

        closeViewButtonBottom.addEventListener(
            "click",
            closeViewUserModal
        );

        viewOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    viewOverlay
                ) {

                    closeViewUserModal();

                }

            }
        );

        // =================================================
        // PASSWORD MODAL
        // =================================================

        function closePasswordModal() {

            passwordOverlay.classList.remove(
                "show"
            );

            document.body.style.overflow =
                "";

            document.getElementById(
                "passwordForm"
            ).reset();

            document.getElementById(
                "passwordUserId"
            ).value =
                "";
        }

        closePasswordButton.addEventListener(
            "click",
            closePasswordModal
        );

        cancelPasswordButton.addEventListener(
            "click",
            closePasswordModal
        );

        passwordOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    passwordOverlay
                ) {

                    closePasswordModal();

                }

            }
        );

        // =================================================
        // DELETE MODAL
        // =================================================

        closeDeleteButton.addEventListener(
            "click",
            closeDeleteUserModal
        );

        cancelDeleteButton.addEventListener(
            "click",
            closeDeleteUserModal
        );

        deleteOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    deleteOverlay
                ) {

                    closeDeleteUserModal();

                }

            }
        );

        // =================================================
        // CONFIRM DELETE
        // =================================================

        confirmDeleteButton.addEventListener(
            "click",
            function () {

                if (!userToDelete) {
                    return;
                }

                const form =
                    document.createElement(
                        "form"
                    );

                form.method =
                    "POST";

                form.action =
                    "";

                const actionInput =
                    document.createElement(
                        "input"
                    );

                actionInput.type =
                    "hidden";

                actionInput.name =
                    "action";

                actionInput.value =
                    "delete";

                const idInput =
                    document.createElement(
                        "input"
                    );

                idInput.type =
                    "hidden";

                idInput.name =
                    "id";

                idInput.value =
                    userToDelete.id;

                form.appendChild(
                    actionInput
                );

                form.appendChild(
                    idInput
                );

                document.body.appendChild(
                    form
                );

                form.submit();

            }
        );

        // =================================================
        // ACTIVATE MODAL
        // =================================================

        closeActivateButton.addEventListener(
            "click",
            closeActivateUserModal
        );

        cancelActivateButton.addEventListener(
            "click",
            closeActivateUserModal
        );

        activateOverlay.addEventListener(
            "click",
            function (event) {

                if (
                    event.target ===
                    activateOverlay
                ) {

                    closeActivateUserModal();

                }

            }
        );

        // =================================================
        // CONFIRM ACTIVATE
        // =================================================

        confirmActivateButton.addEventListener(
            "click",
            function () {

                if (!userToActivate) {
                    return;
                }

                const form =
                    document.createElement(
                        "form"
                    );

                form.method =
                    "POST";

                form.action =
                    "";

                const actionInput =
                    document.createElement(
                        "input"
                    );

                actionInput.type =
                    "hidden";

                actionInput.name =
                    "action";

                actionInput.value =
                    "activate";

                const idInput =
                    document.createElement(
                        "input"
                    );

                idInput.type =
                    "hidden";

                idInput.name =
                    "id";

                idInput.value =
                    userToActivate.id;

                form.appendChild(
                    actionInput
                );

                form.appendChild(
                    idInput
                );

                document.body.appendChild(
                    form
                );

                form.submit();

            }
        );

        // =================================================
        // ESC KEY
        // =================================================

        document.addEventListener(
            "keydown",
            function (event) {

                if (
                    event.key !==
                    "Escape"
                ) {
                    return;
                }

                if (
                    userOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeUserModal();

                    return;
                }

                if (
                    viewOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeViewUserModal();

                    return;
                }

                if (
                    passwordOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closePasswordModal();

                    return;
                }

                if (
                    deleteOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeDeleteUserModal();

                    return;
                }

                if (
                    activateOverlay.classList.contains(
                        "show"
                    )
                ) {

                    closeActivateUserModal();

                }

            }
        );

        // =================================================
        // GET ALL USER ROWS
        // =================================================

        function getUserRows() {

            return Array.from(
                tableBody.querySelectorAll(
                    'tr[data-user-row="1"]'
                )
            );
        }

        // =================================================
        // GET FILTERED USER ROWS
        // =================================================

        function getFilteredUserRows() {

            const searchValue =
                (
                    searchInput.value ||
                    ""
                )
                .toLowerCase()
                .trim();

            const selectedRole =
                roleFilter.value;

            const selectedStatus =
                statusFilter.value;

            return getUserRows().filter(
                function (row) {

                    const searchData =
                        (
                            row.dataset.search ||
                            ""
                        )
                        .toLowerCase()
                        .trim();

                    const rowRole =
                        row.dataset.role ||
                        "";

                    const rowStatus =
                        row.dataset.status ||
                        "";

                    const matchesSearch =
                        searchValue === "" ||
                        searchData.includes(
                            searchValue
                        );

                    const matchesRole =
                        selectedRole === "ALL" ||
                        rowRole === selectedRole;

                    const matchesStatus =
                        selectedStatus === "ALL" ||
                        rowStatus === selectedStatus;

                    return (
                        matchesSearch &&
                        matchesRole &&
                        matchesStatus
                    );

                }
            );
        }

        // =================================================
        // CREATE PAGINATION BUTTON
        // =================================================

        function createUserPageButton(
            label,
            page,
            disabled = false,
            active = false,
            title = ""
        ) {

            const button =
                document.createElement(
                    "button"
                );

            button.type =
                "button";

            button.className =
                "user-page-btn";

            if (active) {

                button.classList.add(
                    "active"
                );
            }

            button.textContent =
                label;

            if (title) {
                button.title =
                    title;
            }

            button.disabled =
                disabled;

            if (
                !disabled &&
                !active
            ) {

                button.addEventListener(
                    "click",
                    function () {

                        currentUserPage =
                            page;

                        renderUsers();

                    }
                );
            }

            return button;
        }

        // =================================================
        // ADD PAGE BUTTON
        // =================================================

        function addUserPageButton(
            container,
            page,
            label = page,
            active = false
        ) {

            container.appendChild(
                createUserPageButton(
                    label,
                    page,
                    false,
                    active
                )
            );
        }

        // =================================================
        // ADD ELLIPSIS
        // =================================================

        function addUserPageEllipsis(
            container
        ) {

            const span =
                document.createElement(
                    "span"
                );

            span.className =
                "user-page-ellipsis";

            span.textContent =
                "...";

            container.appendChild(
                span
            );
        }

        // =================================================
        // RENDER PAGINATION
        // =================================================

        function renderUserPagination(
            totalRows,
            totalPages,
            startIndex,
            endIndex
        ) {

            pagination.innerHTML =
                "";

            if (totalRows === 0) {

                paginationInfo.textContent =
                    "";

                return;
            }

            paginationInfo.textContent =
                "Showing " +
                (startIndex + 1) +
                " to " +
                endIndex +
                " of " +
                totalRows +
                " users";

            if (totalPages <= 1) {
                return;
            }

            const previousButton =
                createUserPageButton(
                    "‹",
                    currentUserPage - 1,
                    currentUserPage === 1,
                    false,
                    "Previous"
                );

            pagination.appendChild(
                previousButton
            );

            if (totalPages <= 7) {

                for (
                    let page = 1;
                    page <= totalPages;
                    page++
                ) {

                    addUserPageButton(
                        pagination,
                        page,
                        page,
                        page === currentUserPage
                    );
                }

            }
            else {

                addUserPageButton(
                    pagination,
                    1,
                    1,
                    currentUserPage === 1
                );

                if (
                    currentUserPage > 4
                ) {

                    addUserPageEllipsis(
                        pagination
                    );
                }

                const startPage =
                    Math.max(
                        2,
                        currentUserPage - 1
                    );

                const endPage =
                    Math.min(
                        totalPages - 1,
                        currentUserPage + 1
                    );

                for (
                    let page = startPage;
                    page <= endPage;
                    page++
                ) {

                    addUserPageButton(
                        pagination,
                        page,
                        page,
                        page === currentUserPage
                    );
                }

                if (
                    currentUserPage <
                    totalPages - 3
                ) {

                    addUserPageEllipsis(
                        pagination
                    );
                }

                addUserPageButton(
                    pagination,
                    totalPages,
                    totalPages,
                    currentUserPage === totalPages
                );
            }

            const nextButton =
                createUserPageButton(
                    "›",
                    currentUserPage + 1,
                    currentUserPage === totalPages,
                    false,
                    "Next"
                );

            pagination.appendChild(
                nextButton
            );
        }

        // =================================================
        // RENDER USERS
        // =================================================

        function renderUsers() {

            const allRows =
                getUserRows();

            const filteredRows =
                getFilteredUserRows();

            const totalRows =
                filteredRows.length;

            const totalPages =
                Math.max(
                    1,
                    Math.ceil(
                        totalRows /
                        ROWS_PER_PAGE
                    )
                );

            if (
                currentUserPage >
                totalPages
            ) {

                currentUserPage =
                    totalPages;
            }

            const startIndex =
                (
                    currentUserPage - 1
                ) *
                ROWS_PER_PAGE;

            const endIndex =
                Math.min(
                    startIndex +
                    ROWS_PER_PAGE,
                    totalRows
                );

            const visibleRows =
                filteredRows.slice(
                    startIndex,
                    endIndex
                );

            allRows.forEach(
                function (row) {

                    row.style.display =
                        "none";

                }
            );

            visibleRows.forEach(
                function (row) {

                    row.style.display =
                        "";

                }
            );

            const noUsersRow =
                document.getElementById(
                    "noUsersRow"
                );

            if (noUsersRow) {

                noUsersRow.style.display =
                    "none";
            }

            if (totalRows === 0) {

                emptyState.style.display =
                    "block";

            }
            else {

                emptyState.style.display =
                    "none";
            }

            renderUserPagination(
                totalRows,
                totalPages,
                startIndex,
                endIndex
            );
        }

        // =================================================
        // SEARCH
        // =================================================

        searchInput.addEventListener(
            "input",
            function () {

                currentUserPage =
                    1;

                renderUsers();

            }
        );

        // =================================================
        // ROLE FILTER
        // =================================================

        roleFilter.addEventListener(
            "change",
            function () {

                currentUserPage =
                    1;

                renderUsers();

            }
        );

        // =================================================
        // STATUS FILTER
        // =================================================

        statusFilter.addEventListener(
            "change",
            function () {

                currentUserPage =
                    1;

                renderUsers();

            }
        );

        // =================================================
        // INITIAL RENDER
        // =================================================

        renderUsers();

    }
);

</script>

</body>

</html>

