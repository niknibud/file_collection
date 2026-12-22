<?php
/**
 * Сверка записей uploads с файлами на диске (P2, задача 2.7).
 * Запуск: php bin/storage-audit.php [--fix]
 * Без --fix работает в режиме отчёта и ничего не изменяет.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../includes/functions.php';

$fix = in_array('--fix', $argv ?? [], true);
$base = realpath(UPLOAD_DIR);

if ($base === false) {
    fwrite(STDERR, "Каталог загрузок не найден: " . UPLOAD_DIR . "\n");
    exit(1);
}

$missingFiles = [];
$stmt = $pdo->query('SELECT id, file_path FROM uploads ORDER BY id');
$dbPaths = [];
foreach ($stmt->fetchAll() as $row) {
    $relative = ltrim(str_replace('\\', '/', (string) $row['file_path']), '/');
    $dbPaths[$relative] = true;
    if (resolveUploadPath($relative) === null) {
        $missingFiles[] = ['id' => (int) $row['id'], 'path' => $relative];
    }
}

$orphanFiles = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($iterator as $item) {
    /** @var SplFileInfo $item */
    if (!$item->isFile() || str_starts_with($item->getFilename(), '.')) {
        continue;
    }
    $relative = substr($item->getPathname(), strlen($base) + 1);
    if (!isset($dbPaths[$relative])) {
        $orphanFiles[] = $item->getPathname();
    }
}

echo "Записей в БД: " . count($dbPaths) . "; записей без файла: " . count($missingFiles)
    . "; файлов без записи: " . count($orphanFiles) . "\n";

foreach ($missingFiles as $row) {
    echo "  [БД без файла] id={$row['id']} path={$row['path']}\n";
    if ($fix) {
        $del = $pdo->prepare('DELETE FROM uploads WHERE id = :id');
        $del->execute([':id' => $row['id']]);
        echo "    -> запись удалена\n";
    }
}

foreach ($orphanFiles as $path) {
    echo "  [Файл без БД] {$path}\n";
    if ($fix) {
        if (@unlink($path)) {
            echo "    -> файл удалён\n";
        } else {
            error_log('storage-audit: не удалось удалить сироту ' . $path);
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
