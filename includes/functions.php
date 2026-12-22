<?php
/**
 * Вспомогательные функции: классы, файлы
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

// ========================
// Классы
// ========================

/**
 * Получить все классы
 */
function getAllClasses(): array
{
    global $pdo;
    $stmt = $pdo->query('SELECT * FROM classes ORDER BY name');
    return $stmt->fetchAll();
}

/**
 * Создать класс
 */
function createClass(string $name, ?string $teacherName = null): array
{
    global $pdo;
    $errors = [];

    $name = trim($name);
    $teacherName = $teacherName !== null ? trim($teacherName) : null;
    if (mb_strlen($name) < 1 || mb_strlen($name) > 20) {
        $errors[] = 'Название класса: от 1 до 20 символов.';
    }
    if ($teacherName !== null && mb_strlen($teacherName) > 100) {
        $errors[] = 'Имя классного руководителя: не более 100 символов.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }

    try {
        $stmt = $pdo->prepare('INSERT INTO classes (name, teacher_name) VALUES (:name, :teacher)');
        $stmt->execute([':name' => $name, ':teacher' => $teacherName !== '' ? $teacherName : null]);
        return ['success' => true];
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            return ['success' => false, 'errors' => ['Класс с таким названием уже существует.']];
        }
        return ['success' => false, 'errors' => ['Ошибка при создании класса.']];
    }
}

/**
 * Удалить класс
 */
function deleteClass(int $classId): bool
{
    global $pdo;
    $stmt = $pdo->prepare('DELETE FROM classes WHERE id = :id');
    $stmt->execute([':id' => $classId]);
    return (bool) $stmt->rowCount();
}

/**
 * Получить учеников класса
 */
function getClassStudents(int $classId): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM users WHERE class_id = :class_id AND role = :role ORDER BY full_name');
    $stmt->execute([':class_id' => $classId, ':role' => 'student']);
    return $stmt->fetchAll();
}

/**
 * Получить ученика по ID
 */
function getStudent(int $studentId): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT u.*, c.name as class_name FROM users u LEFT JOIN classes c ON u.class_id = c.id WHERE u.id = :id AND u.role = :role');
    $stmt->execute([':id' => $studentId, ':role' => 'student']);
    return $stmt->fetch() ?: null;
}

/**
 * Получить всех учеников
 */
function getAllStudents(): array
{
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT u.*, c.name as class_name 
        FROM users u 
        LEFT JOIN classes c ON u.class_id = c.id 
        WHERE u.role = :role 
        ORDER BY c.name, u.full_name
    ');
    $stmt->execute([':role' => 'student']);
    return $stmt->fetchAll();
}

// ========================
// Файлы
// ========================

/**
 * Получить файлы текущего пользователя
 */
function getUserFiles(int $userId): array
{
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT * FROM uploads 
        WHERE user_id = :user_id 
        ORDER BY created_at DESC
    ');
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetchAll();
}

/**
 * Получить файлы конкретного ученика (для админа)
 */
function getStudentFiles(int $studentId): array
{
    return getUserFiles($studentId);
}

/**
 * Получить статистику пользователя
 */
function getUserStats(int $userId): array
{
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT 
            COUNT(*) as file_count,
            COALESCE(SUM(file_size), 0) as total_size
        FROM uploads 
        WHERE user_id = :user_id
    ');
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetch();
}

/**
 * Очистить имя файла от путей и управляющих символов
 */
function sanitizeOriginalName(string $name): string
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
 * Безопасный абсолютный путь к файлу внутри UPLOAD_DIR
 */
