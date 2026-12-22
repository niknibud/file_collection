<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'File Collection') ?></title>
    <link href="<?= BOOTSTRAP_CSS ?>" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        main {
            flex: 1;
        }
        footer {
            background: #343a40;
            color: #adb5bd;
        }
    </style>
</head>
<body>
    <!-- Навигация -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="index.php">📁 File Collection</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <?php if ($isAuthenticated): ?>
                        <?php if (!empty($mustChangePassword)): ?>
                            <li class="nav-item">
                                <a class="nav-link active" href="profile.php">Смена пароля</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="logout.php">Выход (<?= htmlspecialchars($user['full_name']) ?>)</a>
                            </li>
                        <?php else: ?>
                        <?php if ($user['role'] === 'admin'): ?>
                            <li class="nav-item">
                                <a class="nav-link <?= ($currentPage ?? '') === 'admin' ? 'active' : '' ?>" href="admin.php">Админ-панель</a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link <?= ($currentPage ?? '') === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">Мои файлы</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="profile.php">Профиль</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="logout.php">Выход (<?= htmlspecialchars($user['full_name']) ?>)</a>
                        </li>
                        <?php endif; ?>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link <?= ($currentPage ?? '') === 'login' ? 'active' : '' ?>" href="login.php">Вход</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Основной контент -->
    <main class="py-4">
        <div class="container">
            <?= $content ?>
        </div>
    </main>

    <!-- Футер -->
    <footer class="py-3 mt-auto">
        <div class="container text-center">
            <p class="mb-0">&copy; <?= date('Y') ?> File Collection. Все права защищены.</p>
        </div>
    </footer>

    <script src="<?= BOOTSTRAP_JS ?>"></script>
</body>
</html>
