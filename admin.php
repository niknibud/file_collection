<?php
/**
 * Админ-панель
 */

require_once __DIR__ . '/includes/functions.php';
enforcePasswordChange();

require_once __DIR__ . '/includes/view.php';
$view = new View();

if (!isAdmin()) {
    header('Location: login.php');
    exit;
}

$currentUser = getCurrentUser();
$flash = getFlashMessages();
$message = $flash['message'];
$error = $flash['error'];
$tab = $_GET['tab'] ?? 'students';

// ========================
// Обработка действий
// ========================

$action = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ($_POST['action'] ?? '') : '';

// Создать класс
if ($action === 'create_class') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        $result = createClass($_POST['class_name'] ?? '', $_POST['teacher_name'] ?? null);
        if ($result['success']) {
            setFlash('message', 'Класс создан.');
            header('Location: admin.php?tab=classes');
            exit;
        }
        $error = implode(' ', $result['errors']);
    }
}

// Удалить класс
if ($action === 'delete_class') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        if (deleteClass((int) ($_POST['id'] ?? 0))) {
            setFlash('message', 'Класс удалён.');
        } else {
            setFlash('error', 'Класс не найден.');
        }
        header('Location: admin.php?tab=classes');
        exit;
    }
}

// Создать ученика
if ($action === 'create_student') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        $classId = (isset($_POST['class_id']) && $_POST['class_id'] !== '')
            ? (int) $_POST['class_id']
            : null;
        $result = createStudent(
            $_POST['username'] ?? '',
            $_POST['password'] ?? '',
            $_POST['full_name'] ?? '',
            $classId
        );
        if ($result['success']) {
            setFlash('message', 'Ученик создан.');
            header('Location: admin.php?tab=students');
            exit;
        }
        $error = implode(' ', $result['errors']);
    }
}

// Сбросить пароль ученика
if ($action === 'reset_password') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $newPassword = $_POST['new_password'] ?? '';
        if (resetStudentPassword($studentId, $newPassword)) {
            setFlash('message', 'Пароль ученика изменён.');
            header('Location: admin.php?tab=students');
            exit;
        }
        $error = 'Не удалось изменить пароль.';
    }
}

// Удалить ученика
if ($action === 'delete_student') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        if (deleteStudent((int) ($_POST['id'] ?? 0))) {
            setFlash('message', 'Ученик удалён.');
        } else {
            setFlash('error', 'Ученик не найден.');
        }
        header('Location: admin.php?tab=students');
        exit;
    }
}

// ========================
// Получение данных
// ========================

$classes = getAllClasses();
$students = getAllStudents();

// Файлы конкретного ученика (просмотр админом)
$studentFiles = [];
$studentInfo = null;
if (isset($_GET['student_id']) && $tab === 'files') {
    $studentId = (int) $_GET['student_id'];
    $studentInfo = getStudent($studentId);
    if ($studentInfo) {
        $studentFiles = getStudentFiles($studentId);
    }
}

$csrfToken = generateCsrfToken();

ob_start();
?>
<h1 class="mb-4">Админ-панель</h1>

<?php echo $view->partial('alerts', compact('message', 'error')); ?>

<!-- Табы -->
<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'students' ? 'active' : '' ?>" href="admin.php?tab=students">Ученики</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'classes' ? 'active' : '' ?>" href="admin.php?tab=classes">Классы</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'files' ? 'active' : '' ?>" href="admin.php?tab=files">Файлы учеников</a>
    </li>
</ul>

<!-- ====== Вкладка: Ученики ====== -->
<?php if ($tab === 'students'): ?>
    <div class="row">
        <!-- Форма создания -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Добавить ученика</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="create_student">

                        <div class="mb-3">
                            <label for="username" class="form-label">Логин</label>
                            <input type="text" class="form-control" id="username" name="username" required minlength="3">
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Пароль</label>
                            <input type="password" class="form-control" id="password" name="password" required minlength="6">
                        </div>
                        <div class="mb-3">
                            <label for="full_name" class="form-label">ФИО</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="class_id" class="form-label">Класс</label>
                            <select class="form-select" id="class_id" name="class_id">
                                <option value="">— Без класса —</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-success w-100">Создать</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Список учеников -->
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Ученики (<?= count($students) ?>)</h5>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($students)): ?>
                        <div class="text-center py-4 text-muted">Учеников пока нет.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>ФИО</th>
                                        <th>Логин</th>
                                        <th>Класс</th>
                                        <th class="text-end">Действия</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $s): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($s['full_name']) ?></td>
                                            <td><?= htmlspecialchars($s['username']) ?></td>
                                            <td><?= htmlspecialchars($s['class_name'] ?? '—') ?></td>
                                            <td class="text-end">
                                                <a href="admin.php?tab=files&student_id=<?= $s['id'] ?>" class="btn btn-sm btn-outline-primary">📁 Файлы</a>
                                                <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPass<?= $s['id'] ?>">🔑</button>
                                                <form method="POST" action="admin.php?tab=students" class="d-inline"
                                                      onsubmit="return confirm('Удалить ученика «<?= htmlspecialchars($s['full_name'], ENT_QUOTES | ENT_SUBSTITUTE) ?>»?')">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                    <input type="hidden" name="action" value="delete_student">
                                                    <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Модальные окна сброса пароля -->
    <?php foreach ($students as $s): ?>
        <div class="modal fade" id="resetPass<?= $s['id'] ?>" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="reset_password">
                        <input type="hidden" name="student_id" value="<?= $s['id'] ?>">
                        <div class="modal-header">
                            <h5 class="modal-title">Сменить пароль</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <p>Ученик: <strong><?= htmlspecialchars($s['full_name']) ?></strong></p>
                            <div class="mb-3">
                                <label class="form-label">Новый пароль</label>
                                <input type="password" class="form-control" name="new_password" required minlength="6" autocomplete="new-password" placeholder="Новый пароль ученика">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                            <button type="submit" class="btn btn-primary">Сохранить</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

