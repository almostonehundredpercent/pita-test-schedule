<?php

$appEnvironment = getenv('APP_ENV') ?: 'development';
$isProduction = strtolower($appEnvironment) === 'production';
$host = getenv('DB_HOST') ?: ($isProduction ? '' : 'localhost');
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: ($isProduction ? '' : 'smart_class_scheduling');
$dbuser = getenv('DB_USER') ?: ($isProduction ? '' : 'root');
$dbpass = getenv('DB_PASSWORD') ?: '';

if ($isProduction && ($host === '' || $dbname === '' || $dbuser === '' || $dbpass === '')) {
    http_response_code(500);
    die('<div style="font-family:Arial;padding:30px;"><h2>Application configuration required</h2><p>The database connection has not been configured.</p></div>');
}

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

$sslCa = getenv('DB_SSL_CA') ?: '';
if ($sslCa !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
    $options[constant('PDO::MYSQL_ATTR_SSL_CA')] = $sslCa;
    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
        $options[constant('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')] = true;
    }
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4",
        $dbuser,
        $dbpass,
        $options
    );
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    $message = $isProduction
        ? 'The application cannot connect to its database right now.'
        : $e->getMessage();

    die(
        '<div style="font-family:Arial;padding:30px;">' .
        '<h2>Database Connection Error</h2>' .
        '<p><strong>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</strong></p>' .
        '</div>'
    );
}
