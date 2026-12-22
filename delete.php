<?php
/** Тонкая обёртка для совместимости URL: /delete.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'delete';
require_once __DIR__ . '/index.php';
