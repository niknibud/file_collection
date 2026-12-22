<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UploadRepository;
use App\Service\FileService;
use App\Util\Format;

final class DashboardController extends AbstractController
{
    public function handle(): void
    {
        $user = $this->requireLogin();
        if ($user['role'] !== 'student') {
            $this->response->redirect('admin.php');
        }

        $flash = $this->flash->take();
        $message = $flash['message'];
        $error = $flash['error'];
        $errors = [];

        if ($this->request->isPost()) {
            if (!$this->csrf->verify($this->request->post('csrf_token'))) {
                $error = 'Ошибка безопасности.';
            } else {
                /** @var FileService $files */
                $files = $this->container->get(FileService::class);
                $result = $files->upload((int) $user['id'], $this->request->file('file'));
                if ($result['success']) {
                    $this->flash->set('message', 'Файл загружен!');
                    $this->response->redirect('dashboard.php');
                }
                $errors = $result['errors'];
            }
        }

        /** @var UploadRepository $uploads */
        $uploads = $this->container->get(UploadRepository::class);
        $fileRows = $uploads->getForUser((int) $user['id'], 'student');
        $stats = $uploads->getStats((int) $user['id']);

        $this->render('dashboard', [
            'pageTitle'   => 'Мои файлы — File Collection',
            'currentPage' => 'dashboard',
            'message'     => $message,
            'error'       => $error,
            'errors'      => $errors,
            'files'       => $fileRows,
            'stats'       => $stats,
            'formatSize'  => Format::fileSize(...),
            'formatDate'  => Format::dateTime(...),
            'maxFileSize' => (int) ceil(MAX_FILE_SIZE / 1024 / 1024),
        ]);
    }
}
