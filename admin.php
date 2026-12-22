<?php
/** Тонкая обёртка для совместимости URL: /admin.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'admin';
require_once __DIR__ . '/index.php';
