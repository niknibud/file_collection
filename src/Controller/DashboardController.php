<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UploadRepository;
use App\Service\FileService;
use App\Util\Format;
use App\Util\Paginator;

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
            $this->requireCsrf();
            /** @var FileService $files */
            $files = $this->container->get(FileService::class);

            $list = FileService::normalizeFiles($this->request->file('files'));
            if ($list === []) {
                $single = $this->request->file('file');
                if (is_array($single) && (int) ($single['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $list = [$single];
                }
            }
            $result = $files->uploadMany((int) $user['id'], $list);

            if ($this->wantsJson()) {
                $this->response->json([
                    'success'    => $result['uploaded'] > 0,
                    'uploaded'   => $result['uploaded'],
                    'duplicates' => $result['duplicates'],
                    'errors'     => $result['errors'],
                ]);
            }

            if ($result['uploaded'] > 0 && $result['errors'] === []) {
                $this->flash->set('message', self::uploadSummary($result));
                $this->response->redirect('dashboard.php');
            }
            $errors = $result['errors'];
            if ($result['uploaded'] > 0 || $result['duplicates'] > 0) {
                $message = self::uploadSummary($result);
            }
        }

        /** @var UploadRepository $uploads */
        $uploads = $this->container->get(UploadRepository::class);
        $search = trim((string) $this->request->get('q', ''));
        $pagination = new Paginator($uploads->countForUser((int) $user['id'], 'student', null, $search), PAGE_SIZE, $this->request->intParam('page', 'get'));
        $fileRows = $uploads->getForUser((int) $user['id'], 'student', null, $search, $pagination->perPage, $pagination->offset);
        $stats = $uploads->getStats((int) $user['id']);

        $this->render('dashboard', [
            'pageTitle'   => 'Мои файлы — File Collection',
            'currentPage' => 'dashboard',
            'message'     => $message,
            'error'       => $error,
            'errors'      => $errors,
            'files'       => $fileRows,
            'stats'       => $stats,
            'search'      => $search,
            'pagination'  => $pagination,
            'paginationBase' => 'dashboard.php?q=' . rawurlencode($search) . '&',
            'formatSize'  => Format::fileSize(...),
            'formatDate'  => Format::dateTime(...),
            'maxFileSize' => (int) ceil(MAX_FILE_SIZE / 1024 / 1024),
            'acceptExtensions' => implode(',', array_map(
                static fn (string $ext): string => '.' . $ext,
                ALLOWED_EXTENSIONS
            )),
        ]);
    }

    private function wantsJson(): bool
    {
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            return true;
        }
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    /**
     * @param array{uploaded: int, duplicates: int, errors: list<string>} $result
     */
    private static function uploadSummary(array $result): string
    {
        $parts = [];
        if ($result['uploaded'] > 0) {
            $parts[] = 'загружено файлов: ' . $result['uploaded'];
        }
        if ($result['duplicates'] > 0) {
            $parts[] = 'пропущено дубликатов: ' . $result['duplicates'];
        }
        return $parts === [] ? 'Файлы не загружены.' : ucfirst(implode(', ', $parts)) . '.';
    }
}
