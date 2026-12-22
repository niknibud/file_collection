<?php

declare(strict_types=1);

namespace App\Database;

use App\Http\Response;
use PDO;
use PDOException;
use Throwable;

/**
 * Ленивое подключение к БД: PDO создаётся только при первом обращении.
 * При первом подключении применяет неприменённые миграции (для виртуального хостинга).
 */
final class Connection
{
    private ?PDO $pdo = null;
    private bool $migrated = false;

    public function getPdo(): PDO
    {
        $pdo = $this->getPdoOrRaw();
        if (!$this->migrated) {
            try {
                (new Migrator($this))->run();
            } catch (Throwable $e) {
                error_log('Ошибка миграции БД: ' . $e->getMessage());
                $this->fail('Не удалось подготовить схему базы данных.', $e);
            }
            $this->migrated = true;
        }
        return $pdo;
    }

    /**
     * Для CLI пробрасывает исключение, для веб-запроса отдаёт аккуратную страницу 503.
     */
    private function fail(string $message, Throwable $e): never
    {
        if (PHP_SAPI === 'cli') {
            throw $e;
        }
        (new Response())->errorPage(503, 'Сервис временно недоступен', $message . ' Попробуйте позже.');
    }

    /**
     * Возвращает PDO без запуска миграций (используется самим мигратором).
     */
    public function getPdoOrRaw(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('Ошибка подключения к БД: ' . $e->getMessage());
            $this->fail('Не удалось подключиться к базе данных.', $e);
        }

        return $this->pdo;
    }
}
