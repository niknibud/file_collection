<div class="row">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Добавить класс</h5></div>
            <div class="card-body">
                <form method="POST" action="admin.php?tab=classes">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="create_class">

                    <div class="mb-3">
                        <label for="class_name" class="form-label">Название</label>
                        <input type="text" class="form-control" id="class_name" name="class_name" placeholder="7А"
                               required maxlength="20" value="<?= $e($old['class_name'] ?? '') ?>">
                    </div>
                    <div class="mb-3">
                        <label for="teacher_name" class="form-label">Классный руководитель</label>
                        <input type="text" class="form-control" id="teacher_name" name="teacher_name"
                               maxlength="100" value="<?= $e($old['teacher_name'] ?? '') ?>">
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
                <?php if ($classes === []): ?>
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
                                    <tr>
                                        <td><strong><?= $e($c['name']) ?></strong></td>
                                        <td><?= $e($c['teacher_name'] ?? '—') ?></td>
                                        <td><?= (int) $c['student_count'] ?></td>
                                        <td class="text-end">
                                            <form method="POST" action="admin.php?tab=classes" class="d-inline"
                                                  data-confirm="Удалить класс «<?= $e($c['name']) ?>»?">
                                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete_class">
                                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
