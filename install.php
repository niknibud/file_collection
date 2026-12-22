<?php
/** Тонкая обёртка для совместимости URL: /install.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'install';
require_once __DIR__ . '/index.php';