function resolveUploadPath(string $filePath): ?string
{
    $base = realpath(UPLOAD_DIR);
    if ($base === false) {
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
 * Получить запись о файле с проверкой прав доступа
 */
function findUploadForUser(int $fileId, int $userId, string $userRole): ?array
{
    global $pdo;

    if ($userRole === 'admin') {
        $stmt = $pdo->prepare('SELECT * FROM uploads WHERE id = :id');
        $stmt->execute([':id' => $fileId]);
    } else {
        $stmt = $pdo->prepare('SELECT * FROM uploads WHERE id = :id AND user_id = :user_id');
        $stmt->execute([':id' => $fileId, ':user_id' => $userId]);
    }

    $file = $stmt->fetch();
    return $file ?: null;
}

/**
 * Загрузить файл
 */
function uploadFile(int $userId, array $file): array
{
    global $pdo;

    if (!isset($file['error'], $file['name'], $file['size'], $file['tmp_name'])) {
        return ['success' => false, 'errors' => ['Файл не был загружен или превышен лимит запроса.']];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'Файл слишком большой (превышен лимит сервера).',
            UPLOAD_ERR_FORM_SIZE  => 'Файл слишком большой.',
            UPLOAD_ERR_PARTIAL    => 'Файл загружен частично. Повторите попытку.',
            UPLOAD_ERR_NO_FILE    => 'Выберите файл для загрузки.',
            UPLOAD_ERR_NO_TMP_DIR => 'Ошибка сервера: отсутствует временная директория.',
            UPLOAD_ERR_CANT_WRITE => 'Ошибка сервера: не удалось сохранить файл.',
        ];
        return ['success' => false, 'errors' => [$messages[$file['error']] ?? 'Ошибка загрузки файла.']];
    }

    $size = (int) $file['size'];
    if ($size <= 0 || $size > MAX_FILE_SIZE) {
        return ['success' => false, 'errors' => ['Файл пустой или слишком большой. Максимум: ' . round(MAX_FILE_SIZE / 1024 / 1024) . ' МБ.']];
    }

    $originalName = sanitizeOriginalName((string) $file['name']);
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS, true)) {
        return ['success' => false, 'errors' => ['Недопустимый тип файла.']];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
    if ($finfo) {
        finfo_close($finfo);
    }
    if (!is_string($detectedMime) || !in_array($detectedMime, ALLOWED_MIME_TYPES[$extension] ?? [], true)) {
        return ['success' => false, 'errors' => ['Содержимое файла не соответствует его расширению.']];
    }
    if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp'], true) && @getimagesize($file['tmp_name']) === false) {
        return ['success' => false, 'errors' => ['Файл изображения повреждён.']];
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
    $userDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $userId;
    if (!is_dir($userDir) && !mkdir($userDir, 0755, true) && !is_dir($userDir)) {
        return ['success' => false, 'errors' => ['Не удалось создать директорию для файлов.']];
    }

    $relativePath = $userId . '/' . $storedName;
    $destination = $userDir . DIRECTORY_SEPARATOR . $storedName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => false, 'errors' => ['Не удалось сохранить файл.']];
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO uploads (user_id, original_name, stored_name, file_path, file_size, mime_type)
            VALUES (:user_id, :original_name, :stored_name, :file_path, :file_size, :mime_type)
        ');
        $stmt->execute([
            ':user_id'       => $userId,
            ':original_name' => $originalName,
            ':stored_name'   => $storedName,
            ':file_path'     => $relativePath,
            ':file_size'     => $size,
            ':mime_type'     => $detectedMime,
        ]);
    } catch (Throwable $e) {
        @unlink($destination);
        throw $e;
    }

    return ['success' => true, 'file_id' => (int) $pdo->lastInsertId()];
}

/**
 * Скачать файл (с проверкой прав)
 */
function downloadFile(int $fileId, int $userId, string $userRole): ?array
{
    $file = findUploadForUser($fileId, $userId, $userRole);
    if ($file === null) {
        return null;
    }

    $fullPath = resolveUploadPath($file['file_path']);
    if ($fullPath === null) {
        return null;
    }

    $file['full_path'] = $fullPath;
    return $file;
}

/**
 * Удалить файл (с проверкой прав)
 */
function deleteFile(int $fileId, int $userId, string $userRole): bool
{
    global $pdo;

    $file = findUploadForUser($fileId, $userId, $userRole);
    if ($file === null) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM uploads WHERE id = :id');
        $stmt->execute([':id' => $fileId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $fullPath = resolveUploadPath($file['file_path']);
    if ($fullPath !== null && !@unlink($fullPath)) {
        error_log('Не удалось удалить файл с диска: ' . $fullPath);
    }

    return true;
}

// ========================
// Утилиты
// ========================

function formatFileSize(int $bytes): string
{
    $units = ['Б', 'КБ', 'МБ', 'ГБ'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

function formatDateTime(string $dateTime): string
{
    return date('d.m.Y H:i', strtotime($dateTime));
}

function generateCsrfToken(): string
{
    initSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool
{
    initSession();
    $storedToken = $_SESSION['csrf_token'] ?? '';
    return $token !== '' && $storedToken !== '' && hash_equals($storedToken, $token);
}

/**
 * Сохранить одноразовое сообщение в сессии
 */
function setFlash(string $type, string $message): void
{
    initSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Забрать и очистить одноразовое сообщение
 */
function takeFlash(): array
{
    initSession();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : [];
}

/**
 * Вернуть сообщения в формате для partials/alerts.php
 */
function getFlashMessages(): array
{
    $flash = takeFlash();
    $type = $flash['type'] ?? '';
    return [
        'message' => $type === 'message' ? ($flash['message'] ?? null) : null,
        'error'   => $type === 'error' ? ($flash['message'] ?? null) : null,
    ];
}
