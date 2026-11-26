<?php
// session_handler.php — Database-backed Session Handler for FinSight
// Implements PHP's SessionHandlerInterface to store sessions in MySQL (`user_sessions` table).
// Enables seamless session persistence on serverless / cloud container environments like Vercel.

require_once __DIR__ . '/db.php';

class DatabaseSessionHandler implements SessionHandlerInterface {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function open(string $savePath, string $sessionName): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read(string $id): string|false {
        try {
            $stmt = $this->pdo->prepare("SELECT data FROM user_sessions WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? (string)$row['data'] : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO user_sessions (id, data, last_access)
                VALUES (:id, :data, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE data = VALUES(data), last_access = CURRENT_TIMESTAMP
            ");
            return $stmt->execute([
                ':id'   => $id,
                ':data' => $data
            ]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function destroy(string $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM user_sessions WHERE id = :id");
            return $stmt->execute([':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM user_sessions WHERE last_access < DATE_SUB(NOW(), INTERVAL :max_lifetime SECOND)");
            $stmt->execute([':max_lifetime' => $max_lifetime]);
            return (int)$stmt->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}

// Automatically register the database session handler if sessions are not yet active
if (session_status() === PHP_SESSION_NONE) {
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $handler = new DatabaseSessionHandler($pdo);
            session_set_save_handler($handler, true);
        } catch (\Throwable $e) {
            // Graceful fallback to default file handler if database setup is incomplete
        }
    }
}
