<?php
declare(strict_types=1);

final class PostgresSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $statement = $this->pdo->prepare('SELECT session_data FROM app_sessions WHERE session_id = ?');
            $statement->execute([$id]);
            $payload = $statement->fetchColumn();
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
            $statement = $this->pdo->prepare(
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
        try {
            $statement = $this->pdo->prepare('DELETE FROM app_sessions WHERE session_id = ?');
            return $statement->execute([$id]);
        } catch (Throwable $error) {
            error_log('Persistent session delete failed: ' . $error->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $statement = $this->pdo->prepare('DELETE FROM app_sessions WHERE last_activity < ?');
            $statement->execute([time() - $max_lifetime]);
            return $statement->rowCount();
        } catch (Throwable $error) {
            error_log('Persistent session cleanup failed: ' . $error->getMessage());
            return false;
        }
    }

    public function validateId(string $id): bool
    {
        try {
            $statement = $this->pdo->prepare('SELECT 1 FROM app_sessions WHERE session_id = ?');
            $statement->execute([$id]);
            return $statement->fetchColumn() !== false;
        } catch (Throwable $error) {
            error_log('Persistent session validation failed: ' . $error->getMessage());
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        try {
            $statement = $this->pdo->prepare('UPDATE app_sessions SET last_activity = ? WHERE session_id = ?');
            $statement->execute([time(), $id]);
            return $statement->rowCount() > 0 || $this->write($id, $data);
        } catch (Throwable $error) {
            error_log('Persistent session timestamp update failed: ' . $error->getMessage());
            return false;
        }
    }
}
