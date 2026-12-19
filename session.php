<?php
declare(strict_types=1);

final class DatabaseSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private PDO $db) {}

    public function open(string $path, string $name): bool { return true; }

    public function close(): bool { return true; }

    public function read(string $id): string|false
    {
        $statement = $this->db->prepare('SELECT session_data FROM user_sessions WHERE id=? AND expires_at>?');
        $statement->execute([$id, time()]);
        $value = $statement->fetchColumn();
        return $value === false ? '' : (string) $value;
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->db->prepare(
            'INSERT INTO user_sessions(id,session_data,expires_at) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE session_data=VALUES(session_data), expires_at=VALUES(expires_at)'
        );
        return $statement->execute([$id, $data, time() + (int) ini_get('session.gc_maxlifetime')]);
    }

    public function validateId(string $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM user_sessions WHERE id=? AND expires_at>?');
        $statement->execute([$id, time()]);
        return (bool) $statement->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $statement = $this->db->prepare('UPDATE user_sessions SET expires_at=? WHERE id=?');
        return $statement->execute([time() + (int) ini_get('session.gc_maxlifetime'), $id]);
    }

    public function destroy(string $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM user_sessions WHERE id=?');
        return $statement->execute([$id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->db->prepare('DELETE FROM user_sessions WHERE expires_at<=?');
        $statement->execute([time()]);
        return $statement->rowCount();
    }
}
