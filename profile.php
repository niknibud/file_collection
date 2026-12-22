<?php
/** Тонкая обёртка для совместимости URL: /profile.php */

declare(strict_types=1);

$_SERVER['FC_ROUTE'] = 'profile';
require_once __DIR__ . '/index.php';
