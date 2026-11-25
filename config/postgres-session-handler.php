<?php
declare(strict_types=1);

final class PostgresSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private ?string $validatedId = null;
    private ?string $validatedPayload = null;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->validatedId = $this->validatedPayload = null;
        return true;
    }

    private function prepare(string $sql): PDOStatement
    {
        // Session statements run once. Send SQL and bound values in one round trip.
        return $this->pdo->prepare($sql, [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]);
    }

    private function fetchPayload(string $id): string|false
    {
        $statement = $this->prepare('SELECT session_data FROM app_sessions WHERE session_id = ?');
        $statement->execute([$id]);
        return $statement->fetchColumn();
    }

    public function read(string $id): string|false
    {
        try {
            $payload = $this->validatedId === $id ? $this->validatedPayload : $this->fetchPayload($id);
            $this->validatedId = $this->validatedPayload = null;
            if ($payload === false) {
                return '';
            }

            $data = base64_decode((string)$payload, true);
            return $data === false ? '' : $data;
        } catch (Throwable $error) {
            error_log('Persistent session read failed: ' . $error->getMessage());
            return false;
        }
    }

    public function write(string $id, string $data): bool
    {
        try {
            $statement = $this->prepare(
                'INSERT INTO app_sessions (session_id, session_data, last_activity) VALUES (?, ?, ?) '
                . 'ON CONFLICT (session_id) DO UPDATE SET session_data = EXCLUDED.session_data, last_activity = EXCLUDED.last_activity'
            );
            return $statement->execute([$id, base64_encode($data), time()]);
        } catch (Throwable $error) {
            error_log('Persistent session write failed: ' . $error->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        if ($this->validatedId === $id) {
            $this->validatedId = $this->validatedPayload = null;
        }
        try {
            $statement = $this->prepare('DELETE FROM app_sessions WHERE session_id = ?');
            return $statement->execute([$id]);
        } catch (Throwable $error) {
            error_log('Persistent session delete failed: ' . $error->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $statement = $this->prepare('DELETE FROM app_sessions WHERE last_activity < ?');
            $statement->execute([time() - $max_lifetime]);
            return $statement->rowCount();
        } catch (Throwable $error) {
            error_log('Persistent session cleanup failed: ' . $error->getMessage());
            return false;
        }
    }

    public function validateId(string $id): bool
    {
        $this->validatedId = $this->validatedPayload = null;
        try {
            // Strict mode calls read() immediately after validating an existing ID.
            $payload = $this->fetchPayload($id);
            if ($payload === false) {
                return false;
            }
            $this->validatedId = $id;
            $this->validatedPayload = $payload;
            return true;
        } catch (Throwable $error) {
            error_log('Persistent session validation failed: ' . $error->getMessage());
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $statement = $this->prepare('UPDATE app_sessions SET last_activity = ? WHERE session_id = ?');
            $statement->execute([time(), $id]);
            return $statement->rowCount() > 0 || $this->write($id, $data);
        } catch (Throwable $error) {
            error_log('Persistent session timestamp update failed: ' . $error->getMessage());
            return false;
        }
    }
}
