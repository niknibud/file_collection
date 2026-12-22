<?php
/**
 * Выход из системы
 */

require_once __DIR__ . '/includes/functions.php';

logoutUser();
header('Location: login.php?message=Вы вышли из системы.');
exit;
