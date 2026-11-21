<?php
declare(strict_types=1);

$configuredAppUrl = getenv('APP_URL') ?: 'https://pita-scheduling-test.onrender.com';
define('APP_URL', rtrim($configuredAppUrl, '/'));

function url(string $path = ''): string
{
    return APP_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}
