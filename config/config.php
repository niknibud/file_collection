<?php
/**
 * Конфигурация приложения.
 * Приоритет: config/config.local.php (для виртуального хостинга) → ENV → значения по умолчанию.
 * Файл config.local.php не коммитится (см. .gitignore).
 */

declare(strict_types=1);

$localConfigPath = __DIR__ . '/config.local.php';
$localConfig = is_file($localConfigPath) ? (require $localConfigPath) : [];
if (!is_array($localConfig)) {
    $localConfig = [];
}
define('LOCAL_CONFIG', $localConfig);

function env(string $key, $default = null)
{
    $local = LOCAL_CONFIG;
    if (array_key_exists($key, $local) && $local[$key] !== null && $local[$key] !== '') {
        return $local[$key];
    }
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return ($value !== false && $value !== '') ? $value : $default;
}

define('BASE_DIR', dirname(__DIR__));

// Параметры базы данных
define('DB_HOST', (string) env('DB_HOST', 'mysql'));
define('DB_NAME', (string) env('DB_NAME', 'file_collection'));
define('DB_USER', (string) env('DB_USER', 'fileuser'));
define('DB_PASS', (string) env('DB_PASS', 'filepass'));
define('DB_CHARSET', 'utf8mb4');

// Параметры сессии
define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', 3600));
define('SESSION_COOKIE_SECURE', in_array(strtolower((string) env('SESSION_COOKIE_SECURE', '0')), ['1', 'true', 'yes'], true));

// Токен однократной веб-установки первого админа (без дефолтного значения!)
define('SETUP_TOKEN', (string) env('SETUP_TOKEN', ''));

// Часовой пояс приложения: используется PHP и сессией MySQL, чтобы время в интерфейсе
// совпадало независимо от настроек сервера БД (Docker — UTC, хостинг — локальное время).
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Europe/Moscow'));

// Логи приложения (каталог исключён из Git и закрыт от веб-доступа)
define('LOG_DIR', (string) env('LOG_DIR', BASE_DIR . '/logs'));

// Постраничная выдача списков учеников и файлов
define('PAGE_SIZE', 20);

// Параметры загрузки файлов
// Каталог загруженных файлов (на хостинге можно вынести за пределы корня сайта)
define('UPLOAD_DIR', (string) env('UPLOAD_DIR', BASE_DIR . '/uploads/'));
define('MAX_FILE_SIZE', 100 * 1024 * 1024); // 100 МБ

// Импорт учеников из CSV/XLSX (админ-панель)
define('IMPORT_MAX_FILE_SIZE', 2 * 1024 * 1024); // 2 МБ
define('IMPORT_MAX_ROWS', 1000); // строк с данными (без заголовка)
define('IMPORT_PREVIEW_TTL', 900); // 15 минут на подтверждение предпросмотра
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
