<?php

declare(strict_types=1);

namespace App\Controller;

use App\Log;
use App\Repository\UserRepository;
use App\Validation\Validator;
use PDOException;

/**
 * Однократная веб-установка первого администратора (для хостинга без CLI/SSH).
 * Доступна только при заданном SETUP_TOKEN и отсутствии администратора в БД.
 */
final class InstallController extends AbstractController
{
    public function handle(): void
    {
        if (SETUP_TOKEN === '') {
            $this->response->errorPage(404, 'Страница не найдена', 'Установка отключена: не задан SETUP_TOKEN.');
        }

        /** @var UserRepository $users */
        $users = $this->container->get(UserRepository::class);
        try {
            $installed = $users->hasAdmin();
        } catch (PDOException) {
            $this->response->errorPage(503, 'Сервис временно недоступен', 'Не удалось подключиться к базе данных.');
        }
        if ($installed) {
            $this->response->errorPage(403, 'Установка уже выполнена', 'Администратор уже создан.');
        }

        $errors = [];
        if ($this->request->isPost()) {
            if (!$this->csrf->verify($this->request->post('csrf_token'))) {
                $errors[] = 'Ошибка безопасности.';
            } elseif (!hash_equals(SETUP_TOKEN, (string) $this->request->post('setup_token', ''))) {
                $errors[] = 'Неверный токен установки.';
            } else {
                $username = trim((string) $this->request->post('username', ''));
                $fullName = trim((string) $this->request->post('full_name', 'Администратор'));
                $password = (string) $this->request->post('password', '');
                $confirm = (string) $this->request->post('confirm_password', '');

                $errors = array_filter([
                    Validator::username($username),
                    Validator::fullName($fullName),
                    Validator::password($password, 8),
                    $password !== $confirm ? 'Пароли не совпадают.' : null,
                ]);

                if ($errors === []) {
                    try {
                        $users->insertAdmin($username, password_hash($password, PASSWORD_DEFAULT), $fullName, false);
                    } catch (PDOException $e) {
                        if ($e->getCode() === '23000') {
                            $errors[] = 'Пользователь с таким именем уже существует.';
                        } else {
                            throw $e;
                        }
                    }
                    if ($errors === []) {
                        Log::info('install.admin_created', ['username' => $username]);
                        $this->flash->set('message', 'Администратор создан. Войдите в систему.');
                        $this->response->redirect('login.php');
                    }
                }
            }
        }

        $this->render('install', [
            'pageTitle'       => 'Установка — File Collection',
            'currentPage'     => 'install',
            'isAuthenticated' => false,
            'user'            => null,
            'errors'          => array_values($errors),
        ]);
    }
}
