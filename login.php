<?php
/**
 * Страница входа
 */

require_once __DIR__ . '/includes/functions.php';

if (isLoggedIn()) {
    $user = getCurrentUser();
    header('Location: ' . passwordChangeTarget($user));
    exit;
}

$errors = [];
$flash = getFlashMessages();
$message = $flash['message'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Ошибка безопасности.';
    } else {
        $result = loginUser($_POST['username'] ?? '', $_POST['password'] ?? '');
        if ($result['success']) {
            $user = getCurrentUser();
            if ($user['must_change_password']) {
                setFlash('message', 'Необходимо сменить временный пароль перед началом работы.');
            }
            header('Location: ' . passwordChangeTarget($user));
            exit;
        }
        $errors = $result['errors'];
    }
}

$csrfToken = generateCsrfToken();

require_once __DIR__ . '/includes/view.php';
$view = new View();

ob_start();
?>
<div class="row justify-content-center">
    <div class="col-md-4">
        <div class="card shadow">
            <div class="card-body p-4">
                <h2 class="text-center mb-4">Вход в систему</h2>

                <?php echo $view->partial('alerts', compact('message', 'errors')); ?>

                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

                    <div class="mb-3">
                        <label for="username" class="form-label">Имя пользователя</label>
                        <input type="text" class="form-control" id="username" name="username" required autofocus>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Пароль</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Войти</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$content = ob_get_clean();

$view->setLayout('layout');
$view->render('login', [
    'pageTitle' => 'Вход — File Collection',
    'content'   => $content,
    'isAuthenticated' => false,
    'user'      => null,
    'currentPage' => 'login',
]);
