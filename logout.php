<?php
/**
 * Выход из системы
 */

require_once __DIR__ . '/includes/functions.php';

logoutUser();
setFlash('message', 'Вы вышли из системы.');
header('Location: login.php');
exit;
