<?php
/**
 * Скачивание файла
 */

require_once __DIR__ . '/includes/functions.php';
enforcePasswordChange();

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
if ($file === null) {
    header('Location: ' . ($currentUser['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$fullPath = $file['full_path'];
$originalName = $file['original_name'];
$safeAscii = preg_replace('/[^\x20-\x7E]/', '_', $originalName) ?? 'file';
$safeAscii = str_replace(['"', '\\', ';', "\r", "\n"], '_', $safeAscii);
$actualSize = filesize($fullPath);

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
header('Content-Length: ' . ($actualSize !== false ? $actualSize : $file['file_size']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');

if (readfile($fullPath) === false) {
    error_log('Ошибка чтения файла при скачивании: ' . $fullPath);
}
exit;
