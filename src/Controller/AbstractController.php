<?php

declare(strict_types=1);

namespace App\Controller;

use App\Container;
use App\Http\Csrf;
use App\Http\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Log;
use App\Service\AuthService;
use App\View;

abstract class AbstractController
{
    protected Request $request;
    protected Response $response;
    protected View $view;
    protected AuthService $auth;
    protected Flash $flash;
    protected Csrf $csrf;

    public function __construct(protected readonly Container $container)
    {
        $this->request = $container->get(Request::class);
        $this->response = $container->get(Response::class);
        $this->view = $container->get(View::class);
        $this->auth = $container->get(AuthService::class);
        $this->flash = $container->get(Flash::class);
        $this->csrf = $container->get(Csrf::class);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $template, array $data = []): void
    {
        $user = $this->auth->currentUser();
        $this->response->render($this->view, $template, array_merge([
            'csrfToken'          => $this->csrf->token(),
            'flash'              => $this->flash->take(),
            'user'               => $user,
            'isAuthenticated'    => $user !== null,
            'mustChangePassword' => (bool) ($user['must_change_password'] ?? false),
            'currentPage'        => '',
            'pageTitle'          => 'File Collection',
            'message'            => null,
            'errors'             => [],
        ], $data));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function requireLogin(): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->rememberIntendedUrl();
            Log::info('access.redirect_to_login', ['uri' => $_SERVER['REQUEST_URI'] ?? null]);
            $this->response->redirect('login.php');
        }
        return $user;
    }

    /**
     * Запоминает целевой URL, чтобы вернуть пользователя на него после входа (только GET).
     */
    private function rememberIntendedUrl(): void
    {
        if (!$this->request->isPost()) {
            $uri = \App\Util\Url::safeRedirectTarget((string) ($_SERVER['REQUEST_URI'] ?? ''));
            if ($uri !== null && preg_match('#^/(login|logout)\.php#', $uri) !== 1) {
                $_SESSION['intended_url'] = $uri;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function requireAdmin(): array
    {
        $user = $this->requireLogin();
        if ($user['role'] !== 'admin') {
            Log::warning('access.denied', [
                'required' => 'admin',
                'user_id'  => (int) $user['id'],
                'role'     => $user['role'],
                'uri'      => $_SERVER['REQUEST_URI'] ?? null,
            ]);
            $this->response->redirect('dashboard.php');
        }
        return $user;
    }

    /**
     * Проверка CSRF для мутирующих POST-запросов: при неверном токене отдаёт 403.
     */
    protected function requireCsrf(): void
    {
        if ($this->csrf->verify($this->request->post('csrf_token'))) {
            return;
        }

        Log::warning('csrf.rejected', [
            'uri'     => $_SERVER['REQUEST_URI'] ?? null,
            'user_id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        ]);

        $this->response->errorPage(
            403,
            'Запрос отклонён',
            'Токен безопасности недействителен. Обновите страницу и повторите действие.'
        );
    }
}
