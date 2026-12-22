<?php
/**
 * Конфигурация приложения
 */

// Параметры базы данных (поддерживаются переменные окружения для Docker)
function env(string $key, $default = null) {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return $value !== false ? $value : $default;
}

define('DB_HOST', env('DB_HOST', 'mysql'));
define('DB_NAME', env('DB_NAME', 'file_collection'));
define('DB_USER', env('DB_USER', 'fileuser'));
define('DB_PASS', env('DB_PASS', 'filepass'));
define('DB_CHARSET', 'utf8mb4');

// Параметры сессии
define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', 3600)); // 1 час по умолчанию
define('SESSION_COOKIE_SECURE', in_array(strtolower((string) env('SESSION_COOKIE_SECURE', '0')), ['1', 'true', 'yes'], true));

// Параметры загрузки файлов
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('MAX_FILE_SIZE', 100 * 1024 * 1024); // 100 МБ
define('ALLOWED_EXTENSIONS', ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'rar', '7z', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg', 'mp3', 'mp4', 'avi', 'mov', 'wmv']);

// Настройки Bootstrap CDN
define('BOOTSTRAP_CSS', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css');
define('BOOTSTRAP_JS', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js');
