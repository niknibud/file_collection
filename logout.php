<?php
/** Тонкая обёртка для совместимости URL: /logout.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'logout';
require_once __DIR__ . '/index.php';
