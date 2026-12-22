<h1 class="mb-4">Профиль</h1>

<?= $this->partial('alerts', compact('message', 'errors')) ?>

<div class="row">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Данные</h5></div>
            <div class="card-body">
                <table class="table table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Логин:</td>
                        <td><strong><?= $e($user['username']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">ФИО:</td>
                        <td><?= $e($user['full_name']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Роль:</td>
                        <td><?= $user['role'] === 'admin' ? '👨‍🏫 Учитель' : '🎓 Ученик' ?></td>
                    </tr>
                    <?php if ($user['role'] === 'student' && !empty($user['class_id'])): ?>
                        <tr>
                            <td class="text-muted">Класс:</td>
                            <td><?= $e($user['class_name'] ?? '—') ?></td>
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
                <form method="POST" action="profile.php">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">

                    <div class="mb-3">
                        <label for="new_password" class="form-label">Новый пароль</label>
                        <input type="password" class="form-control" id="new_password" name="new_password"
                               minlength="<?= !empty($mustChangePassword) ? 8 : 6 ?>" required autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Подтвердите пароль</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               minlength="<?= !empty($mustChangePassword) ? 8 : 6 ?>" required autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary">Изменить пароль</button>
                </form>
            </div>
        </div>
    </div>
</div>
