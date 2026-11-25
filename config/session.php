<?php
declare(strict_types=1);

require_once __DIR__ . '/url.php';

function hasApplicationSession(): bool
{
    $cookie = $_COOKIE[session_name()] ?? null;
    return session_status() === PHP_SESSION_ACTIVE || (is_string($cookie) && $cookie !== '');
}

function startApplicationSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (strtolower(getenv('DB_DRIVER') ?: 'mysql') === 'pgsql') {
        global $pdo;
        require_once __DIR__ . '/database.php';
        require_once __DIR__ . '/postgres-session-handler.php';
        session_set_save_handler(new PostgresSessionHandler($pdo), true);
        ini_set('session.use_strict_mode', '1');
    }

    session_start();
}
