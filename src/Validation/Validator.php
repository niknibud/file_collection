<?php

declare(strict_types=1);

namespace App\Validation;

use finfo;

/**
 * Валидация пользовательского ввода и загружаемых файлов.
 */
final class Validator
{
    public static function username(string $value): ?string
    {
        $value = trim($value);
        $len = mb_strlen($value);
        if ($len < 3 || $len > 50) {
            return 'Имя пользователя: от 3 до 50 символов.';
        }
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $value)) {
            return 'Имя пользователя: только латинские буквы, цифры, «_», «.» и «-».';
        }
        return null;
    }

    public static function password(string $value, int $minLength = 6): ?string
    {
        if (mb_strlen($value) < $minLength) {
            return "Пароль: минимум {$minLength} символов.";
        }
        return null;
    }

    public static function fullName(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return 'Укажите ФИО.';
        }
        if (mb_strlen($value) > 100) {
            return 'ФИО: не более 100 символов.';
        }
        return null;
    }

    public static function className(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 20) {
            return 'Название класса: от 1 до 20 символов.';
        }
        return null;
    }

    public static function teacherName(string $value): ?string
    {
        $value = trim($value);
        if ($value !== '' && mb_strlen($value) > 100) {
            return 'Имя учителя: не более 100 символов.';
        }
        return null;
    }

    public static function sanitizeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            return '';
        }
        return mb_substr($name, 0, 200);
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: string}|list<string> [originalName, extension, size, mime] либо список ошибок
     */
    public static function uploadedFile(mixed $file): array
    {
        if (!is_array($file) || !isset($file['error'], $file['name'], $file['size'], $file['tmp_name'])) {
            return ['Файл не был загружен или превышен лимит запроса.'];
        }

        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'Файл слишком большой (превышен лимит сервера).',
            UPLOAD_ERR_FORM_SIZE  => 'Файл слишком большой.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен частично. Повторите попытку.',
            UPLOAD_ERR_NO_FILE    => 'Выберите файл для загрузки.',
            UPLOAD_ERR_NO_TMP_DIR => 'Ошибка сервера: отсутствует временная директория.',
            UPLOAD_ERR_CANT_WRITE => 'Ошибка сервера: не удалось сохранить файл.',
        ];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [$errors[$file['error']] ?? 'Ошибка загрузки файла.'];
        }

        $size = (int) $file['size'];
        if ($size <= 0 || $size > MAX_FILE_SIZE) {
            return ['Файл пустой или слишком большой. Максимум: ' . round(MAX_FILE_SIZE / 1024 / 1024) . ' МБ.'];
        }

        $originalName = self::sanitizeOriginalName((string) $file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($originalName === '' || !in_array($extension, ALLOWED_EXTENSIONS, true)) {
            return ['Недопустимый тип файла.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file((string) $file['tmp_name']);
        if (!is_string($detectedMime) || !in_array($detectedMime, ALLOWED_MIME_TYPES[$extension], true)) {
            return ['Содержимое файла не соответствует его расширению.'];
        }
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp'], true)
            && @getimagesize((string) $file['tmp_name']) === false) {
            return ['Файл изображения повреждён.'];
        }

        return [$originalName, $extension, $size, $detectedMime];
    }

    /**
     * Проверка файла импорта учеников (CSV/XLSX).
     *
     * @return array{0: string, 1: string, 2: string}|list<string> [originalName, extension, tmpPath] либо список ошибок
     */
    public static function importFile(mixed $file): array
    {
        if (!is_array($file) || !isset($file['error'], $file['name'], $file['size'], $file['tmp_name'])) {
            return ['Файл не был загружен или превышен лимит запроса.'];
        }

        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'Файл слишком большой (превышен лимит сервера).',
            UPLOAD_ERR_FORM_SIZE  => 'Файл слишком большой.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен частично. Повторите попытку.',
            UPLOAD_ERR_NO_FILE    => 'Выберите файл для загрузки.',
            UPLOAD_ERR_NO_TMP_DIR => 'Ошибка сервера: отсутствует временная директория.',
            UPLOAD_ERR_CANT_WRITE => 'Ошибка сервера: не удалось сохранить файл.',
        ];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [$errors[$file['error']] ?? 'Ошибка загрузки файла.'];
        }

        $size = (int) $file['size'];
        if ($size <= 0 || $size > IMPORT_MAX_FILE_SIZE) {
            return ['Файл пустой или слишком большой. Максимум: ' . round(IMPORT_MAX_FILE_SIZE / 1024 / 1024) . ' МБ.'];
        }

        $originalName = self::sanitizeOriginalName((string) $file['name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($originalName === '' || !in_array($extension, ['csv', 'xlsx'], true)) {
            return ['Допустимы только файлы CSV и XLSX.'];
        }

        $tmpPath = (string) $file['tmp_name'];
        if (!is_file($tmpPath)) {
            return ['Файл не был загружен или превышен лимит запроса.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($tmpPath);
        $allowedMime = ALLOWED_MIME_TYPES[$extension];
        if ($extension === 'xlsx') {
            $allowedMime[] = 'application/x-zip-compressed';
        }
        if (!is_string($detectedMime) || !in_array($detectedMime, $allowedMime, true)) {
            return ['Содержимое файла не соответствует его расширению.'];
        }

        $signature = (string) @file_get_contents($tmpPath, false, null, 0, 4);
        if ($extension === 'xlsx' && !str_starts_with($signature, "PK\x03\x04")) {
            return ['Содержимое файла не соответствует его расширению.'];
        }
        if ($extension === 'csv') {
            $content = @file_get_contents($tmpPath);
            if (!is_string($content)) {
                return ['Не удалось прочитать загруженный файл.'];
            }
            $isUtf16 = str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF");
            if (!$isUtf16 && str_contains($content, "\0")) {
                return ['Содержимое файла не соответствует его расширению.'];
            }
        }

        return [$originalName, $extension, $tmpPath];
    }
}
