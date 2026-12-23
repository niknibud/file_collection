<?php

declare(strict_types=1);

namespace App\Service;

use App\Log;
use App\Repository\ClassRepository;
use App\Validation\Validator;
use PDOException;

final class ClassService
{
    public function __construct(private readonly ClassRepository $classes)
    {
    }

    /**
     * @return array{success: bool, errors: list<string>}
     */
    public function create(string $name, ?string $teacherName): array
    {
        $name = trim($name);
        $teacherName = trim((string) $teacherName);
        $errors = [];

        if ($e = Validator::className($name)) {
            $errors[] = $e;
        }
        if ($e = Validator::teacherName($teacherName)) {
            $errors[] = $e;
        }
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        try {
            $this->classes->create($name, $teacherName);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return ['success' => false, 'errors' => ['Класс с таким названием уже существует.']];
            }
            throw $e;
        }
        Log::info('class.created', ['name' => $name]);
        return ['success' => true, 'errors' => []];
    }

    public function delete(int $id): bool
    {
        $deleted = $this->classes->delete($id);
        if ($deleted) {
            Log::info('class.deleted', ['class_id' => $id]);
        }
        return $deleted;
    }
}
