<?php

declare(strict_types=1);

namespace App\Import;

use App\Validation\Validator;

/**
 * Разбор файла импорта учеников (CSV/XLSX) и валидация строк.
 */
final class StudentImportParser
{
    /**
     * Синонимы заголовков (в нормализованном виде: нижний регистр, без пробелов).
     *
     * @var array<string, list<string>>
     */
    private const COLUMN_ALIASES = [
        'username' => ['логин', 'login', 'username', 'имяпользователя'],
        'full_name' => ['фио', 'ф.и.о.', 'фиоученика', 'фиоучащегося', 'имяученика', 'имя', 'fullname'],
        'password' => ['пароль', 'password'],
    ];

    private const REQUIRED_COLUMNS = [
        'username'  => 'Логин',
        'full_name' => 'ФИО',
        'password'  => 'Пароль',
    ];

    /**
     * @return list<array{row: int, username: string, full_name: string, password: string, errors: list<string>}>
     */
    public function parse(string $path, string $extension, int $maxRows): array
    {
        $extension = strtolower($extension);
        $rawRows = match ($extension) {
            'csv'  => (new CsvReader())->read($path, $maxRows),
            'xlsx' => (new XlsxReader())->read($path, $maxRows),
            default => throw new ImportException('Допустимы только файлы CSV и XLSX.'),
        };

        if ($rawRows === []) {
            throw new ImportException('Файл пуст.');
        }
        $header = array_shift($rawRows);
        $columns = $this->mapHeader($header['cells']);
        if ($rawRows === []) {
            throw new ImportException('Файл не содержит строк с учениками.');
        }

        $rows = [];
        $seen = [];
        foreach ($rawRows as $rawRow) {
            $cells = $rawRow['cells'];
            $username = trim($cells[$columns['username']] ?? '');
            $fullName = trim($cells[$columns['full_name']] ?? '');
            $password = $cells[$columns['password']] ?? '';

            $errors = [];
            if (($error = Validator::username($username)) !== null) {
                $errors[] = $error;
            }
            if (($error = Validator::password($password)) !== null) {
                $errors[] = $error;
            }
            if (($error = Validator::fullName($fullName)) !== null) {
                $errors[] = $error;
            }

            if ($errors === []) {
                $key = mb_strtolower($username, 'UTF-8');
                if (isset($seen[$key])) {
                    $errors[] = sprintf('Логин уже встречается в файле (строка %d).', $seen[$key]);
                } else {
                    $seen[$key] = $rawRow['number'];
                }
            }

            $rows[] = [
                'row'       => $rawRow['number'],
                'username'  => $username,
                'full_name' => $fullName,
                'password'  => $password,
                'errors'    => $errors,
            ];
        }

        return $rows;
    }

    /**
     * @param list<string> $headerCells
     * @return array{username: int, full_name: int, password: int}
     */
    private function mapHeader(array $headerCells): array
    {
        $columns = [];
        foreach ($headerCells as $index => $cell) {
            $normalized = self::normalizeHeader($cell);
            if ($normalized === '') {
                continue;
            }
            foreach (self::COLUMN_ALIASES as $field => $aliases) {
                if (!isset($columns[$field]) && in_array($normalized, $aliases, true)) {
                    $columns[$field] = $index;
                }
            }
        }

        $missing = [];
        foreach (self::REQUIRED_COLUMNS as $field => $title) {
            if (!isset($columns[$field])) {
                $missing[] = '«' . $title . '»';
            }
        }
        if ($missing !== []) {
            throw new ImportException(
                'В файле не найдены обязательные колонки: ' . implode(', ', $missing)
                . '. Ожидаются колонки «Логин», «ФИО», «Пароль» в первой строке.'
            );
        }

        return [
            'username'  => $columns['username'],
            'full_name' => $columns['full_name'],
            'password'  => $columns['password'],
        ];
    }

    private static function normalizeHeader(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = rtrim($value, ": \t");
        return preg_replace('/\s+/u', '', $value) ?? $value;
    }
}
