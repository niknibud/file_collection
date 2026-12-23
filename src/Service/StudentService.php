<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Connection;
use App\Log;
use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Storage\FileStorage;
use App\Validation\Validator;
use PDOException;

final class StudentService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UserRepository $users,
        private readonly ClassRepository $classes,
        private readonly UploadRepository $uploads,
        private readonly FileStorage $storage,
    ) {
    }

    /**
     * @return array{success: bool, errors: list<string>}
     */
    public function create(string $username, string $password, string $fullName, mixed $classId): array
    {
        $username = trim($username);
        $fullName = trim($fullName);
        $classId = ($classId !== null && $classId !== '' && is_numeric($classId)) ? (int) $classId : null;

        $errors = [];
        if ($e = Validator::username($username)) {
            $errors[] = $e;
        }
        if ($e = Validator::password($password)) {
            $errors[] = $e;
        }
        if ($e = Validator::fullName($fullName)) {
            $errors[] = $e;
        }
        if ($classId !== null && $classId > 0 && $this->classes->getById($classId) === null) {
            $errors[] = 'Указанный класс не существует.';
        } elseif ($classId !== null && $classId <= 0) {
            $classId = null;
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        try {
            $studentId = $this->users->insertStudent($username, password_hash($password, PASSWORD_DEFAULT), $fullName, $classId);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['success' => false, 'errors' => ['Пользователь с таким именем уже существует.']];
            }
            throw $e;
        }
        Log::info('student.created', [
            'student_id' => $studentId,
            'username'   => $username,
            'class_id'   => $classId,
        ]);
        return ['success' => true, 'errors' => []];
    }

    public function resetPassword(int $studentId, string $newPassword): bool
    {
        if (Validator::password($newPassword) !== null) {
            return false;
        }
        $user = $this->users->findById($studentId);
        if ($user === null || $user['role'] !== 'student') {
            return false;
        }
        $this->users->updatePassword($studentId, password_hash($newPassword, PASSWORD_DEFAULT));
        Log::warning('student.password_reset', ['student_id' => $studentId]);
        return true;
    }

    public function delete(int $studentId): bool
    {
        // Сначала собираем пути файлов: после DELETE они исчезнут по ON DELETE CASCADE
        $filePaths = $this->uploads->getFilePathsByUser($studentId);

        $pdo = $this->connection->getPdo();
        $pdo->beginTransaction();
        try {
            $deleted = $this->users->deleteStudent($studentId);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            Log::exception($e, 'student.delete_failed');
            throw $e;
        }

        if (!$deleted) {
            return false;
        }

        foreach ($filePaths as $path) {
            $this->storage->delete((string) $path);
        }
        $this->storage->deleteUserDir($studentId);
        Log::info('student.deleted', ['student_id' => $studentId, 'files' => count($filePaths)]);

        return true;
    }
}
