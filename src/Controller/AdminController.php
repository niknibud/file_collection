<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\ClassService;
use App\Service\StudentService;
use App\Util\Format;

final class AdminController extends AbstractController
{
    public function handle(): void
    {
        $this->requireAdmin();

        $tab = (string) $this->request->get('tab', 'students');
        if (!in_array($tab, ['students', 'classes', 'files'], true)) {
            $tab = 'students';
        }

        $flash = $this->flash->take();
        $message = $flash['message'];
        $error = $flash['error'];
        $errors = [];
        $old = [];

        if ($this->request->isPost()) {
            $errors = $this->handleAction();
            if ($errors !== []) {
                $old = $this->oldInput();
            }
        }

        $data = [
            'pageTitle'   => 'Админ-панель — File Collection',
            'currentPage' => 'admin',
            'tab'         => $tab,
            'message'     => $message,
            'error'       => $error,
            'errors'      => $errors,
            'old'         => $old,
            'formatSize'  => Format::fileSize(...),
            'formatDate'  => Format::dateTime(...),
        ];

        // Загружаем только данные активной вкладки (P4.2)
        if ($tab === 'students') {
            /** @var ClassRepository $classes */
            $classes = $this->container->get(ClassRepository::class);
            /** @var UserRepository $users */
            $users = $this->container->get(UserRepository::class);
            $data['classes'] = $classes->getAll();
            $data['students'] = $users->getAllStudents();
        } elseif ($tab === 'classes') {
            /** @var ClassRepository $classes */
            $classes = $this->container->get(ClassRepository::class);
            $data['classes'] = $classes->getAllWithStudentCount(); // один запрос вместо N+1 (P4.1)
        } elseif ($tab === 'files') {
            $studentId = $this->request->intParam('student_id', 'get');
            /** @var UserRepository $users */
            $users = $this->container->get(UserRepository::class);
            $student = $studentId > 0 ? $users->findById($studentId) : null;
            if ($student !== null && $student['role'] === 'student') {
                /** @var UploadRepository $uploads */
                $uploads = $this->container->get(UploadRepository::class);
                $data['studentInfo'] = $student;
                $data['studentFiles'] = $uploads->getForUser($studentId, 'admin');
            } else {
                $data['studentInfo'] = null;
                $data['studentFiles'] = [];
            }
        }

        $this->render('admin', $data);
    }

    /**
     * Обрабатывает POST-действие. Возвращает список ошибок; при успехе выполняет редирект и завершает запрос.
     *
     * @return list<string>
     */
    private function handleAction(): array
    {
        $this->requireCsrf();

        $action = (string) $this->request->post('action', '');
        /** @var ClassService $classService */
        $classService = $this->container->get(ClassService::class);
        /** @var StudentService $studentService */
        $studentService = $this->container->get(StudentService::class);

        switch ($action) {
            case 'create_class':
                $result = $classService->create(
                    (string) $this->request->post('class_name', ''),
                    (string) $this->request->post('teacher_name', '')
                );
                if (!$result['success']) {
                    return $result['errors'];
                }
                $this->flash->set('message', 'Класс создан.');
                $this->response->redirect('admin.php?tab=classes');

            case 'delete_class':
                if ($classService->delete($this->request->intParam('id'))) {
                    $this->flash->set('message', 'Класс удалён.');
                } else {
                    $this->flash->set('error', 'Класс не найден.');
                }
                $this->response->redirect('admin.php?tab=classes');

            case 'create_student':
                $result = $studentService->create(
                    (string) $this->request->post('username', ''),
                    (string) $this->request->post('password', ''),
                    (string) $this->request->post('full_name', ''),
                    $this->request->post('class_id')
                );
                if (!$result['success']) {
                    return $result['errors'];
                }
                $this->flash->set('message', 'Ученик создан.');
                $this->response->redirect('admin.php?tab=students');

            case 'reset_password':
                $studentId = $this->request->intParam('student_id');
                if ($studentService->resetPassword($studentId, (string) $this->request->post('new_password', ''))) {
                    $this->flash->set('message', 'Пароль ученика изменён.');
                    $this->response->redirect('admin.php?tab=students');
                }
                return ['Не удалось изменить пароль.'];

            case 'delete_student':
                if ($studentService->delete($this->request->intParam('id'))) {
                    $this->flash->set('message', 'Ученик удалён.');
                } else {
                    $this->flash->set('error', 'Ученик не найден.');
                }
                $this->response->redirect('admin.php?tab=students');

            default:
                return ['Неизвестное действие.'];
        }
    }

    /**
     * Данные формы для повторного заполнения после ошибки валидации.
     *
     * @return array<string, string>
     */
    private function oldInput(): array
    {
        $old = [];
        foreach (['class_name', 'teacher_name', 'username', 'full_name', 'class_id'] as $field) {
            $value = $this->request->post($field);
            $old[$field] = is_scalar($value) ? (string) $value : '';
        }
        return $old;
    }
}
