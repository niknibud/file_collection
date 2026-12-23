<?php

declare(strict_types=1);

/**
 * Инициализация тестового окружения.
 *
 * Изолирует тесты от рабочего окружения:
 *  - uploads/ и logs/ перемещаются во временный каталог;
 *  - используется отдельная БД (по умолчанию file_collection_test);
 *  - сессия без cookie, чтобы тесты CSRF/аутентификации работали в CLI.
 */

$root = dirname(__DIR__);

$tmp = rtrim(sys_get_temp_dir(), '/\\') . '/file_collection_tests';
foreach (['', '/uploads', '/logs'] as $sub) {
    $dir = $tmp . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

$environment = [
    'APP_TIMEZONE' => 'Europe/Moscow',
    'UPLOAD_DIR'   => $tmp . '/uploads/',
    'LOG_DIR'      => $tmp . '/logs',
    'DB_NAME'      => getenv('TEST_DB_NAME') ?: 'file_collection_test',
];

foreach ($environment as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require $root . '/config/config.php';
require $root . '/src/Bootstrap.php';

\App\Bootstrap::registerAutoloader();

if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.use_cookies', '0');
    @ini_set('session.use_only_cookies', '0');
    @ini_set('session.cache_limiter', '');
    session_start();
}
