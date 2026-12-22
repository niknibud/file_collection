<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;

/**
 * Ленивое подключение к БД: PDO создаётся только при первом обращении.
 * При первом подключении применяет неприменённые миграции (для виртуального хостинга).
 */
final class Connection
{
    private ?PDO $pdo = null;

    public function getPdo(): PDO
    {
        $pdo = $this->getPdoOrRaw();
        (new Migrator($this))->run();
        return $pdo;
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
            throw $e;
        }

        return $this->pdo;
    }
}
