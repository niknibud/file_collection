<?php

declare(strict_types=1);

namespace Tests;

use App\Container;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database;

/**
 * Базовый класс тестов: доступ к контейнеру и подготовка БД.
 */
abstract class AppTestCase extends TestCase
{
    /**
     * Помечает тест пропущенным, если MySQL недоступна, и очищает данные.
     */
    protected function requireDatabase(): void
    {
        if (!Database::available()) {
            self::markTestSkipped('MySQL недоступна для тестов: ' . Database::reason());
        }
        Database::reset();
    }

    protected function container(): Container
    {
        /** @var Container $container */
        static $container = null;

        return $container ??= require BASE_DIR . '/config/container.php';
    }

    /**
     * Гарантирует активную сессию для следующих тестов (после logout() она уничтожается).
     */
    protected function tearDown(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @ini_set('session.use_cookies', '0');
            @ini_set('session.use_only_cookies', '0');
            @session_start();
        }
        $_SESSION = [];
    }
}
