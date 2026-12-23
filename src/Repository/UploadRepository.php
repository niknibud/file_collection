<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database\Connection;
use PDO;

final class UploadRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $fileId, int $userId, string $userRole): ?array
    {
        if ($userRole === 'admin') {
            $stmt = $this->connection->getPdo()->prepare('
                SELECT up.*, u.full_name AS owner_name
                FROM uploads up
                JOIN users u ON u.id = up.user_id
                WHERE up.id = :id
                LIMIT 1
            ');
            $stmt->execute([':id' => $fileId]);
        } else {
            $stmt = $this->connection->getPdo()->prepare('
                SELECT up.*, u.full_name AS owner_name
                FROM uploads up
                JOIN users u ON u.id = up.user_id
                WHERE up.id = :id AND up.user_id = :user_id
                LIMIT 1
            ');
            $stmt->execute([':id' => $fileId, ':user_id' => $userId]);
        }
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getForUser(int $userId, string $userRole, ?int $filterStudentId = null): array
    {
        if ($userRole === 'admin') {
            $sql = '
                SELECT up.*, u.full_name AS owner_name, u.username AS owner_username
                FROM uploads up
                JOIN users u ON u.id = up.user_id
            ';
            $params = [];
            if ($filterStudentId !== null && $filterStudentId > 0) {
                $sql .= ' WHERE up.user_id = :filter_id';
                $params[':filter_id'] = $filterStudentId;
            }
            $sql .= ' ORDER BY up.created_at DESC, up.id DESC';
        } else {
            $sql = '
                SELECT up.*, u.full_name AS owner_name, u.username AS owner_username
                FROM uploads up
                JOIN users u ON u.id = up.user_id
                WHERE up.user_id = :user_id
                ORDER BY up.created_at DESC, up.id DESC
            ';
            $params = [':user_id' => $userId];
        }
        $stmt = $this->connection->getPdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array{file_count: int, total_size: int}
     */
    public function getStats(int $userId): array
    {
        $stmt = $this->connection->getPdo()->prepare('
            SELECT COUNT(*) AS file_count, COALESCE(SUM(file_size), 0) AS total_size
            FROM uploads WHERE user_id = :user_id
        ');
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch() ?: [];
        return [
            'file_count' => (int) ($row['file_count'] ?? 0),
            'total_size' => (int) ($row['total_size'] ?? 0),
        ];
    }

    public function insert(int $userId, string $originalName, string $relativePath, int $size, string $mime): int
    {
        $storedName = basename($relativePath);
        $stmt = $this->connection->getPdo()->prepare('
            INSERT INTO uploads (user_id, original_name, stored_name, file_path, file_size, mime_type)
            VALUES (:user_id, :original_name, :stored_name, :file_path, :file_size, :mime_type)
        ');
        $stmt->execute([
            ':user_id'       => $userId,
            ':original_name' => $originalName,
            ':stored_name'   => $storedName,
            ':file_path'     => $relativePath,
            ':file_size'     => $size,
            ':mime_type'     => $mime,
        ]);
        return (int) $this->connection->getPdo()->lastInsertId();
    }

    public function deleteById(int $id): bool
    {
        $stmt = $this->connection->getPdo()->prepare('DELETE FROM uploads WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return list<string>
     */
    public function getFilePathsByUser(int $userId): array
    {
        $stmt = $this->connection->getPdo()->prepare('SELECT file_path FROM uploads WHERE user_id = :id');
        $stmt->execute([':id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<array{id: int, file_path: string}>
     */
    public function getAllFilePaths(): array
    {
        $rows = $this->connection->getPdo()->query('SELECT id, file_path FROM uploads ORDER BY id')->fetchAll();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'file_path' => (string) $r['file_path'],
        ], $rows);
    }

    public function deleteOrphanById(int $id): void
    {
        $stmt = $this->connection->getPdo()->prepare('DELETE FROM uploads WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}
