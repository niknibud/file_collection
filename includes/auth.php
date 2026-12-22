<?php
/**
 * Аутентификация и управление пользователями
 */

require_once __DIR__ . '/db.php';

/**
 * Инициализация сессии
 */
function initSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        session_start();
    }
}

/**
 * Проверка авторизации
 */
function isLoggedIn(): bool
{
    initSession();
    return isset($_SESSION['user_id']);
}

/**
 * Проверка: текущий пользователь — админ
 */
function isAdmin(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin';
}

/**
 * Проверка: текущий пользователь — ученик
 */
function isStudent(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'student';
}

/**
 * Получить текущего пользователя
 */
function getCurrentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id'        => $_SESSION['user_id'],
        'username'  => $_SESSION['username'] ?? '',
        'full_name' => $_SESSION['full_name'] ?? '',
        'class_id'  => $_SESSION['class_id'] ?? null,
        'role'      => $_SESSION['role'] ?? '',
    ];
}

/**
 * Авторизация
 */
function loginUser(string $username, string $password): array
{
    global $pdo;

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['success' => false, 'errors' => ['Неверное имя пользователя или пароль.']];
    }

    initSession();
    $_SESSION['user_id']    = $user['id'];
    $_SESSION['username']   = $user['username'];
    $_SESSION['full_name']  = $user['full_name'];
    $_SESSION['class_id']   = $user['class_id'];
    $_SESSION['role']       = $user['role'];

    return ['success' => true];
}

/**
 * Выход из системы
 */
function logoutUser(): void
{
    initSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Создать ученика (только для админа)
 */
function createStudent(string $username, string $password, string $fullName, ?int $classId): array
{
    global $pdo;

    $errors = [];

    $username = trim($username);
    $fullName = trim($fullName);

    if (mb_strlen($username) < 3 || mb_strlen($username) > 50) {
        $errors[] = 'Имя пользователя: от 3 до 50 символов.';
    }
    if (mb_strlen($password) < 6) {
        $errors[] = 'Пароль: минимум 6 символов.';
    }
    if ($fullName === '') {
        $errors[] = 'Укажите ФИО ученика.';
    }
    if (mb_strlen($fullName) > 100) {
        $errors[] = 'ФИО ученика: не более 100 символов.';
    }

    if ($classId !== null && $classId > 0) {
        $stmt = $pdo->prepare('SELECT id FROM classes WHERE id = :id');
        $stmt->execute([':id' => $classId]);
        if (!$stmt->fetchColumn()) {
            $errors[] = 'Указанный класс не существует.';
        }
    } else {
        $classId = null;
    }

    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    try {
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, full_name, class_id, role) VALUES (:username, :hash, :full_name, :class_id, :role)');
        $stmt->execute([
            ':username'  => $username,
            ':hash'      => $passwordHash,
            ':full_name' => $fullName,
            ':class_id'  => $classId,
            ':role'      => 'student',
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return ['success' => false, 'errors' => ['Пользователь с таким именем уже существует.']];
        }
        throw $e;
    }

    return ['success' => true];
}

/**
 * Изменить пароль ученика (только для админа)
 */
function resetStudentPassword(int $studentId, string $newPassword): bool
{
    global $pdo;

    if (strlen($newPassword) < 6) {
        return false;
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND role = :role');
    $stmt->execute([
        ':hash' => $hash,
        ':id'   => $studentId,
        ':role' => 'student',
    ]);

    return (bool) $stmt->rowCount();
}

/**
 * Удалить ученика (только для админа)
 */
function deleteStudent(int $studentId): bool
{
    global $pdo;

    $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id AND role = :role');
    $stmt->execute([':id' => $studentId, ':role' => 'student']);
    return (bool) $stmt->rowCount();
}
