<?php
/**
 * Сборка зависимостей приложения (директория config/ закрыта от веб-доступа).
 */

declare(strict_types=1);

// Автозагрузчик нужен до создания первого объекта контейнера:
// config/config.php намеренно подключает только конфигурацию, без кода приложения.
require_once dirname(__DIR__) . '/src/Bootstrap.php';
\App\Bootstrap::registerAutoloader();

use App\Container;
use App\Database\Connection;
use App\Http\Csrf;
use App\Http\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Import\ImportSession;
use App\Import\StudentImportParser;
use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Service\ClassService;
use App\Service\FileService;
use App\Service\StudentImportService;
use App\Service\StudentService;
use App\Storage\FileStorage;
use App\View;

$container = new Container();

$container->set(Connection::class, static fn (): Connection => new Connection());
$container->set(FileStorage::class, static fn (): FileStorage => new FileStorage());
$container->set(Request::class, static fn (): Request => new Request());
$container->set(Response::class, static fn (): Response => new Response());
$container->set(Csrf::class, static fn (): Csrf => new Csrf());
$container->set(Flash::class, static fn (): Flash => new Flash());
$container->set(View::class, static fn (): View => new View(BASE_DIR . '/templates'));

$container->set(UserRepository::class, static fn (Container $c): UserRepository =>
    new UserRepository($c->get(Connection::class)));
$container->set(ClassRepository::class, static fn (Container $c): ClassRepository =>
    new ClassRepository($c->get(Connection::class)));
$container->set(UploadRepository::class, static fn (Container $c): UploadRepository =>
    new UploadRepository($c->get(Connection::class)));

$container->set(AuthService::class, static fn (Container $c): AuthService =>
    new AuthService($c->get(UserRepository::class), $c->get(Csrf::class)));
$container->set(ClassService::class, static fn (Container $c): ClassService =>
    new ClassService($c->get(ClassRepository::class)));
$container->set(StudentService::class, static fn (Container $c): StudentService =>
    new StudentService(
        $c->get(Connection::class),
        $c->get(UserRepository::class),
        $c->get(ClassRepository::class),
        $c->get(UploadRepository::class),
        $c->get(FileStorage::class),
    ));
$container->set(FileService::class, static fn (Container $c): FileService =>
    new FileService(
        $c->get(Connection::class),
        $c->get(UploadRepository::class),
        $c->get(FileStorage::class),
    ));
$container->set(ImportSession::class, static fn (): ImportSession => new ImportSession());
$container->set(StudentImportParser::class, static fn (): StudentImportParser => new StudentImportParser());
$container->set(StudentImportService::class, static fn (Container $c): StudentImportService =>
    new StudentImportService(
        $c->get(Connection::class),
        $c->get(UserRepository::class),
        $c->get(ClassRepository::class),
        $c->get(StudentImportParser::class),
    ));

return $container;
