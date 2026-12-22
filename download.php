<?php
/** Тонкая обёртка для совместимости URL: /download.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'download';
require_once __DIR__ . '/index.php';
