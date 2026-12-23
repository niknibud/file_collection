<?php

declare(strict_types=1);

namespace App\Controller;

use App\Util\Url;

final class AuthController extends AbstractController
{
    public function login(): void
    {
        if ($this->auth->isLoggedIn()) {
            $user = $this->auth->currentUser();
            $this->response->redirect($this->auth->passwordChangeTarget($user));
        }

        $errors = [];
        $username = '';
        if ($this->request->isPost()) {
            $this->requireCsrf();
            $username = trim((string) $this->request->post('username', ''));
            $password = (string) $this->request->post('password', '');
            if ($username === '' || $password === '') {
                $errors[] = 'Введите имя пользователя и пароль.';
            } else {
                // Целевой URL читаем до входа: AuthService::login() очищает сессию
                $rawIntended = $_SESSION['intended_url'] ?? null;
                $intended = Url::safeRedirectTarget(is_string($rawIntended) ? $rawIntended : null);
                $result = $this->auth->login($username, $password);
                if ($result['success']) {
                    unset($_SESSION['intended_url']);
                    $user = $this->auth->currentUser();
                    if (!empty($user['must_change_password'])) {
                        $this->flash->set('message', 'Необходимо сменить временный пароль перед началом работы.');
                        $intended = null;
                    }
                    $this->response->redirect($intended ?? $this->auth->passwordChangeTarget($user));
                }
                $errors = $result['errors'];
            }
        }

        $this->render('login', [
            'pageTitle'   => 'Вход — File Collection',
            'currentPage' => 'login',
            'errors'      => $errors,
            'username'    => $username,
        ]);
    }

    public function logout(): void
    {
        $this->auth->logout();
        $this->csrf->regenerate();
        $this->flash->set('message', 'Вы вышли из системы.');
        $this->response->redirect('login.php');
    }

    public function profile(): void
    {
        $user = $this->requireLogin();
        $errors = [];
        $message = null;
        $mustChangePassword = (bool) ($user['must_change_password'] ?? false);

        if ($this->request->isPost()) {
            $this->requireCsrf();
            $newPassword = (string) $this->request->post('new_password', '');
            $confirmPassword = (string) $this->request->post('confirm_password', '');
            if ($newPassword === '' && !$mustChangePassword) {
                $errors[] = 'Введите новый пароль.';
            } elseif ($newPassword !== '' || $mustChangePassword) {
                $result = $this->auth->changePassword((int) $user['id'], $newPassword, $confirmPassword);
                if ($result['success']) {
                    $flashMessage = $this->flash->take()['message'];
                    $message = $flashMessage ?? 'Пароль изменён.';
                    $mustChangePassword = false;
                } else {
                    $errors = $result['errors'];
                }
            }
        }

        if ($mustChangePassword && $message === null && $errors === []) {
            $message = 'Смените временный пароль, чтобы продолжить работу.';
        }

        $this->render('profile', [
            'pageTitle'          => 'Профиль — File Collection',
            'currentPage'        => 'profile',
            'mustChangePassword' => $mustChangePassword,
            'message'            => $message,
            'errors'             => $errors,
        ]);
    }
}
