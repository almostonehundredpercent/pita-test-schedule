<?php

$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'smart_class_scheduling';
$dbuser = getenv('DB_USER') ?: 'root';
$dbpass = getenv('DB_PASSWORD') ?: '';
$dbport = getenv('DB_PORT') ?: '3306';

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$dbport};dbname={$dbname};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());

    http_response_code(500);
    $message = getenv('APP_ENV') === 'production'
        ? 'The application database is temporarily unavailable.'
        : htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');

    die(
        '<div style="font-family:Arial;padding:30px;">' .
        '<h2>Database Connection Error</h2>' .
        '<p><strong>' . $message . '</strong></p>' .
        '</div>'
    );
}
