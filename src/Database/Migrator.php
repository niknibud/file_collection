<?php

declare(strict_types=1);

namespace App\Database;

use App\Log;
use PDOException;

/**
 * Применяет версионированные SQL-миграции из sql/migrations/.
 * Использует таблицу schema_migrations и блокировку MySQL для защиты от гонок
 * при параллельных запросах на виртуальном хостинге.
 */
final class Migrator
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function run(): void
    {
        $pdo = $this->connection->getPdoOrRaw();
        // Начальная схема применяется первой (в Docker её уже загружает initdb, CREATE TABLE IF NOT EXISTS идемпотентны).
        $files = array_merge([BASE_DIR . '/sql/001_initial.sql'], glob(BASE_DIR . '/sql/migrations/*.sql') ?: []);
        sort($files, SORT_STRING);

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(100) NOT NULL PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $locked = (bool) $pdo->query("SELECT GET_LOCK('fc_schema_migrations', 10)")->fetchColumn();
        if (!$locked) {
            throw new \RuntimeException('Не удалось получить блокировку миграций.');
        }

        try {
            $checkStmt = $pdo->prepare('SELECT checksum FROM schema_migrations WHERE version = :version LIMIT 1');
            $insertStmt = $pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (:version, :checksum)');

            foreach ($files as $file) {
                $version = basename($file, '.sql');
                $checksum = hash_file('sha256', $file) ?: '';
                $checkStmt->execute([':version' => $version]);
                $applied = $checkStmt->fetchColumn();
                if ($applied !== false) {
                    if (!hash_equals((string) $applied, $checksum)) {
                        throw new \RuntimeException("Миграция {$version} изменена после применения.");
                    }
                    continue;
                }

                $sql = file_get_contents($file);
                if ($sql === false) {
                    throw new \RuntimeException("Не удалось прочитать миграцию {$file}.");
                }
                // На виртуальном хостинге у пользователя БД может не быть прав на CREATE DATABASE/USE.
                $sql = (string) preg_replace('/^\s*(?:CREATE\s+DATABASE|USE)\b[^;]*;/im', '', $sql);
                // DDL в MySQL вызывает неявный commit, поэтому выполняем запросы по очереди.
                foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
                    $statement = trim($statement);
                    if ($statement === '') {
                        continue;
                    }
                    // Пропускаем фрагменты, состоящие только из комментариев.
                    $withoutComments = (string) preg_replace('/^\s*--[^\n]*$/m', '', $statement);
                    if (trim($withoutComments) === '') {
                        continue;
                    }
                    try {
                        $pdo->exec($statement);
                    } catch (PDOException $e) {
                        throw new \RuntimeException("Ошибка миграции {$version}: " . $e->getMessage(), 0, $e);
                    }
                }
                $insertStmt->execute([':version' => $version, ':checksum' => $checksum]);
                Log::info('db.migration_applied', ['version' => $version]);
            }
        } finally {
            // query()+fetchColumn(): exec() не вычитывает результат и блокирует последующие запросы (ошибка 2014).
            $release = $pdo->query("SELECT RELEASE_LOCK('fc_schema_migrations')");
            if ($release !== false) {
                $release->fetchColumn();
            }
        }
    }
}
