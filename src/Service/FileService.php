<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Connection;
use App\Log;
use App\Repository\UploadRepository;
use App\Storage\FileStorage;
use App\Validation\Validator;
use Throwable;

final class FileService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UploadRepository $uploads,
        private readonly FileStorage $storage,
    ) {
    }

    /**
     * Загрузка одного файла. Проверяет содержимое и отклоняет повторную
     * загрузку файла с тем же хэшем тем же учеником.
     *
     * @return array{success: bool, errors: list<string>, duplicate: bool}
     */
    public function upload(int $userId, mixed $file): array
    {
        $validated = Validator::uploadedFile($file);
        // Успешный результат: [originalName, extension, size, mime]; иначе — список ошибок (строки)
        if (count($validated) !== 4 || !is_int($validated[2])) {
            Log::warning('upload.rejected', [
                'user_id' => $userId,
                'name'    => is_array($file) ? (string) ($file['name'] ?? '') : '',
                'errors'  => array_values(array_map('strval', $validated)),
            ]);
            return ['success' => false, 'errors' => array_values(array_map('strval', $validated)), 'duplicate' => false];
        }
        [$originalName, $extension, $size, $mime] = $validated;
        $tmpName = is_array($file) ? (string) ($file['tmp_name'] ?? '') : '';

        $checksum = $tmpName !== '' ? (hash_file('sha256', $tmpName) ?: null) : null;
        if ($checksum !== null && $this->uploads->existsByChecksum($userId, $checksum)) {
            Log::info('upload.duplicate', ['user_id' => $userId, 'name' => $originalName]);
            return ['success' => false, 'errors' => ['Файл с таким содержимым уже загружен.'], 'duplicate' => true];
        }

        $relativePath = $this->storage->moveUploadedFile($file, $userId, $extension);
        try {
            $fileId = $this->uploads->insert($userId, $originalName, $relativePath, $size, $mime, $checksum);
        } catch (Throwable $e) {
            $this->storage->delete($relativePath);
            Log::exception($e, 'upload.db_failed');
            throw $e;
        }
        Log::info('upload.stored', [
            'user_id' => $userId,
            'file_id' => $fileId,
            'name'    => $originalName,
            'size'    => $size,
        ]);
        return ['success' => true, 'errors' => [], 'duplicate' => false];
    }

    /**
     * Загрузка нескольких файлов за один запрос.
     *
     * @param list<array<string, mixed>> $files нормализованные элементы $_FILES
     * @return array{uploaded: int, duplicates: int, errors: list<string>}
     */
    public function uploadMany(int $userId, array $files): array
    {
        $result = ['uploaded' => 0, 'duplicates' => 0, 'errors' => []];
        if ($files === []) {
            $result['errors'][] = 'Выберите хотя бы один файл.';
            return $result;
        }

        foreach ($files as $file) {
            $outcome = $this->upload($userId, $file);
            if ($outcome['success']) {
                $result['uploaded']++;
                continue;
            }
            if ($outcome['duplicate']) {
                $result['duplicates']++;
                continue;
            }
            $name = Validator::sanitizeOriginalName((string) ($file['name'] ?? ''));
            foreach ($outcome['errors'] as $error) {
                $result['errors'][] = ($name !== '' ? $name . ': ' : '') . $error;
            }
        }
        return $result;
    }

    /**
     * Приводит $_FILES['field'] (в том числе с именем «field[]») к списку файлов.
     *
     * @param array<string, mixed>|null $field
     * @return list<array<string, mixed>>
     */
    public static function normalizeFiles(?array $field): array
    {
        if ($field === null || !isset($field['name'])) {
            return [];
        }
        if (!is_array($field['name'])) {
            return (int) ($field['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$field];
        }

        $keys = ['name', 'type', 'tmp_name', 'error', 'size'];
        $lists = [];
        foreach ($keys as $key) {
            /** @var array<mixed> $list */
            $list = is_array($field[$key] ?? null) ? $field[$key] : [];
            $lists[$key] = $list;
        }

        $files = [];
        foreach (array_keys($lists['name']) as $index) {
            $file = [];
            foreach ($keys as $key) {
                $file[$key] = $lists[$key][$index] ?? null;
            }
            if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $files[] = $file;
        }
        return $files;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forDownload(int $fileId, int $userId, string $role): ?array
    {
        $file = $this->uploads->findForUser($fileId, $userId, $role);
        if ($file === null) {
            return null;
        }
        $fullPath = $this->storage->resolve((string) $file['file_path']);
        if ($fullPath === null) {
            return null;
        }
        $file['full_path'] = $fullPath;
        return $file;
    }

    public function delete(int $fileId, int $userId, string $role): bool
    {
        $file = $this->uploads->findForUser($fileId, $userId, $role);
        if ($file === null) {
            return false;
        }

        $pdo = $this->connection->getPdo();
        $pdo->beginTransaction();
        try {
            $deleted = $this->uploads->deleteById($fileId);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        if ($deleted) {
            $this->storage->delete((string) $file['file_path']);
            Log::info('file.deleted', [
                'file_id' => $fileId,
                'user_id' => (int) $file['user_id'],
                'actor_id' => $userId,
                'role'    => $role,
            ]);
        }
        return $deleted;
    }
}
