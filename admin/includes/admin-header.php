<header id="header" class="header fixed-top d-flex align-items-center" data-admin-csrf-token="<?= htmlspecialchars((string)($_SESSION['admin_csrf_token'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <div class="d-flex align-items-center justify-content-between">
        <button type="button" class="bi bi-list toggle-sidebar-btn" aria-label="Toggle navigation"></button>
    </div>
    <div class="header-context">
        <i class="bi bi-grid-1x2" aria-hidden="true"></i>
        Administration workspace
    </div>
</header>

<?php include __DIR__ . '/sidebar.php'; ?>
