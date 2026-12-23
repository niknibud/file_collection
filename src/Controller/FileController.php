<?php

declare(strict_types=1);

namespace App\Controller;

use App\Log;
use App\Service\FileService;

final class FileController extends AbstractController
{
    public function download(): void
    {
        $user = $this->requireLogin();
        $fileId = $this->request->intParam('id', 'get');
        $fallback = $user['role'] === 'admin' ? 'admin.php?tab=files' : 'dashboard.php';
        if ($fileId <= 0) {
            $this->response->redirect($fallback);
        }

        /** @var FileService $files */
        $files = $this->container->get(FileService::class);
        $file = $files->forDownload($fileId, (int) $user['id'], (string) $user['role']);
        if ($file === null) {
            Log::warning('file.download_denied', [
                'file_id' => $fileId,
                'user_id' => (int) $user['id'],
                'role'    => $user['role'],
            ]);
            $this->response->redirect($fallback);
        }

        $this->response->download($file['full_path'], (string) $file['original_name'], $file['file_size']);
    }

    public function delete(): void
    {
        $user = $this->requireLogin();
        $admin = $user['role'] === 'admin';
        $redirect = $admin ? 'admin.php?tab=files' : 'dashboard.php';

        if (!$this->request->isPost() || !$this->csrf->verify($this->request->post('csrf_token'))) {
            $this->flash->set('error', 'Ошибка безопасности.');
            $this->response->redirect($redirect);
        }

        $fileId = $this->request->intParam('id');
        if ($fileId <= 0) {
            $this->flash->set('error', 'Файл не найден.');
            $this->response->redirect($redirect);
        }

        if ($admin && $this->request->intParam('student_id') > 0) {
            $redirect .= '&student_id=' . $this->request->intParam('student_id');
        }

        /** @var FileService $files */
        $files = $this->container->get(FileService::class);
        if ($files->delete($fileId, (int) $user['id'], (string) $user['role'])) {
            $this->flash->set('message', 'Файл удалён.');
        } else {
            Log::warning('file.delete_denied', [
                'file_id' => $fileId,
                'user_id' => (int) $user['id'],
                'role'    => $user['role'],
            ]);
            $this->flash->set('error', 'Файл не найден.');
        }

        $this->response->redirect($redirect);
    }
}
