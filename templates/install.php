<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow">
            <div class="card-body p-4">
                <h2 class="text-center mb-3">Первичная установка</h2>
                <p class="text-muted text-center">Создайте первую учётную запись учителя. Повторный доступ к этой странице будет закрыт.</p>

                <?= $this->partial('alerts', compact('message', 'errors')) ?>

                <form method="POST" action="install.php">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">

                    <div class="mb-3">
                        <label for="setup_token" class="form-label">Токен установки (из конфига)</label>
                        <input type="password" class="form-control" id="setup_token" name="setup_token" required autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label for="username" class="form-label">Логин учителя</label>
                        <input type="text" class="form-control" id="username" name="username" required minlength="3">
                    </div>
                    <div class="mb-3">
                        <label for="full_name" class="form-label">ФИО</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" value="Администратор" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Пароль (минимум 8 символов)</label>
                        <input type="password" class="form-control" id="password" name="password" required minlength="8" autocomplete="new-password">
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Подтвердите пароль</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Создать администратора</button>
                </form>
            </div>
        </div>
    </div>
</div>
