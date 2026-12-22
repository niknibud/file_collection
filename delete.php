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
    $redirect = $currentUser['role'] === 'admin' ? 'admin.php' : 'dashboard.php';
    header("Location: {$redirect}?message=Файл удалён.");
} else {
    $redirect = $currentUser['role'] === 'admin' ? 'admin.php' : 'dashboard.php';
    header("Location: {$redirect}?error=Файл не найден.");
}
exit;
