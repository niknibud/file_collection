<?php
/**
 * Авто-мигратор схемы БД (запускается при старте контейнера app, при желании вручную на хостинге).
 * Применяет sql/001_initial.sql и sql/migrations/*.sql по порядку,
 * учитывая применённые версии в таблице schema_migrations.
 */

declare(strict_types=1);

use App\Bootstrap;
use App\Container;
use App\Database\Connection;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../config/config.php';
/** @var Container $container */
$container = require __DIR__ . '/../config/container.php';

Bootstrap::init();

// MySQL может ещё инициализироваться (healthcheck использует локальный сокет),
// поэтому ждём TCP-доступности до подключения PDO.
$ready = false;
$errstr = '';
for ($i = 0; $i < 30; $i++) {
    $socket = @fsockopen(DB_HOST, 3306, $errno, $errstr, 1);
    if ($socket !== false) {
        fclose($socket);
        $ready = true;
        break;
    }
    sleep(1);
}
if (!$ready) {
    fwrite(STDERR, "MySQL (" . DB_HOST . ":3306) недоступен: {$errstr}\n");
    exit(1);
}

try {
    /** @var Connection $connection */
    $connection = $container->get(Connection::class);
    $connection->getPdo(); // ленивое подключение + применение миграций
} catch (Throwable $e) {
    fwrite(STDERR, 'Ошибка миграции: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "[migrate] схема актуальна\n";
