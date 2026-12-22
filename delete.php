<?php
/**
 * Удаление файла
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

if (deleteFile($fileId, $currentUser['id'], $currentUser['role'])) {
    setFlash('message', 'Файл удалён.');
} else {
    setFlash('error', 'Файл не найден.');
}

$redirect = $currentUser['role'] === 'admin' ? 'admin.php?tab=files' : 'dashboard.php';
header('Location: ' . $redirect);
exit;
