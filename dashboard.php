<?php
/** Тонкая обёртка для совместимости URL: /dashboard.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'dashboard';
require_once __DIR__ . '/index.php';
