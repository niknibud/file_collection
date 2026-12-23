<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Connection;
use App\Import\ImportException;
use App\Import\StudentImportParser;
use App\Log;
use App\Repository\ClassRepository;
use App\Repository\UserRepository;
use App\Validation\Validator;
use PDOException;
use Throwable;

/**
 * Импорт учеников в класс из CSV/XLSX: предпросмотр и подтверждение.
 */
final class StudentImportService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly UserRepository $users,
        private readonly ClassRepository $classes,
        private readonly StudentImportParser $parser,
    ) {
    }

    /**
     * Разбирает файл, проверяет строки и готовит предпросмотр.
     * Пароли сразу преобразуются в хэши и в открытом виде не возвращаются.
     *
     * @return array{
     *     success: bool,
     *     errors: list<string>,
     *     preview: null|array{
     *         class_id: int,
     *         class_name: string,
     *         file_name: string,
     *         rows: list<array{row: int, username: string, full_name: string, errors: list<string>, password_hash: ?string}>
     *     }
     * }
     */
    public function preview(mixed $file, int $classId): array
    {
        $errors = [];
        $class = $classId > 0 ? $this->classes->getById($classId) : null;
        if ($class === null) {
            $errors[] = 'Выберите существующий класс для импорта.';
        }

        $validated = Validator::importFile($file);
        $fileData = null;
        if (count($validated) === 3 && is_string($validated[0]) && is_string($validated[1]) && is_string($validated[2])) {
            $fileData = [$validated[0], $validated[1], $validated[2]];
        } else {
            foreach ($validated as $error) {
                if (is_string($error)) {
                    $errors[] = $error;
                }
            }
        }

        if ($errors !== [] || $fileData === null || $class === null) {
            Log::warning('students.import_rejected', [
                'class_id' => $classId,
                'errors'   => $errors !== [] ? $errors : ['Не удалось проверить файл.'],
            ]);
            return [
                'success' => false,
                'errors'  => $errors !== [] ? $errors : ['Не удалось проверить файл.'],
                'preview' => null,
            ];
        }

        [$originalName, $extension, $tmpPath] = $fileData;
        try {
            $parsed = $this->parser->parse($tmpPath, $extension, IMPORT_MAX_ROWS);
        } catch (ImportException $e) {
            Log::warning('students.import_rejected', [
                'class_id' => (int) $class['id'],
                'file'     => $originalName,
                'reason'   => $e->getMessage(),
            ]);
            return ['success' => false, 'errors' => [$e->getMessage()], 'preview' => null];
        }

        $candidates = [];
        foreach ($parsed as $row) {
            if ($row['errors'] === []) {
                $candidates[] = $row['username'];
            }
        }
        $existing = $candidates !== [] ? $this->users->existingUsernames($candidates) : [];

        $rows = [];
        foreach ($parsed as $row) {
            $rowErrors = $row['errors'];
            $passwordHash = null;
            if ($rowErrors === []) {
                if (isset($existing[mb_strtolower($row['username'], 'UTF-8')])) {
                    $rowErrors[] = 'Пользователь с таким именем уже существует.';
                } else {
                    $passwordHash = password_hash($row['password'], PASSWORD_DEFAULT);
                }
            }
            $rows[] = [
                'row'           => $row['row'],
                'username'      => $row['username'],
                'full_name'     => $row['full_name'],
                'errors'        => $rowErrors,
                'password_hash' => $passwordHash,
            ];
        }

        return [
            'success' => true,
            'errors'  => [],
            'preview' => [
                'class_id'   => (int) $class['id'],
                'class_name' => (string) $class['name'],
                'file_name'  => $originalName,
                'rows'       => $rows,
            ],
        ];
    }

    /**
     * Импортирует валидные строки предпросмотра одной транзакцией.
     * Строки с ошибками и конфликтующие логины попадают в отчёт.
     *
     * @param array<string, mixed> $preview
     * @return array{
     *     success: bool,
     *     errors: list<string>,
     *     report: null|array{
     *         class_id: int,
     *         class_name: string,
     *         file_name: string,
     *         total: int,
     *         imported: list<array{row: int, username: string, full_name: string}>,
     *         skipped: list<array{row: int, username: string, full_name: string, errors: list<string>}>
     *     }
     * }
     */
    public function import(array $preview): array
    {
        $classId = (int) ($preview['class_id'] ?? 0);
        $class = $classId > 0 ? $this->classes->getById($classId) : null;
        if ($class === null) {
            return [
                'success' => false,
                'errors'  => ['Указанный класс не существует. Загрузите файл заново.'],
                'report'  => null,
            ];
        }

        $rawRows = $preview['rows'] ?? null;
        if (!is_array($rawRows)) {
            return [
                'success' => false,
                'errors'  => ['Предпросмотр импорта повреждён. Загрузите файл заново.'],
                'report'  => null,
            ];
        }

        $skipped = [];
        $toInsert = [];
        foreach ($rawRows as $rawRow) {
            if (!is_array($rawRow)) {
                continue;
            }
            $rowNumber = (int) ($rawRow['row'] ?? 0);
            $username = (string) ($rawRow['username'] ?? '');
            $fullName = (string) ($rawRow['full_name'] ?? '');
            $errors = [];
            $rawErrors = $rawRow['errors'] ?? [];
            if (is_array($rawErrors)) {
                foreach ($rawErrors as $error) {
                    if (is_string($error) && $error !== '') {
                        $errors[] = $error;
                    }
                }
            }
            $passwordHash = $rawRow['password_hash'] ?? null;
            if ($errors === [] && (!is_string($passwordHash) || $passwordHash === '')) {
                $errors[] = 'Не удалось подготовить пароль. Загрузите файл заново.';
            }
            if ($errors !== []) {
                $skipped[] = [
                    'row'       => $rowNumber,
                    'username'  => $username,
                    'full_name' => $fullName,
                    'errors'    => $errors,
                ];
                continue;
            }
            $toInsert[] = [
                'row'           => $rowNumber,
                'username'      => $username,
                'full_name'     => $fullName,
                'password_hash' => (string) $passwordHash,
            ];
        }

        $imported = [];
        $pdo = $this->connection->getPdo();
        $pdo->beginTransaction();
        try {
            $existing = $toInsert !== []
                ? $this->users->existingUsernames(array_column($toInsert, 'username'))
                : [];
            foreach ($toInsert as $row) {
                if (isset($existing[mb_strtolower($row['username'], 'UTF-8')])) {
                    $skipped[] = [
                        'row'       => $row['row'],
                        'username'  => $row['username'],
                        'full_name' => $row['full_name'],
                        'errors'    => ['Пользователь с таким именем уже существует.'],
                    ];
                    continue;
                }
                try {
                    $this->users->insertStudent(
                        $row['username'],
                        $row['password_hash'],
                        $row['full_name'],
                        (int) $class['id']
                    );
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $skipped[] = [
                            'row'       => $row['row'],
                            'username'  => $row['username'],
                            'full_name' => $row['full_name'],
                            'errors'    => ['Пользователь с таким именем уже существует.'],
                        ];
                        continue;
                    }
                    throw $e;
                }
                $imported[] = [
                    'row'       => $row['row'],
                    'username'  => $row['username'],
                    'full_name' => $row['full_name'],
                ];
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Log::exception($e, 'students.import_failed');
            throw $e;
        }

        usort($skipped, static fn (array $a, array $b): int => $a['row'] <=> $b['row']);

        $report = [
            'class_id'   => (int) $class['id'],
            'class_name' => (string) $class['name'],
            'file_name'  => (string) ($preview['file_name'] ?? ''),
            'total'      => count($imported) + count($skipped),
            'imported'   => $imported,
            'skipped'    => $skipped,
        ];
        Log::info('students.imported', [
            'class_id' => (int) $class['id'],
            'imported' => count($imported),
            'skipped'  => count($skipped),
        ]);

        return ['success' => true, 'errors' => [], 'report' => $report];
    }
}
