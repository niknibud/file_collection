<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database\Connection;

final class UserRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->connection->getPdo()->prepare('
            SELECT u.id, u.username, u.password_hash, u.full_name, u.class_id, u.role,
                   u.must_change_password, c.name AS class_name
            FROM users u
            LEFT JOIN classes c ON u.class_id = c.id
            WHERE u.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        $stmt = $this->connection->getPdo()->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function hasAdmin(): bool
    {
        $stmt = $this->connection->getPdo()->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1");
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllStudents(): array
    {
        return $this->getStudentsPage('', 0, 0);
    }

    /**
     * Постраничный список учеников с поиском по логину, ФИО и классу.
     *
     * @return list<array<string, mixed>>
     */
    public function getStudentsPage(string $search, int $limit, int $offset): array
    {
        $sql = '
            SELECT u.id, u.username, u.full_name, u.class_id, c.name AS class_name, u.created_at
            FROM users u
            LEFT JOIN classes c ON u.class_id = c.id
            WHERE u.role = :role
        ';
        $params = [':role' => 'student'];
        if ($search !== '') {
            $sql .= ' AND (u.username LIKE :q1 OR u.full_name LIKE :q2 OR c.name LIKE :q3)';
            $params[':q1'] = self::like($search);
            $params[':q2'] = self::like($search);
            $params[':q3'] = self::like($search);
        }
        $sql .= ' ORDER BY u.id DESC';
        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $stmt = $this->connection->getPdo()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, \PDO::PARAM_STR);
        }
        if ($limit > 0) {
            $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), \PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countStudents(string $search): int
    {
        $sql = '
            SELECT COUNT(*)
            FROM users u
            LEFT JOIN classes c ON u.class_id = c.id
            WHERE u.role = :role
        ';
        $params = [':role' => 'student'];
        if ($search !== '') {
            $sql .= ' AND (u.username LIKE :q1 OR u.full_name LIKE :q2 OR c.name LIKE :q3)';
            $params[':q1'] = self::like($search);
            $params[':q2'] = self::like($search);
            $params[':q3'] = self::like($search);
        }
        $stmt = $this->connection->getPdo()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private static function like(string $needle): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle) . '%';
    }

    /**
     * Существующие логины из переданного списка (регистр не важен).
     *
     * @param list<string> $usernames
     * @return array<string, true> ключи — логины в нижнем регистре
     */
    public function existingUsernames(array $usernames): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($usernames)), 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->connection->getPdo()->prepare(
                "SELECT username FROM users WHERE username IN ({$placeholders})"
            );
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $username) {
                $result[mb_strtolower((string) $username, 'UTF-8')] = true;
            }
        }
        return $result;
    }

    public function insertStudent(string $username, string $passwordHash, string $fullName, ?int $classId): int
    {
        $stmt = $this->connection->getPdo()->prepare('
            INSERT INTO users (username, password_hash, full_name, class_id, role)
            VALUES (:username, :hash, :full_name, :class_id, :role)
        ');
        $stmt->execute([
            ':username'  => $username,
            ':hash'      => $passwordHash,
            ':full_name' => $fullName,
            ':class_id'  => $classId,
            ':role'      => 'student',
        ]);
        return (int) $this->connection->getPdo()->lastInsertId();
    }

    public function insertAdmin(string $username, string $passwordHash, string $fullName, bool $mustChangePassword): int
    {
        $stmt = $this->connection->getPdo()->prepare('
            INSERT INTO users (username, password_hash, full_name, role, must_change_password)
            VALUES (:username, :hash, :full_name, :role, :must_change)
        ');
        $stmt->execute([
            ':username'     => $username,
            ':hash'         => $passwordHash,
            ':full_name'    => $fullName,
            ':role'         => 'admin',
            ':must_change'  => $mustChangePassword ? 1 : 0,
        ]);
        return (int) $this->connection->getPdo()->lastInsertId();
    }

    public function updatePassword(int $userId, string $passwordHash, bool $clearMustChange = true): void
    {
        $sql = 'UPDATE users SET password_hash = :hash';
        if ($clearMustChange) {
            $sql .= ', must_change_password = 0';
        }
        $sql .= ' WHERE id = :id';
        $stmt = $this->connection->getPdo()->prepare($sql);
        $stmt->execute([':hash' => $passwordHash, ':id' => $userId]);
    }

    public function deleteStudent(int $studentId): bool
    {
        $stmt = $this->connection->getPdo()->prepare("DELETE FROM users WHERE id = :id AND role = 'student'");
        $stmt->execute([':id' => $studentId]);
        return $stmt->rowCount() > 0;
    }

    public function getLoginLockError(string $username, string $ip): ?string
    {
        $stmt = $this->connection->getPdo()->prepare(
            'SELECT attempts, locked_until FROM login_attempts WHERE username = :username AND ip = :ip LIMIT 1'
        );
        $stmt->execute([':username' => $username, ':ip' => $ip]);
        $row = $stmt->fetch();

        if ($row && $row['locked_until'] !== null && strtotime($row['locked_until']) > time()) {
            $minutes = (int) ceil((strtotime($row['locked_until']) - time()) / 60);
            return "Слишком много неудачных попыток. Повторите через {$minutes} мин.";
        }
        return null;
    }

    public function recordFailedLogin(string $username, string $ip): void
    {
        $stmt = $this->connection->getPdo()->prepare('
            INSERT INTO login_attempts (username, ip, attempts, locked_until)
            VALUES (:username, :ip, 1, NULL)
            ON DUPLICATE KEY UPDATE
                attempts = CASE WHEN locked_until IS NOT NULL AND locked_until > NOW()
                    THEN attempts ELSE attempts + 1 END,
                locked_until = CASE WHEN attempts + 1 >= 5
                    THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) ELSE NULL END
        ');
        $stmt->execute([':username' => $username, ':ip' => $ip]);
    }

    public function clearFailedLogins(string $username, string $ip): void
    {
        $stmt = $this->connection->getPdo()->prepare('DELETE FROM login_attempts WHERE username = :username AND ip = :ip');
        $stmt->execute([':username' => $username, ':ip' => $ip]);
    }
}
