<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Database\Connection;
use PDO;
use PDOException;
use Throwable;

/**
 * Общая точка доступа к тестовой БД.
 *
 * База создаётся (при наличии прав root) и очищается между тестами.
 * Если MySQL недоступна, интеграционные тесты помечаются как пропущенные.
 */
final class Database
{
    private static ?Connection $connection = null;
    private static ?PDO $pdo = null;
    private static ?string $unavailableReason = null;
    private static bool $schemaReady = false;

    public static function available(): bool
    {
        return self::pdo() !== null;
    }

    public static function reason(): string
    {
        return self::$unavailableReason ?? 'неизвестная причина';
    }

    public static function pdo(): ?PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        if (self::$unavailableReason !== null) {
            return null;
        }

        self::createDatabaseIfPossible();

        try {
            self::$pdo = self::connection()->getPdo();
        } catch (Throwable $e) {
            self::$unavailableReason = $e->getMessage();
            return null;
        }

        return self::$pdo;
    }

    public static function connection(): Connection
    {
        return self::$connection ??= new Connection();
    }

    /**
     * Полная очистка данных (схема остаётся).
     */
    public static function reset(): void
    {
        $pdo = self::pdo();
        if ($pdo === null) {
            return;
        }
        self::ensureSchema();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['uploads', 'login_attempts', 'users', 'classes'] as $table) {
            $pdo->exec("DELETE FROM `{$table}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Создаёт тестовую БД и выдаёт права пользователю приложения,
     * если доступны учётные данные root (локально и в CI).
     */
    private static function createDatabaseIfPossible(): void
    {
        $rootUser = getenv('DB_ROOT_USER') ?: 'root';
        $rootPassword = getenv('DB_ROOT_PASSWORD');
        if ($rootPassword === false || $rootPassword === '') {
            return;
        }

        $host = DB_HOST;
        $database = DB_NAME;
        try {
            $root = new PDO(
                "mysql:host={$host};charset=utf8mb4",
                $rootUser,
                $rootPassword,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException) {
            return;
        }

        $root->exec(
            "CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        $user = getenv('DB_USER') ?: DB_USER;
        $root->exec("CREATE USER IF NOT EXISTS '{$user}'@'%' IDENTIFIED BY '" . (getenv('DB_PASS') ?: DB_PASS) . "'");
        $root->exec("GRANT ALL PRIVILEGES ON `{$database}`.* TO '{$user}'@'%'");
        $root->exec('FLUSH PRIVILEGES');
    }

    private static function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }
        // getPdo() уже применяет миграции
        self::connection()->getPdo();
        self::$schemaReady = true;
    }
}
