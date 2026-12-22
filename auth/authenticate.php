<?php
require_once __DIR__ . '/../config/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login');
}

startApplicationSession();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/activity-log.php';

$loginQueryOptions = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
    ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
    : [];

// =====================================================
// GET LOGIN DATA
// =====================================================

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';


function looksLikeSqlInjection(string $input): bool
{
    $patterns = [

        // Common authentication bypass patterns
        "/'\s*OR\s*'?\d*'?\s*=\s*'?\d*'?/i",
        "/'\s*OR\s+1\s*=\s*1/i",
        "/'\s*AND\s+1\s*=\s*1/i",
        "/'\s*OR\s+'[^']*'\s*=\s*'[^']*'/i",

        // SQL comment patterns commonly used in injection
        "/--\s*$/i",
        "/#\s*$/i",
        "/\/\*.*\*\//is",

        // UNION-based injection
        "/\bUNION\s+(ALL\s+)?SELECT\b/i",

        // SQL keywords combined with quote manipulation
        "/'\s*(OR|AND)\s+/i",

        // Common SQL statement manipulation
        "/\bDROP\s+TABLE\b/i",
        "/\bALTER\s+TABLE\b/i",
        "/\bTRUNCATE\s+TABLE\b/i",
        "/\bINSERT\s+INTO\b/i",
        "/\bDELETE\s+FROM\b/i",
        "/\bUPDATE\s+\w+\s+SET\b/i",

        // SQL conditional functions / expressions
        "/\bSLEEP\s*\(/i",
        "/\bBENCHMARK\s*\(/i",

    ];

    foreach ($patterns as $pattern) {

        if (preg_match($pattern, $input)) {
            return true;
        }
    }

    return false;
}




$sqlInjectionDetected = looksLikeSqlInjection($username);


if ($sqlInjectionDetected) {


    logActivity(
        $pdo,
        null,
        'SECURITY_ALERT',
        'SQL_INJECTION',
        'Possible SQL injection input detected during authentication. Attempt was processed using a prepared statement.'
    );
}


// =====================================================
// VALIDATE INPUT
// =====================================================

if ($username === '' || $password === '') {



    logActivity(
        $pdo,
        null,
        'LOGIN_FAILED',
        'AUTH',
        'Login attempt failed because username or password was not provided.'
    );


    $_SESSION['login_error'] =
        'Please enter your username and password.';

    $_SESSION['login_error_username'] = $username;
    redirect('login');
}


// =====================================================
// FIND USER
// =====================================================

try {



    $stmt = $pdo->prepare("
        SELECT
            id,
            fullname,
            username,
            password_hash,
            role,
            status
        FROM users
        WHERE username = ?
        LIMIT 1
    ", $loginQueryOptions);

    $stmt->execute([
        $username
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);


    // =================================================
    // USER NOT FOUND
    // =================================================

    if (!$user) {

        logActivity(
            $pdo,
            null,
            'LOGIN_FAILED',
            'AUTH',
            'Failed login attempt. Username was not found.'
        );


        $_SESSION['login_error'] =
            'Invalid username or password.';

        $_SESSION['login_error_username'] = $username;
        redirect('login');
    }


    // =================================================
    // VERIFY PASSWORD
    // =================================================

    if (!password_verify(
        $password,
        $user['password_hash']
    )) {

        logActivity(
            $pdo,
            (int) $user['id'],
            'LOGIN_FAILED',
            'AUTH',
            'Invalid password entered for the account.'
        );


        $_SESSION['login_error'] =
            'Invalid username or password.';

        $_SESSION['login_error_username'] = $username;
        redirect('login');
    }


    // =================================================
    // CHECK ACCOUNT STATUS AFTER PASSWORD VALIDATION
    // =================================================

    if ($user['status'] !== 'ACTIVE') {
        $claimStmt = $pdo->prepare('SELECT verification_status FROM student_account_claims WHERE user_id = ? LIMIT 1');
        $claimStmt->execute([(int) $user['id']]);
        $claimStatus = strtoupper((string) $claimStmt->fetchColumn());
        $isRejectedDuplicate = strtoupper((string) $user['role']) === 'STUDENT' && $claimStatus === 'REJECTED';

        logActivity(
            $pdo,
            (int) $user['id'],
            'LOGIN_FAILED',
            'AUTH',
            $isRejectedDuplicate
                ? 'Student login blocked because this student number is already verified on another account.'
                : 'Login attempt blocked because the account is not active.'
        );

        $_SESSION['login_error'] = $isRejectedDuplicate
            ? 'This student number has already been verified on another account. Use your own student ID or contact the registrar.'
            : 'Your account is not active.';

        $_SESSION['login_error_username'] = $username;
        redirect('login');
    }


    // =================================================
    // LOGIN SUCCESSFUL
    // =================================================

    if (!in_array($user['role'], ['SUPER_ADMIN','SCHEDULING_ADMIN'], true)) {
        $_SESSION['login_error'] = 'Only scheduling administrators can sign in.';
        $_SESSION['login_error_username'] = $username;
        redirect('login');
        exit;
    }
    session_regenerate_id(true);


    $_SESSION['user_id'] =
        $user['id'];

    $_SESSION['fullname'] =
        $user['fullname'];

    $_SESSION['username'] =
        $user['username'];

    $_SESSION['role'] =
        $user['role'];


    // =================================================
    // UPDATE LAST LOGIN
    // =================================================

    $update = $pdo->prepare("
        UPDATE users
        SET last_login = NOW()
        WHERE id = ?
    ", $loginQueryOptions);

    $update->execute([
        $user['id']
    ]);


    // =================================================
    // RECORD SUCCESSFUL LOGIN
    // =================================================

    logActivity(
        $pdo,
        (int) $user['id'],
        'LOGIN_SUCCESS',
        'AUTH',
        'User successfully logged in.'
    );


    if (isset($_COOKIE['remember_username'])) {

        setcookie(
            'remember_username',
            '',
            time() - 3600,
            '/',
            '',
            false,
            true
        );

        unset($_COOKIE['remember_username']);
    }


    // =================================================
    // REDIRECT BASED ON ROLE
    // =================================================

    switch ($user['role']) {

        case 'SUPER_ADMIN':
        case 'SCHEDULING_ADMIN':

            redirect('admin/dashboard');

            break;


        case 'INSTRUCTOR':

            redirect('instructor/dashboard');

            break;


        case 'STUDENT':

            redirect('student/dashboard');

            break;


        default:

            logActivity(
                $pdo,
                (int) $user['id'],
                'LOGIN_FAILED',
                'AUTH',
                'Login rejected because the account role is invalid.'
            );


            session_destroy();

            startApplicationSession();

            $_SESSION['login_error'] =
                'Invalid account role.';

            $_SESSION['login_error_username'] = $username;
            redirect('login');

            break;
    }

    exit;


} catch (PDOException $e) {


    logActivity(
        $pdo,
        null,
        'SYSTEM_ERROR',
        'AUTH',
        'A database error occurred during authentication.'
    );


    $_SESSION['login_error'] =
        'Unable to process your login at this time. Please try again.';

    $_SESSION['login_error_username'] = $username;
    redirect('login');
}

