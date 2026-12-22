<?php
/**
 * Удаление файла
 */

require_once __DIR__ . '/includes/functions.php';
enforcePasswordChange();

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$currentUser = getCurrentUser();
$redirect = $currentUser['role'] === 'admin' ? 'admin.php?tab=files' : 'dashboard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    setFlash('error', 'Ошибка безопасности.');
    header('Location: ' . $redirect);
    exit;
}

$fileId = (int) ($_POST['id'] ?? 0);
if ($fileId <= 0) {
    setFlash('error', 'Файл не найден.');
    header('Location: ' . $redirect);
    exit;
}

if ($currentUser['role'] === 'admin' && !empty($_POST['student_id'])) {
    $redirect .= '&student_id=' . (int) $_POST['student_id'];
}

if (deleteFile($fileId, $currentUser['id'], $currentUser['role'])) {
    setFlash('message', 'Файл удалён.');
} else {
    setFlash('error', 'Файл не найден.');
}

header('Location: ' . $redirect);
exit;
