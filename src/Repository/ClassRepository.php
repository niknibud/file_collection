<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database\Connection;

final class ClassRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAll(): array
    {
        return $this->connection->getPdo()->query('SELECT * FROM classes ORDER BY name ASC')->fetchAll();
    }

    /**
     * Один запрос вместо N+1 COUNT(*) в цикле (P4.1).
     *
     * @return list<array<string, mixed>>
     */
    public function getAllWithStudentCount(): array
    {
        $sql = '
            SELECT c.id, c.name, c.teacher_name, c.created_at, COUNT(u.id) AS student_count
            FROM classes c
            LEFT JOIN users u ON u.class_id = c.id AND u.role = :role
            GROUP BY c.id, c.name, c.teacher_name, c.created_at
            ORDER BY c.name ASC
        ';
        $stmt = $this->connection->getPdo()->prepare($sql);
        $stmt->execute([':role' => 'student']);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(int $id): ?array
    {
        $stmt = $this->connection->getPdo()->prepare('SELECT * FROM classes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $name, ?string $teacherName): void
    {
        $stmt = $this->connection->getPdo()->prepare('INSERT INTO classes (name, teacher_name) VALUES (:name, :teacher)');
        $stmt->execute([
            ':name'    => $name,
            ':teacher' => $teacherName !== '' ? $teacherName : null,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->connection->getPdo()->prepare('DELETE FROM classes WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
