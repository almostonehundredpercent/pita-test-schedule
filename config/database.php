<?php

$driver = strtolower(getenv('DB_DRIVER') ?: 'mysql');
$profileRequests = PHP_SAPI !== 'cli' && getenv('PITA_PROFILE_REQUESTS') === '1';
if ($profileRequests) {
    require_once __DIR__ . '/request-timing.php';
}
$pdoClass = $profileRequests ? PitaTimedPDO::class : PDO::class;
$pdoConnectStartedAt = $profileRequests ? hrtime(true) : 0;
$pdoConnectionRecorded = false;

try {
    if ($driver === 'pgsql') {
        $host = getenv('PGHOST') ?: '';
        $dbname = getenv('PGDATABASE') ?: 'postgres';
        $dbuser = getenv('PGUSER') ?: '';
        $dbpass = getenv('PGPASSWORD') ?: '';
        $dbport = getenv('PGPORT') ?: '5432';
        $sslmode = getenv('PGSSLMODE') ?: 'verify-full';
        $sslrootcert = getenv('PGSSLROOTCERT') ?: '/etc/secrets/supabase-root.crt';

        if ($host === '' || $dbuser === '' || $dbpass === '') {
            throw new RuntimeException('Supabase PostgreSQL connection settings are incomplete.');
        }

        if (!is_readable($sslrootcert)) {
            throw new RuntimeException('The Supabase root certificate is missing or unreadable.');
        }

        $dsn = "pgsql:host={$host};port={$dbport};dbname={$dbname};sslmode={$sslmode};sslrootcert={$sslrootcert}";
        $pdo = new $pdoClass($dsn, $dbuser, $dbpass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
    } else {
        $host = getenv('DB_HOST') ?: 'localhost';
        $dbname = getenv('DB_NAME') ?: 'smart_class_scheduling';
        $dbuser = getenv('DB_USER') ?: 'root';
        $dbpass = getenv('DB_PASSWORD') ?: '';
        $dbport = getenv('DB_PORT') ?: '3306';

        $pdo = new $pdoClass(
            "mysql:host={$host};port={$dbport};dbname={$dbname};charset=utf8mb4",
            $dbuser,
            $dbpass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
    }
    if ($profileRequests) {
        $GLOBALS['pita_perf_connect_ns'] = hrtime(true) - $pdoConnectStartedAt;
        $pdoConnectionRecorded = true;
        try {
            $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [PitaTimedPDOStatement::class]);
        } catch (Throwable $timingError) {
            $GLOBALS['pita_perf_available'] = false;
            error_log('[perf] query instrumentation unavailable');
        }
    }
} catch (Throwable $e) {
    if ($profileRequests && !$pdoConnectionRecorded) {
        $GLOBALS['pita_perf_connect_ns'] = hrtime(true) - $pdoConnectStartedAt;
    }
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

if (!function_exists('databaseTableProbe')) {
    function databaseTableProbe(PDO $pdo, string $tableName): PDOStatement
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $statement = $pdo->prepare(
                'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?'
            );
        } else {
            $statement = $pdo->prepare('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        }

        $statement->execute([$tableName]);
        return $statement;
    }
}
