<?php
/** Тонкая обёртка для совместимости URL: /login.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'login';
require_once __DIR__ . '/index.php';
