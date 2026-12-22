<?php if (!empty($studentInfo)): ?>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Файлы ученика</h5>
            <span>
                <?= $e($studentInfo['full_name']) ?>
                <?php if (!empty($studentInfo['class_name'])): ?>
                    (<?= $e($studentInfo['class_name']) ?>)
                <?php endif; ?>
            </span>
        </div>
        <div class="card-body p-0">
            <?php if ($studentFiles === []): ?>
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
                                    <td><?= $e($file['original_name']) ?></td>
                                    <td><?= $e($formatSize($file['file_size'])) ?></td>
                                    <td><?= $e($formatDate($file['created_at'])) ?></td>
                                    <td class="text-end">
                                        <a href="download.php?id=<?= (int) $file['id'] ?>" class="btn btn-sm btn-outline-primary">⬇ Скачать</a>
                                        <form method="POST" action="delete.php" class="d-inline" data-confirm="Удалить файл?">
                                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $file['id'] ?>">
                                            <input type="hidden" name="student_id" value="<?= (int) $studentInfo['id'] ?>">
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
