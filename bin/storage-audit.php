<?php
/**
 * Сверка записей uploads с файлами на диске (P2, задача 2.7).
 * Запуск: php bin/storage-audit.php [--fix]
 * Без --fix работает в режиме отчёта и ничего не изменяет.
 */

declare(strict_types=1);

use App\Bootstrap;
use App\Container;
use App\Repository\UploadRepository;
use App\Storage\FileStorage;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../config/config.php';
/** @var Container $container */
$container = require __DIR__ . '/../config/container.php';

Bootstrap::init();

$fix = in_array('--fix', $argv ?? [], true);
/** @var FileStorage $storage */
$storage = $container->get(FileStorage::class);
$base = $storage->basePath();

if ($base === null) {
    fwrite(STDERR, 'Каталог загрузок не найден: ' . UPLOAD_DIR . "\n");
    exit(1);
}

/** @var UploadRepository $uploads */
$uploads = $container->get(UploadRepository::class);
$missingFiles = [];
$dbPaths = [];
foreach ($uploads->getAllFilePaths() as $row) {
    $relative = ltrim(str_replace('\\', '/', $row['file_path']), '/');
    $dbPaths[$relative] = true;
    if ($storage->resolve($relative) === null) {
        $missingFiles[] = ['id' => $row['id'], 'path' => $relative];
    }
}

$orphanFiles = [];
foreach ($storage->allFiles() as $relative) {
    if (!isset($dbPaths[$relative])) {
        $orphanFiles[] = $relative;
    }
}

echo 'Записей в БД: ' . count($dbPaths) . '; записей без файла: ' . count($missingFiles)
    . '; файлов без записи: ' . count($orphanFiles) . "\n";

foreach ($missingFiles as $row) {
    echo "  [БД без файла] id={$row['id']} path={$row['path']}\n";
    if ($fix) {
        $uploads->deleteOrphanById($row['id']);
        echo "    -> запись удалена\n";
    }
}

foreach ($orphanFiles as $relative) {
    $full = $base . DIRECTORY_SEPARATOR . $relative;
    echo "  [Файл без БД] {$full}\n";
    if ($fix) {
        if (@unlink($full)) {
            echo "    -> файл удалён\n";
        } else {
            App\Log::error('storage_audit.unlink_failed', ['path' => $full]);
            echo "    -> ОШИБКА удаления (см. логи)\n";
        }
    }
}

// Удаляем пустые подкаталоги пользователей только при --fix
if ($fix) {
    foreach (glob($base . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $dir) {
        $entries = array_diff(scandir($dir) ?: [], ['.', '..']);
        if ($entries === []) {
            @rmdir($dir);
        }
    }
}

echo $fix ? "Исправление завершено.\n" : "Режим отчёта (для исправления запустите с --fix).\n";
