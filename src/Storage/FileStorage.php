<?php

declare(strict_types=1);

namespace App\Storage;

use App\Log;
use RuntimeException;

/**
 * Работа с физическим хранилищем файлов внутри UPLOAD_DIR.
 */
final class FileStorage
{
    public function basePath(): ?string
    {
        return realpath(UPLOAD_DIR) ?: null;
    }

    public function resolve(string $filePath): ?string
    {
        $base = $this->basePath();
        if ($base === null) {
            return null;
        }
        $candidate = $base . DIRECTORY_SEPARATOR . ltrim(str_replace('\\', '/', $filePath), '/');
        $full = realpath($candidate);
        if ($full === false || !str_starts_with($full, $base . DIRECTORY_SEPARATOR) || !is_file($full)) {
            return null;
        }
        return $full;
    }

    /**
     * @param array<string, mixed> $file элемент $_FILES
     */
    public function moveUploadedFile(array $file, int $userId, string $extension): string
    {
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $userDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $userId;
        if (!is_dir($userDir) && !mkdir($userDir, 0755, true) && !is_dir($userDir)) {
            throw new RuntimeException('Не удалось создать директорию для файлов.');
        }
        $destination = $userDir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Не удалось сохранить файл.');
        }
        return $userId . '/' . $storedName;
    }

    public function delete(string $relativePath): bool
    {
        $full = $this->resolve($relativePath);
        if ($full === null) {
            return false;
        }
        if (@unlink($full)) {
            return true;
        }
        Log::error('file.unlink_failed', [
            'path' => $full,
            'hint' => 'повторная очистка: bin/storage-audit.php --fix',
        ]);
        return false;
    }

    public function deleteUserDir(int $userId): void
    {
        $dir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $userId;
        if (is_dir($dir)) {
            $entries = array_diff(scandir($dir) ?: [], ['.', '..']);
            if ($entries === []) {
                @rmdir($dir);
            }
        }
    }

    /**
     * @return list<string> относительных путей всех файлов в UPLOAD_DIR
     */
    public function allFiles(): array
    {
        $base = $this->basePath();
        if ($base === null) {
            return [];
        }
        $result = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (!$item->isFile() || str_starts_with($item->getFilename(), '.')) {
                continue;
            }
            $result[] = substr($item->getPathname(), strlen($base) + 1);
        }
        return $result;
    }
}
