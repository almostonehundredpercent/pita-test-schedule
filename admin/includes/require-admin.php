<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    startApplicationSession();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$adminAllowedRoles = ['SUPER_ADMIN', 'SCHEDULING_ADMIN'];
if (!in_array($_SESSION['role'] ?? '', $adminAllowedRoles, true)) {
    http_response_code(403);
    exit('You do not have permission to access this page.');
}
