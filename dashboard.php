<?php
/**
 * Личный кабинет ученика
 */

require_once __DIR__ . '/includes/functions.php';
enforcePasswordChange();

require_once __DIR__ . '/includes/view.php';
$view = new View();

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$currentUser = getCurrentUser();

// Только ученик может быть на этой странице
if ($currentUser['role'] !== 'student') {
    header('Location: admin.php');
    exit;
}

$flash = getFlashMessages();
$message = $flash['message'];
$error = $flash['error'];

// Загрузка файла
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ошибка безопасности.';
    } else {
        $result = uploadFile($currentUser['id'], $_FILES['file']);
        if ($result['success']) {
            setFlash('message', 'Файл загружен!');
            header('Location: dashboard.php');
            exit;
        }
        $error = implode(' ', $result['errors']);
    }
}

$files = getUserFiles($currentUser['id']);
$stats = getUserStats($currentUser['id']);
$csrfToken = generateCsrfToken();

ob_start();
?>
<h1 class="mb-4">Мои файлы</h1>

<?php echo $view->partial('alerts', compact('message', 'error')); ?>

<!-- Информация о ученике -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row">
            <div class="col-md-4">
                <strong>Ученик:</strong> <?= htmlspecialchars($currentUser['full_name']) ?>
            </div>
            <?php if ($currentUser['class_id']): ?>
                <?php
                global $pdo;
                $stmt = $pdo->prepare('SELECT name FROM classes WHERE id = :id');
                $stmt->execute([':id' => $currentUser['class_id']]);
                $className = $stmt->fetchColumn() ?: '—';
                ?>
                <div class="col-md-4">
                    <strong>Класс:</strong> <?= htmlspecialchars($className) ?>
                </div>
            <?php endif; ?>
            <div class="col-md-4 text-end">
                <strong>Файлов:</strong> <?= $stats['file_count'] ?? 0 ?> &nbsp;
                <strong>Размер:</strong> <?= formatFileSize($stats['total_size'] ?? 0) ?>
            </div>
        </div>
    </div>
</div>

<!-- Форма загрузки -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">Загрузить файл</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="dashboard.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
            <div class="row align-items-end">
                <div class="col-md-8">
                    <input type="file" name="file" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">Загрузить</button>
                </div>
            </div>
            <div class="form-text mt-2">Максимум: <?= round(MAX_FILE_SIZE / 1024 / 1024) ?> МБ</div>
        </form>
    </div>
</div>

<!-- Список файлов -->
<div class="card">
    <div class="card-header">
        <h5 class="mb-0">Загруженные файлы (<?= count($files) ?>)</h5>
    </div>
    <div class="card-body p-0">
        <?php if (empty($files)): ?>
            <div class="text-center py-5">
                <div class="display-1">📂</div>
                <p class="text-muted mt-3">Файлов пока нет.</p>
            </div>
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
                        <?php foreach ($files as $file): ?>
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
<?php
$content = ob_get_clean();

$view->setLayout('layout');
$view->render('dashboard', [
    'pageTitle'       => 'Мои файлы — File Collection',
    'content'         => $content,
    'isAuthenticated' => true,
    'user'            => $currentUser,
    'currentPage'     => 'dashboard',
]);
