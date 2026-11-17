<?php
require_once __DIR__ . '/config/session.php';

startApplicationSession();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/activity-log.php';


// =====================================================
// GET CURRENT USER INFORMATION BEFORE DESTROYING SESSION
// =====================================================

$userId = isset($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : null;

$fullname = $_SESSION['fullname']
    ?? $_SESSION['username']
    ?? 'User';


// =====================================================
// RECORD LOGOUT ACTIVITY
// =====================================================

if ($userId !== null) {

    logActivity(
        $pdo,
        $userId,
        'LOGOUT',
        'AUTH',
        $fullname . ' logged out of the system.'
    );
}


// =====================================================
// CLEAR SESSION DATA
// =====================================================

$_SESSION = [];


// =====================================================
// DELETE SESSION COOKIE
// =====================================================

if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();


// =====================================================
// REDIRECT TO LOGIN
// =====================================================

header('Location: login.php');
exit;