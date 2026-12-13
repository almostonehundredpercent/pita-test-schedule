<?php
$portalRole = (string)($_SESSION['role'] ?? '');
$portalName = (string)($_SESSION['fullname'] ?? $_SESSION['username'] ?? 'User');
$portalInitials = portal_initials($portalName);
$portalRoleName = portal_role_name($portalRole);
$portalDashboard = portal_dashboard_path($portalRole);
$portalPage = basename($_SERVER['PHP_SELF'] ?? '');
$portalIsProfile = $portalPage === 'profile.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f7ff">
    <title><?= portal_escape($pageTitle ?? 'Portal') ?> · PITA Class Scheduling</title>
    <link rel="icon" href="../img/pita.ico">
    <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="../bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="../css/portal.css">
</head>
<body class="portal-body portal-role-<?= portal_escape(strtolower($portalRole)) ?>">
<header class="portal-topbar">
    <a class="portal-brand" href="<?= portal_escape($portalDashboard) ?>">
        <span class="portal-brand-mark"><img src="../img/pita.png" alt=""></span>
        <span><strong>PITA</strong><small>Class Scheduling</small></span>
    </a>
    <nav class="portal-nav" aria-label="Main navigation">
        <a class="<?= !$portalIsProfile ? 'is-active' : '' ?>" href="<?= portal_escape($portalDashboard) ?>">
            <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>My schedule</span>
        </a>
        <a class="<?= $portalIsProfile ? 'is-active' : '' ?>" href="../portal/profile.php">
            <i class="bi bi-person-circle" aria-hidden="true"></i><span>Profile</span>
        </a>
    </nav>
    <div class="portal-account">
        <span class="portal-avatar" aria-hidden="true"><?= portal_escape($portalInitials) ?></span>
        <span class="portal-account-name"><strong><?= portal_escape($portalName) ?></strong><small><?= portal_escape($portalRoleName) ?></small></span>
        <a class="portal-logout" href="../logout.php" aria-label="Log out" title="Log out"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></a>
    </div>
</header>
<main class="portal-main">
