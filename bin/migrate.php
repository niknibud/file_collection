<?php
/**
 * Авто-мигратор схемы БД (запускается при старте контейнера app).
 * Применяет невыполненные файлы sql/migrations/*.sql в порядке имени,
 * учитывая применённые версии в таблице schema_migrations.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../config/config.php';

// MySQL может ещё инициализироваться (healthcheck использует локальный сокет),
// поэтому ждём TCP-доступности до подключения PDO.
$ready = false;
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
    fwrite(STDERR, "MySQL ({DB_HOST}:3306) недоступен: {$errstr}\n");
    exit(1);
}

require_once __DIR__ . '/../includes/db.php';

$migrationsDir = __DIR__ . '/../sql/migrations';
$files = glob($migrationsDir . '/*.sql');
if ($files === false) {
    fwrite(STDERR, "Не удалось прочитать каталог миграций: {$migrationsDir}\n");
    exit(1);
}
sort($files, SORT_STRING);

$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(100) NOT NULL PRIMARY KEY,
        checksum CHAR(64) NOT NULL,
        applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$checkStmt = $pdo->prepare('SELECT checksum FROM schema_migrations WHERE version = :version LIMIT 1');
$insertStmt = $pdo->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (:version, :checksum)');

foreach ($files as $file) {
    $version = basename($file, '.sql');
    $checksum = hash_file('sha256', $file) ?: '';
    $checkStmt->execute([':version' => $version]);
    $appliedChecksum = $checkStmt->fetchColumn();

    if ($appliedChecksum !== false) {
        if (!hash_equals((string) $appliedChecksum, $checksum)) {
            fwrite(STDERR, "Миграция {$version} уже применена с другой контрольной суммой. Не изменяйте применённые миграции.\n");
            exit(1);
        }
        continue;
    }

    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Не удалось прочитать миграцию {$file}\n");
        exit(1);
    }

    // DDL в MySQL вызывает неявный commit, поэтому выполняем запросы по очереди без общей транзакции.
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            fwrite(STDERR, "Ошибка миграции {$version}: {$e->getMessage()}\n");
            exit(1);
        }
    }

    $insertStmt->execute([':version' => $version, ':checksum' => $checksum]);
    echo "[migrate] применена {$version}\n";
}

echo "[migrate] схема актуальна\n";
