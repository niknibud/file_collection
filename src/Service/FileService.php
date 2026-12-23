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
     * @return array{success: bool, errors: list<string>}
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
            return ['success' => false, 'errors' => $validated];
        }
        [$originalName, $extension, $size, $mime] = $validated;

        $relativePath = $this->storage->moveUploadedFile($file, $userId, $extension);
        try {
            $fileId = $this->uploads->insert($userId, $originalName, $relativePath, $size, $mime);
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
        return ['success' => true, 'errors' => []];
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
