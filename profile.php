<?php
/**
 * Профиль пользователя
 */

require_once __DIR__ . '/includes/functions.php';

require_once __DIR__ . '/includes/view.php';
$view = new View();

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$currentUser = getCurrentUser();
$errors = [];
$message = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Ошибка безопасности.';
    } else {
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!empty($newPassword)) {
            if ($newPassword !== $confirmPassword) {
                $errors[] = 'Пароли не совпадают.';
            } elseif (strlen($newPassword) < 6) {
                $errors[] = 'Минимум 6 символов.';
            } else {
                global $pdo;
                $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $stmt->execute([':hash' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $currentUser['id']]);
                $freshUser = fetchUserById((int) $currentUser['id']);
                if ($freshUser !== null) {
                    syncSessionUser($freshUser); // инвалидирует другие сессии, но не текущую
                }
                $message = 'Пароль изменён.';
            }
        }
    }
}

$csrfToken = generateCsrfToken();

ob_start();
?>
<h1 class="mb-4">Профиль</h1>

<?php echo $view->partial('alerts', compact('message', 'errors')); ?>

<div class="row">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Данные</h5></div>
            <div class="card-body">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Логин:</td>
                        <td><strong><?= htmlspecialchars($currentUser['username']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">ФИО:</td>
                        <td><?= htmlspecialchars($currentUser['full_name']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Роль:</td>
                        <td>
                            <?= $currentUser['role'] === 'admin' ? '👨‍🏫 Учитель' : '🎓 Ученик' ?>
                        </td>
                    </tr>
                    <?php if ($currentUser['role'] === 'student' && $currentUser['class_id']): ?>
                        <?php
                        $stmt = $pdo->prepare('SELECT name FROM classes WHERE id = :id');
                        $stmt->execute([':id' => $currentUser['class_id']]);
                        $className = $stmt->fetchColumn() ?: '—';
                        ?>
                        <tr>
                            <td class="text-muted">Класс:</td>
                            <td><?= htmlspecialchars($className) ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Сменить пароль</h5></div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                    <div class="mb-3">
                        <label class="form-label">Новый пароль</label>
                        <input type="password" class="form-control" name="new_password" minlength="6">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Подтвердите пароль</label>
                        <input type="password" class="form-control" name="confirm_password" minlength="6">
                    </div>

                    <button type="submit" class="btn btn-primary">Изменить пароль</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();

$view->setLayout('layout');
$view->render('profile', [
    'pageTitle'       => 'Профиль — File Collection',
    'content'         => $content,
    'isAuthenticated' => true,
    'user'            => $currentUser,
    'currentPage'     => 'profile',
]);
