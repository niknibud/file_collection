<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\Csrf;
use App\Http\Request;
use App\Log;
use App\Repository\UserRepository;
use App\Validation\Validator;

/**
 * Аутентификация, сессия, инвалидация устаревших прав, смена пароля.
 */
final class AuthService
{
    private ?string $dummyHash = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly Csrf $csrf,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        $user = $this->users->findById((int) $_SESSION['user_id']);
        $fingerprint = $_SESSION['auth_fingerprint'] ?? '';
        if ($user === null || $fingerprint === '' || !hash_equals($fingerprint, $this->fingerprint($user))) {
            $this->logout();
            return null;
        }

        $this->syncSessionUser($user);
        unset($user['password_hash']);
        $user['must_change_password'] = (bool) $user['must_change_password'];
        return $user;
    }

    public function isLoggedIn(): bool
    {
        return $this->currentUser() !== null;
    }

    public function isAdmin(): bool
    {
        $user = $this->currentUser();
        return $user !== null && $user['role'] === 'admin';
    }

    /**
     * @param array<string, mixed> $user
     */
    public function passwordChangeTarget(array $user): string
    {
        if (!empty($user['must_change_password'])) {
            return 'profile.php';
        }
        return $user['role'] === 'admin' ? 'admin.php' : 'dashboard.php';
    }

    /**
     * Возвращает true, если нужно перенаправить на принудительную смену пароля.
     */
    public function mustRedirectToPasswordChange(string $route): bool
    {
        $user = $this->currentUser();
        if ($user === null || !$user['must_change_password']) {
            return false;
        }
        return !in_array($route, ['profile', 'logout', 'login', 'install'], true);
    }

    /**
     * @return array{success: bool, errors: list<string>}
     */
    public function login(string $username, string $password): array
    {
        $username = trim($username);
        $ip = Request::ip();
        $lockError = $this->users->getLoginLockError($username, $ip);
        if ($lockError !== null) {
            Log::warning('auth.locked', ['username' => $username, 'ip' => $ip]);
            return ['success' => false, 'errors' => [$lockError]];
        }

        $user = $this->users->findByUsername($username);
        // Фиктивная проверка выравнивает время ответа при несуществующем логине
        if ($this->dummyHash === null) {
            $this->dummyHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        }
        $valid = password_verify($password, $user['password_hash'] ?? $this->dummyHash) && $user !== null;

        if (!$valid) {
            if ($user !== null || $username !== '') {
                $this->users->recordFailedLogin($username, $ip);
            }
            Log::warning('auth.login_failed', [
                'username' => mb_substr($username, 0, 50),
                'ip'       => $ip,
                'exists'   => $user !== null,
            ]);
            return ['success' => false, 'errors' => ['Неверное имя пользователя или пароль.']];
        }

        $this->users->clearFailedLogins($username, $ip);
        $_SESSION = [];
        session_regenerate_id(true);
        $this->syncSessionUser($user);
        $this->csrf->regenerate();
        Log::info('auth.login', ['user_id' => (int) $user['id'], 'role' => $user['role']]);

        return ['success' => true, 'errors' => []];
    }

    public function logout(): void
    {
        if (isset($_SESSION['user_id'])) {
            Log::info('auth.logout', ['user_id' => (int) $_SESSION['user_id']]);
        }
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
     * @return array{success: bool, errors: list<string>}
     */
    public function changePassword(int $userId, string $newPassword, string $confirmPassword): array
    {
        $user = $this->users->findById($userId);
        if ($user === null) {
            return ['success' => false, 'errors' => ['Пользователь не найден.']];
        }

        $forced = (bool) $user['must_change_password'];
        $minLength = $forced ? 8 : 6;
        $error = Validator::password($newPassword, $minLength);
        if ($error !== null) {
            return ['success' => false, 'errors' => [$error]];
        }
        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'errors' => ['Пароли не совпадают.']];
        }

        $this->users->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));
        $fresh = $this->users->findById($userId);
        if ($fresh !== null) {
            $this->syncSessionUser($fresh); // обновляет отпечаток текущей сессии и инвалидирует другие
        }
        Log::info('auth.password_changed', ['user_id' => $userId, 'forced' => $forced]);
        return ['success' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function fingerprint(array $user): string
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
     * @param array<string, mixed> $user
     */
    private function syncSessionUser(array $user): void
    {
        $_SESSION['user_id']              = $user['id'];
        $_SESSION['username']             = $user['username'];
        $_SESSION['full_name']            = $user['full_name'];
        $_SESSION['class_id']             = $user['class_id'];
        $_SESSION['role']                 = $user['role'];
        $_SESSION['must_change_password'] = (bool) $user['must_change_password'];
        $_SESSION['auth_fingerprint']     = $this->fingerprint($user);
    }
}
