<?php
/**
 * Единая точка входа (front controller).
 * Все существующие URL (login.php, admin.php?tab=..., download.php?id=...) работают
 * через тонкие обёртки в корне, задающие $_SERVER['FC_ROUTE'].
 * Дополнительно поддерживается ?route=... и PATH_INFO.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/container.php';

use App\Bootstrap;
use App\Controller\AdminController;
use App\Controller\AuthController;
use App\Controller\DashboardController;
use App\Controller\FileController;
use App\Controller\HomeController;
use App\Controller\InstallController;
use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;

Bootstrap::init();

/** @var App\Container $container */
$route = (new Request())->route();
/** @var AuthService $auth */
$auth = $container->get(AuthService::class);

// Принудительная смена временного пароля до доступа к остальным страницам
if ($auth->mustRedirectToPasswordChange($route)) {
    (new Response())->redirect('profile.php');
}

switch ($route) {
    case 'index':
        (new HomeController($container))->handle();
        break;
    case 'login':
        (new AuthController($container))->login();
        break;
    case 'logout':
        (new AuthController($container))->logout();
        break;
    case 'profile':
        (new AuthController($container))->profile();
        break;
    case 'install':
        (new InstallController($container))->handle();
        break;
    case 'dashboard':
        (new DashboardController($container))->handle();
        break;
    case 'admin':
        (new AdminController($container))->handle();
        break;
    case 'download':
        (new FileController($container))->download();
        break;
    case 'delete':
        (new FileController($container))->delete();
        break;
    default:
        (new Response())->errorPage(404, 'Страница не найдена', 'Запрошенная страница не существует.');
}