<?php endif; ?>

<!-- ====== Вкладка: Классы ====== -->
<?php if ($tab === 'classes'): ?>
    <div class="row">
        <div class="col-md-4">
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Добавить класс</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <input type="hidden" name="action" value="create_class">

                        <div class="mb-3">
                            <label for="class_name" class="form-label">Название</label>
                            <input type="text" class="form-control" id="class_name" name="class_name" placeholder="7А" required>
                        </div>
                        <div class="mb-3">
                            <label for="teacher_name" class="form-label">Классный руководитель</label>
                            <input type="text" class="form-control" id="teacher_name" name="teacher_name">
                        </div>
                        <button type="submit" class="btn btn-success w-100">Создать</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card">
                <div class="card-header"><h5 class="mb-0">Классы (<?= count($classes) ?>)</h5></div>
                <div class="card-body p-0">
                    <?php if (empty($classes)): ?>
                        <div class="text-center py-4 text-muted">Классов пока нет.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Класс</th>
                                        <th>Классный руководитель</th>
                                        <th>Учеников</th>
                                        <th class="text-end">Действия</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($classes as $c): ?>
                                        <?php
                                        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE class_id = :id AND role = :role');
                                        $stmt->execute([':id' => $c['id'], ':role' => 'student']);
                                        $studentCount = $stmt->fetchColumn();
                                        ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
                                            <td><?= htmlspecialchars($c['teacher_name'] ?? '—') ?></td>
                                            <td><?= $studentCount ?></td>
                                            <td class="text-end">
                                                <form method="POST" action="admin.php?tab=classes"
                                                      onsubmit="return confirm('Удалить класс «<?= htmlspecialchars($c['name'], ENT_QUOTES | ENT_SUBSTITUTE) ?>»?')">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                    <input type="hidden" name="action" value="delete_class">
                                                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">🗑 Удалить</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ====== Вкладка: Файлы учеников ====== -->
<?php if ($tab === 'files'): ?>
    <?php if ($studentInfo): ?>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Файлы ученика</h5>
                <span>
                    <?= htmlspecialchars($studentInfo['full_name']) ?>
                    <?php if ($studentInfo['class_name']): ?>
                        (<?= htmlspecialchars($studentInfo['class_name']) ?>)
                    <?php endif; ?>
                </span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($studentFiles)): ?>
                    <div class="text-center py-4 text-muted">У этого ученика нет файлов.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Имя файла</th>
                                    <th>Размер</th>
                                    <th>Дата</th>
                                    <th class="text-end">Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($studentFiles as $file): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($file['original_name']) ?></td>
                                        <td><?= formatFileSize($file['file_size']) ?></td>
                                        <td><?= formatDateTime($file['created_at']) ?></td>
                                        <td class="text-end">
                                            <a href="download.php?id=<?= $file['id'] ?>" class="btn btn-sm btn-outline-primary">⬇ Скачать</a>
                                            <form method="POST" action="delete.php" class="d-inline"
                                                  onsubmit="return confirm('Удалить файл?')">
                                                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                <input type="hidden" name="id" value="<?= $file['id'] ?>">
                                                <input type="hidden" name="student_id" value="<?= $studentInfo['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">🗑 Удалить</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-body text-center py-5">
                <p class="text-muted">Выберите ученика из списка, чтобы просмотреть его файлы.</p>
                <a href="admin.php?tab=students" class="btn btn-primary">К списку учеников</a>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php
$content = ob_get_clean();

$view->setLayout('layout');
$view->render('admin', [
    'pageTitle'       => 'Админ-панель — File Collection',
    'content'         => $content,
    'isAuthenticated' => true,
    'user'            => $currentUser,
    'currentPage'     => 'admin',
]);
