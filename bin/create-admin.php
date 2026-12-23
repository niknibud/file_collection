<?php
/**
 * Создание первой учётной записи администратора (P2, задача 2.2).
 * Параметры можно передать через ENV (ADMIN_USERNAME, ADMIN_PASSWORD, ADMIN_FULL_NAME)
 * или ввести интерактивно. Пароль не хранится в репозитории.
 * Созданный админ обязан сменить пароль при первом входе.
 */

declare(strict_types=1);

use App\Bootstrap;
use App\Container;
use App\Repository\UserRepository;
use App\Validation\Validator;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../config/config.php';
/** @var Container $container */
$container = require __DIR__ . '/../config/container.php';

Bootstrap::init();

function readInput(string $prompt): string
{
    if (function_exists('readline')) {
        $value = readline($prompt);
        return $value === false ? '' : trim($value);
    }
    echo $prompt;
    return trim((string) fgets(STDIN));
}

$username = trim((string) (getenv('ADMIN_USERNAME') ?: ''));
$password = (string) (getenv('ADMIN_PASSWORD') ?: '');
$fullName = trim((string) (getenv('ADMIN_FULL_NAME') ?: 'Администратор'));

if ($username === '') {
    $username = readInput('Логин администратора: ');
}
if ($password === '') {
    $password = readInput('Пароль администратора (мин. 8 символов): ');
}

try {
    if ($error = Validator::username($username)) {
        fwrite(STDERR, $error . "\n");
        exit(1);
    }
    if ($error = Validator::password($password, 8)) {
        fwrite(STDERR, $error . "\n");
        exit(1);
    }
    if ($error = Validator::fullName($fullName)) {
        fwrite(STDERR, $error . "\n");
        exit(1);
    }

    /** @var UserRepository $users */
    $users = $container->get(UserRepository::class);
    if ($users->hasAdmin()) {
        fwrite(STDERR, "Администратор уже существует. Создание нового админа не требуется.\n");
        exit(1);
    }

    $users->insertAdmin($username, password_hash($password, PASSWORD_DEFAULT), $fullName, true);
} catch (Throwable $e) {
    fwrite(STDERR, 'Ошибка создания администратора: ' . $e->getMessage() . "\n");
    exit(1);
}

echo "Администратор «{$username}» создан. При первом входе потребуется сменить пароль.\n";
