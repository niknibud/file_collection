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
define('ALLOWED_EXTENSIONS', ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'rar', '7z', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'mp3', 'mp4', 'avi', 'mov', 'wmv']);

// Разрешённые MIME-типы по содержимому файла (finfo), а не по заголовку клиента
define('ALLOWED_MIME_TYPES', [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/x-ole-storage', 'application/vnd.ms-office'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'xls'  => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/vnd.ms-office'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    'ppt'  => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/vnd.ms-office'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
    'txt'  => ['text/plain'],
    'csv'  => ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'],
    'zip'  => ['application/zip', 'application/x-zip-compressed'],
    'rar'  => ['application/vnd.rar', 'application/x-rar-compressed'],
    '7z'   => ['application/x-7z-compressed'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'gif'  => ['image/gif'],
    'bmp'  => ['image/bmp', 'image/x-ms-bmp'],
    'mp3'  => ['audio/mpeg', 'audio/mp3'],
    'mp4'  => ['video/mp4'],
    'avi'  => ['video/x-msvideo'],
    'mov'  => ['video/quicktime'],
    'wmv'  => ['video/x-ms-wmv'],
]);

// Настройки Bootstrap CDN
define('BOOTSTRAP_CSS', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css');
define('BOOTSTRAP_JS', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js');
