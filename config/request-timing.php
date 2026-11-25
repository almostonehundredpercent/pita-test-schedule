<?php
declare(strict_types=1);

// Temporary, opt-in timing. Log only script names and aggregate numbers.
$GLOBALS['pita_perf_connect_ns'] = 0;
$GLOBALS['pita_perf_db_ns'] = 0;
$GLOBALS['pita_perf_query_count'] = 0;
$GLOBALS['pita_perf_available'] = true;

register_shutdown_function(static function (): void {
    if (!$GLOBALS['pita_perf_available']) {
        return;
    }
    $startedAt = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    $totalMs = (microtime(true) - $startedAt) * 1000;
    if ($totalMs <= 300) {
        return;
    }
    $script = basename((string)($_SERVER['SCRIPT_FILENAME'] ?? 'unknown'));
    error_log(sprintf(
        '[perf] script=%s total_ms=%.1f db_connect_ms=%.1f db_query_ms=%.1f query_count=%d',
        $script,
        $totalMs,
        (int)$GLOBALS['pita_perf_connect_ns'] / 1000000,
        (int)$GLOBALS['pita_perf_db_ns'] / 1000000,
        (int)$GLOBALS['pita_perf_query_count']
    ));
});

final class PitaTimedPDOStatement extends PDOStatement
{
    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        $startedAt = hrtime(true);
        try {
            return parent::execute($params);
        } finally {
            $GLOBALS['pita_perf_db_ns'] += hrtime(true) - $startedAt;
            $GLOBALS['pita_perf_query_count']++;
        }
    }
}

final class PitaTimedPDO extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $startedAt = hrtime(true);
        try {
            return parent::prepare($query, $options);
        } finally {
            $GLOBALS['pita_perf_db_ns'] += hrtime(true) - $startedAt;
        }
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $startedAt = hrtime(true);
        try {
            return $fetchMode === null
                ? parent::query($query)
                : parent::query($query, $fetchMode, ...$fetchModeArgs);
        } finally {
            $GLOBALS['pita_perf_db_ns'] += hrtime(true) - $startedAt;
            $GLOBALS['pita_perf_query_count']++;
        }
    }

    public function exec(string $statement): int|false
    {
        $startedAt = hrtime(true);
        try {
            return parent::exec($statement);
        } finally {
            $GLOBALS['pita_perf_db_ns'] += hrtime(true) - $startedAt;
            $GLOBALS['pita_perf_query_count']++;
        }
    }
}
