<?php
/**
 * Создание первой учётной записи администратора (P2, задача 2.2).
 * Параметры можно передать через ENV (ADMIN_USERNAME, ADMIN_PASSWORD, ADMIN_FULL_NAME)
 * или ввести интерактивно. Пароль не хранится в репозитории.
 * Созданный админ обязан сменить пароль при первом входе.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Только CLI.');
}

require_once __DIR__ . '/../includes/db.php';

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

if (mb_strlen($username) < 3 || mb_strlen($username) > 50) {
    fwrite(STDERR, "Логин должен содержать от 3 до 50 символов.\n");
    exit(1);
}
if (mb_strlen($password) < 8) {
    fwrite(STDERR, "Пароль должен содержать не менее 8 символов.\n");
    exit(1);
}
if ($fullName === '' || mb_strlen($fullName) > 100) {
    fwrite(STDERR, "ФИО должно содержать от 1 до 100 символов.\n");
    exit(1);
}

$stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
$stmt->execute();
if ($stmt->fetchColumn() !== false) {
    fwrite(STDERR, "Администратор уже существует. Создание нового админа не требуется.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare("
    INSERT INTO users (username, password_hash, full_name, role, must_change_password)
    VALUES (:username, :hash, :full_name, 'admin', 1)
");
$stmt->execute([
    ':username'  => $username,
    ':hash'      => $hash,
    ':full_name' => $fullName,
]);

echo "Администратор «{$username}» создан. При первом входе потребуется сменить пароль.\n";
