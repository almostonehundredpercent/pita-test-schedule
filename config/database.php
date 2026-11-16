<?php

$host = 'localhost';
$dbname = 'smart_class_scheduling';
$dbuser = 'root';
$dbpass = '';

try {

    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $dbuser,
        $dbpass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    die(
        '<div style="font-family:Arial;padding:30px;">' .
        '<h2>Database Connection Error</h2>' .
        '<p><strong>' .
        htmlspecialchars($e->getMessage()) .
        '</strong></p>' .
        '</div>'
    );
}