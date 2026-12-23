<h1 class="mb-4">Мои файлы</h1>

<?= $this->partial('alerts', compact('message', 'error', 'errors')) ?>

<!-- Информация об ученике -->
<div class="card mb-4">
    <div class="card-body">
        <div class="row">
            <div class="col-md-4">
                <strong>Ученик:</strong> <?= $e($user['full_name']) ?>
            </div>
            <?php if (!empty($user['class_id'])): ?>
                <div class="col-md-4">
                    <strong>Класс:</strong> <?= $e($user['class_name'] ?? '—') ?>
                </div>
            <?php endif; ?>
            <div class="col-md-4 text-end">
                <strong>Файлов:</strong> <?= (int) ($stats['file_count'] ?? 0) ?> &nbsp;
                <strong>Размер:</strong> <?= $e($formatSize($stats['total_size'] ?? 0)) ?>
            </div>
        </div>
    </div>
</div>

<!-- Форма загрузки -->
<div class="card mb-4">
    <div class="card-header">
        <h5 class="mb-0">Загрузить файлы</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="dashboard.php" enctype="multipart/form-data" data-upload>
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <div class="row align-items-end">
                <div class="col-md-8">
                    <input type="file" name="files[]" class="form-control" required multiple
                           accept="<?= $e($acceptExtensions ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">Загрузить</button>
                </div>
            </div>
            <div class="progress mt-3 d-none" id="uploadProgress" role="progressbar" aria-label="Прогресс загрузки">
                <div class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%">0%</div>
            </div>
            <div class="form-text mt-2">
                Можно выбрать несколько файлов. Максимум: <?= (int) $maxFileSize ?> МБ на файл.
            </div>
        </form>
    </div>
</div>

<!-- Список файлов -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">Загруженные файлы (<?= (int) ($pagination->total ?? count($files)) ?>)</h5>
        <form method="GET" action="dashboard.php" class="d-flex" role="search">
            <input type="search" name="q" value="<?= $e($search ?? '') ?>"
                   class="form-control form-control-sm me-2" placeholder="Имя файла">
            <button class="btn btn-sm btn-outline-secondary" type="submit">Найти</button>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if ($files === []): ?>
            <div class="text-center py-5">
                <div class="display-1">📂</div>
                <p class="text-muted mt-3">
                    <?= ($search ?? '') !== '' ? 'Ничего не найдено.' : 'Файлов пока нет.' ?>
                </p>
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
                                <td><?= $e($file['original_name']) ?></td>
                                <td><?= $e($formatSize($file['file_size'])) ?></td>
                                <td><?= $e($formatDate($file['created_at'])) ?></td>
                                <td class="text-end">
                                    <a href="download.php?id=<?= (int) $file['id'] ?>" class="btn btn-sm btn-outline-primary">⬇ Скачать</a>
                                    <form method="POST" action="delete.php" class="d-inline" data-confirm="Удалить файл?">
                                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $file['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">🗑 Удалить</button>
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
