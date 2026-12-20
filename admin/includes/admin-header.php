<?php include __DIR__ . '/sidebar.php'; ?>
<link rel="stylesheet" href="/css/admin-workspace-header.css?v=1">
<script src="/js/admin-workspace-header.js?v=1" defer></script>
<header id="header" class="header admin-workspace-header d-flex align-items-center" data-admin-csrf-token="<?= htmlspecialchars((string)($_SESSION['admin_csrf_token'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <div class="d-flex align-items-center justify-content-between">
        <button type="button" class="bi bi-list toggle-sidebar-btn" aria-label="Toggle navigation"></button>
    </div>
    <?php if (!empty($showSchedulingBreadcrumb) || isset($adminBreadcrumbPage)): ?>
    <nav class="header-context" aria-label="Breadcrumb">
        <?php if (!empty($adminBreadcrumbHref)): ?>
        <a href="<?= htmlspecialchars($adminBreadcrumbHref, ENT_QUOTES, 'UTF-8') ?>">Administration</a>
        <?php else: ?>
        <span>Administration</span>
        <?php endif; ?>
        <span aria-hidden="true">/</span><span aria-current="page"><?= htmlspecialchars($adminBreadcrumbPage ?? 'Scheduling', ENT_QUOTES, 'UTF-8') ?></span>
    </nav>
    <?php else: ?>
    <div class="header-context">
        <i class="bi bi-grid-1x2" aria-hidden="true"></i>
        Administration workspace
    </div>
    <?php endif; ?>
    <?php if (isset($adminHeaderName)): ?>
    <span class="admin-workspace-name ms-auto"><?= htmlspecialchars($adminHeaderName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
    <?php endif; ?>
</header>
