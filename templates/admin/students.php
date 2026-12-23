<?php require __DIR__ . '/students_import.php'; ?>

<div class="row">
    <!-- Форма создания -->
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Добавить ученика</h5></div>
            <div class="card-body">
                <form method="POST" action="admin.php?tab=students">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="create_student">

                    <div class="mb-3">
                        <label for="username" class="form-label">Логин</label>
                        <input type="text" class="form-control" id="username" name="username"
                               required minlength="3" maxlength="50" pattern="[A-Za-z0-9_.\-]+"
                               title="3–50 символов: латинские буквы, цифры, «_», «.» и «-»"
                               value="<?= $e($old['username'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Пароль</label>
                        <input type="password" class="form-control" id="password" name="password" required minlength="6" autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                        <label for="full_name" class="form-label">ФИО</label>
                        <input type="text" class="form-control" id="full_name" name="full_name"
                               required maxlength="100" value="<?= $e($old['full_name'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="class_id" class="form-label">Класс</label>
                        <select class="form-select" id="class_id" name="class_id">
                            <option value="">— Без класса —</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= ($old['class_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= $e($c['name']) ?></option>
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
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0">Ученики (<?= (int) ($pagination->total ?? count($students)) ?>)</h5>
                <form method="GET" action="admin.php" class="d-flex" role="search">
                    <input type="hidden" name="tab" value="students">
                    <input type="search" name="q" value="<?= $e($search ?? '') ?>"
                           class="form-control form-control-sm me-2" placeholder="Логин, ФИО или класс">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Найти</button>
                </form>
            </div>
            <div class="card-body p-0">
                <?php if ($students === []): ?>
                    <div class="text-center py-4 text-muted">
                        <?= ($search ?? '') !== '' ? 'Ничего не найдено.' : 'Учеников пока нет.' ?>
                    </div>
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
                                        <td><?= $e($s['full_name']) ?></td>
                                        <td><?= $e($s['username']) ?></td>
                                        <td><?= $e($s['class_name'] ?? '—') ?></td>
                                        <td class="text-end">
                                            <a href="admin.php?tab=files&student_id=<?= (int) $s['id'] ?>" class="btn btn-sm btn-outline-primary">📁 Файлы</a>
                                            <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPass<?= (int) $s['id'] ?>">🔑</button>
                                            <form method="POST" action="admin.php?tab=students" class="d-inline"
                                                  data-confirm="Удалить ученика «<?= $e($s['full_name']) ?>»?">
                                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete_student">
                                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                    </table>
                    </div>
                <?php endif; ?>
                <?= $this->partial('pagination', ['pagination' => $pagination ?? null, 'paginationBase' => $paginationBase ?? '']) ?>
            </div>
        </div>
    </div>
</div>

<!-- Модальные окна сброса пароля -->
<?php foreach ($students as $s): ?>
    <div class="modal fade" id="resetPass<?= (int) $s['id'] ?>" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="admin.php?tab=students">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="student_id" value="<?= (int) $s['id'] ?>">
                    <div class="modal-header">
                        <h5 class="modal-title">Сменить пароль</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Ученик: <strong><?= $e($s['full_name']) ?></strong></p>
                        <div class="mb-3">
                            <label class="form-label">Новый пароль</label>
                            <input type="password" class="form-control" name="new_password" required minlength="6"
                                   autocomplete="new-password" placeholder="Новый пароль ученика">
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
