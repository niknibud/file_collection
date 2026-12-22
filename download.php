<?php
/**
 * Скачивание файла
 */

require_once __DIR__ . '/includes/functions.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$currentUser = getCurrentUser();
$fileId = (int) ($_GET['id'] ?? 0);

if ($fileId <= 0) {
    header('Location: ' . ($currentUser['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$file = downloadFile($fileId, $currentUser['id'], $currentUser['role']);

if (!$file) {
    header('Location: ' . ($currentUser['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$fullPath = UPLOAD_DIR . $file['file_path'];

if (!file_exists($fullPath)) {
    die('Файл не найден на сервере.');
}

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($file['original_name']) . '"');
header('Content-Length: ' . $file['file_size']);
header('X-Content-Type-Options: nosniff');

readfile($fullPath);
exit;
