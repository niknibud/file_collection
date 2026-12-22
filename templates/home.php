<div class="text-center py-5">
    <h1 class="display-4 fw-bold mb-3">File Collection</h1>
    <p class="lead text-muted mb-4">Загрузка и хранение файлов учеников</p>

    <?php if (empty($isAuthenticated) || !is_array($user)): ?>
        <a href="login.php" class="btn btn-primary btn-lg">Войти в систему</a>
    <?php elseif ($user['role'] === 'admin'): ?>
        <a href="admin.php" class="btn btn-primary btn-lg">Админ-панель</a>
    <?php else: ?>
        <a href="dashboard.php" class="btn btn-primary btn-lg">Мои файлы</a>
    <?php endif; ?>

    <hr class="my-5">

    <div class="row g-4 mt-4">
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-body">
                    <div class="display-6 mb-3">📤</div>
                    <h5>Загрузка файлов</h5>
                    <p class="text-muted">Ученики загружают домашние задания и другие файлы</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-body">
                    <div class="display-6 mb-3">👨‍🏫</div>
                    <h5>Проверка работ</h5>
                    <p class="text-muted">Учитель видит все файлы, привязанные к ученикам и классам</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card h-100 text-center">
                <div class="card-body">
                    <div class="display-6 mb-3">🏫</div>
                    <h5>Классы</h5>
                    <p class="text-muted">Ученики сгруппированы по классам для удобного управления</p>
                </div>
            </div>
        </div>
    </div>
</div>
