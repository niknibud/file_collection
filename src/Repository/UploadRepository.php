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
     * Список файлов пользователя (или всех для админа) с поиском и постраничной выдачей.
     *
     * @return list<array<string, mixed>>
     */
    public function getForUser(
        int $userId,
        string $userRole,
        ?int $filterStudentId = null,
        string $search = '',
        int $limit = 0,
        int $offset = 0
    ): array {
        [$where, $params] = $this->buildFilter($userId, $userRole, $filterStudentId, $search);

        $sql = '
            SELECT up.*, u.full_name AS owner_name, u.username AS owner_username
            FROM uploads up
            JOIN users u ON u.id = up.user_id
        ' . $where . ' ORDER BY up.created_at DESC, up.id DESC';

        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $stmt = $this->connection->getPdo()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        if ($limit > 0) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countForUser(int $userId, string $userRole, ?int $filterStudentId = null, string $search = ''): int
    {
        [$where, $params] = $this->buildFilter($userId, $userRole, $filterStudentId, $search);

        $stmt = $this->connection->getPdo()->prepare(
            'SELECT COUNT(*) FROM uploads up JOIN users u ON u.id = up.user_id' . $where
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function buildFilter(int $userId, string $userRole, ?int $filterStudentId, string $search): array
    {
        $conditions = [];
        $params = [];
        if ($userRole !== 'admin') {
            $conditions[] = 'up.user_id = :user_id';
            $params[':user_id'] = (string) $userId;
        } elseif ($filterStudentId !== null && $filterStudentId > 0) {
            $conditions[] = 'up.user_id = :filter_id';
            $params[':filter_id'] = (string) $filterStudentId;
        }

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            if ($userRole === 'admin') {
                $params[':q_name'] = $like;
                $params[':q_full'] = $like;
                $params[':q_user'] = $like;
                $conditions[] = '(up.original_name LIKE :q_name OR u.full_name LIKE :q_full OR u.username LIKE :q_user)';
            } else {
                $params[':q'] = $like;
                $conditions[] = 'up.original_name LIKE :q';
            }
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        return [$where, $params];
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

    public function insert(int $userId, string $originalName, string $relativePath, int $size, string $mime, ?string $checksum = null): int
    {
        $storedName = basename($relativePath);
        $stmt = $this->connection->getPdo()->prepare('
            INSERT INTO uploads (user_id, original_name, stored_name, file_path, file_size, mime_type, checksum)
            VALUES (:user_id, :original_name, :stored_name, :file_path, :file_size, :mime_type, :checksum)
        ');
        $stmt->execute([
            ':user_id'       => $userId,
            ':original_name' => $originalName,
            ':stored_name'   => $storedName,
            ':file_path'     => $relativePath,
            ':file_size'     => $size,
            ':mime_type'     => $mime,
            ':checksum'      => $checksum,
        ]);
        return (int) $this->connection->getPdo()->lastInsertId();
    }

    /**
     * Проверяет, загружал ли уже этот ученик файл с таким хэшем содержимого.
     */
    public function existsByChecksum(int $userId, string $checksum): bool
    {
        $stmt = $this->connection->getPdo()->prepare(
            'SELECT 1 FROM uploads WHERE user_id = :user_id AND checksum = :checksum LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId, ':checksum' => $checksum]);
        return $stmt->fetchColumn() !== false;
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
