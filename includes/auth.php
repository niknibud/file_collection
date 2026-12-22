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
        $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => $https || SESSION_COOKIE_SECURE,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
        session_start();
    }
}

/**
 * Отпечаток актуальных данных пользователя (для инвалидации устаревших сессий)
 */
function authFingerprint(array $user): string
{
    return hash('sha256', implode('|', [
        (string) ($user['password_hash'] ?? ''),
        (string) ($user['role'] ?? ''),
        (string) ($user['class_id'] ?? ''),
        (string) ($user['full_name'] ?? ''),
        (string) ($user['must_change_password'] ?? 0),
    ]));
}

/**
 * Синхронизировать данные пользователя в сессии
 */
function syncSessionUser(array $user): void
{
    $_SESSION['user_id']            = $user['id'];
    $_SESSION['username']           = $user['username'];
    $_SESSION['full_name']          = $user['full_name'];
    $_SESSION['class_id']           = $user['class_id'];
    $_SESSION['role']               = $user['role'];
    $_SESSION['must_change_password'] = (bool) ($user['must_change_password'] ?? false);
    $_SESSION['auth_fingerprint']   = authFingerprint($user);
}

/**
 * Получить актуальные данные пользователя из БД
 */
function fetchUserById(int $userId): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT u.id, u.username, u.password_hash, u.full_name, u.class_id, u.role,
               u.must_change_password, c.name AS class_name
        FROM users u
        LEFT JOIN classes c ON u.class_id = c.id
        WHERE u.id = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

/**
 * Есть ли в сессии идентификатор пользователя
 */
function hasSession(): bool
{
    initSession();
    return isset($_SESSION['user_id']);
}

/**
 * Проверка авторизации (данные и права всегда актуальны из БД)
 */
function isLoggedIn(): bool
{
    return getCurrentUser() !== null;
}

/**
 * Проверка: текущий пользователь — админ
 */
function isAdmin(): bool
{
    $user = getCurrentUser();
    return $user !== null && $user['role'] === 'admin';
}

/**
 * Проверка: текущий пользователь — ученик
 */
function isStudent(): bool
{
    $user = getCurrentUser();
    return $user !== null && $user['role'] === 'student';
}

/**
 * Получить текущего пользователя
 */
function getCurrentUser(): ?array
{
    if (!hasSession()) {
        return null;
    }

    $user = fetchUserById((int) $_SESSION['user_id']);
    $fingerprint = $_SESSION['auth_fingerprint'] ?? '';
    if (!$user || $fingerprint === '' || !hash_equals($fingerprint, authFingerprint($user))) {
        logoutUser();
        return null;
    }

    syncSessionUser($user);
    unset($user['password_hash']);
    $user['must_change_password'] = (bool) $user['must_change_password'];

    return $user;
}

/**
 * Целевая страница после входа (при necessity смены пароля — profile.php)
 */
function passwordChangeTarget(array $user): string
{
    if (!empty($user['must_change_password'])) {
        return 'profile.php';
    }
    return $user['role'] === 'admin' ? 'admin.php' : 'dashboard.php';
}

/**
 * Перенаправить на смену пароля, если установлен флаг must_change_password
 */
function enforcePasswordChange(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $user = getCurrentUser();
    if ($user === null || !$user['must_change_password']) {
        return;
    }
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (in_array($script, ['profile.php', 'logout.php', 'login.php'], true)) {
        return;
    }
    header('Location: profile.php');
    exit;
}

/**
 * Проверка ограничения частоты попыток входа
 */
function getLoginLockError(string $username, string $ip): ?string
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE username = :username AND ip = :ip LIMIT 1');
    $stmt->execute([':username' => $username, ':ip' => $ip]);
    $row = $stmt->fetch();

    if ($row && $row['locked_until'] !== null && strtotime($row['locked_until']) > time()) {
        $minutes = (int) ceil((strtotime($row['locked_until']) - time()) / 60);
        return "Слишком много неудачных попыток. Повторите через {$minutes} мин.";
    }
    return null;
}

/**
 * Учесть неудачную попытку входа
 */
function recordFailedLogin(string $username, string $ip): void
{
    global $pdo;
    $stmt = $pdo->prepare('
        INSERT INTO login_attempts (username, ip, attempts, locked_until)
        VALUES (:username, :ip, 1, NULL)
        ON DUPLICATE KEY UPDATE
            attempts = CASE WHEN locked_until IS NOT NULL AND locked_until > NOW()
                THEN attempts ELSE attempts + 1 END,
            locked_until = CASE WHEN attempts + 1 >= 5
                THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) ELSE NULL END
    ');
    $stmt->execute([':username' => $username, ':ip' => $ip]);
}

/**
 * Сбросить счётчик попыток после успешного входа
 */
function clearFailedLogins(string $username, string $ip): void
{
    global $pdo;
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE username = :username AND ip = :ip');
    $stmt->execute([':username' => $username, ':ip' => $ip]);
}

/**
 * Авторизация
 */
function loginUser(string $username, string $password): array
{
    global $pdo;

    $username = trim($username);
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
    $lockError = getLoginLockError($username, $ip);
    if ($lockError !== null) {
        return ['success' => false, 'errors' => [$lockError]];
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    // Фиктивная проверка выравнивает время ответа при несуществующем логине
    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
    $valid = password_verify($password, $user['password_hash'] ?? $dummyHash) && $user !== false;

    if (!$valid) {
        if ($user !== false || $username !== '') {
            recordFailedLogin($username, $ip);
        }
        return ['success' => false, 'errors' => ['Неверное имя пользователя или пароль.']];
    }

    clearFailedLogins($username, $ip);
    initSession();
    $_SESSION = [];
    session_regenerate_id(true);
    syncSessionUser($user);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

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
 * Удалить ученика и его физические файлы (только для админа)
 */
function deleteStudent(int $studentId): bool
{
    global $pdo;

    // Сначала собираем пути файлов: AFTER DELETE их уже не будет в БД (ON DELETE CASCADE)
    $pathsStmt = $pdo->prepare('SELECT file_path FROM uploads WHERE user_id = :id');
    $pathsStmt->execute([':id' => $studentId]);
    $filePaths = $pathsStmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id AND role = :role');
        $stmt->execute([':id' => $studentId, ':role' => 'student']);
        $deleted = (bool) $stmt->rowCount();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if (!$deleted) {
        return false;
    }

    foreach ($filePaths as $relativePath) {
        $fullPath = resolveUploadPath((string) $relativePath);
        if ($fullPath === null || !@unlink($fullPath)) {
            error_log('Не удалось удалить файл ученика "' . $relativePath . '"; повторная очистка: bin/storage-audit.php --fix');
        }
    }

    $userDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . $studentId;
    if (is_dir($userDir)) {
        $entries = array_diff(scandir($userDir) ?: [], ['.', '..']);
        if ($entries === []) {
            @rmdir($userDir);
        }
    }

    return true;
}
