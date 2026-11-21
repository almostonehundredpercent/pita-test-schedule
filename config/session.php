<?php
declare(strict_types=1);

require_once __DIR__ . '/url.php';

$applicationSessionDriver = strtolower(getenv('DB_DRIVER') ?: 'mysql');
if ($applicationSessionDriver === 'pgsql') {
    require_once __DIR__ . '/database.php';
    require_once __DIR__ . '/postgres-session-handler.php';
}

function startApplicationSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (strtolower(getenv('DB_DRIVER') ?: 'mysql') === 'pgsql') {
        global $pdo;
        session_set_save_handler(new PostgresSessionHandler($pdo), true);
        ini_set('session.use_strict_mode', '1');
    }

    session_start();
}
