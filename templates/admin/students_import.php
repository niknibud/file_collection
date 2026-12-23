<?php
/** @var list<array<string, mixed>> $classes */
$importPreview = $importPreview ?? null;
$importReport = $importReport ?? null;
$old = $old ?? [];
$importRows = is_array($importPreview['rows'] ?? null) ? $importPreview['rows'] : [];
$importValidCount = 0;
foreach ($importRows as $importRow) {
    if (is_array($importRow) && ($importRow['errors'] ?? []) === []) {
        $importValidCount++;
    }
}
$importInvalidCount = count($importRows) - $importValidCount;
?>

<?php if (is_array($importReport)): ?>
    <?php
    $reportImported = is_array($importReport['imported'] ?? null) ? $importReport['imported'] : [];
    $reportSkipped = is_array($importReport['skipped'] ?? null) ? $importReport['skipped'] : [];
    ?>
    <div class="card mb-4 border-success">
        <div class="card-header bg-success-subtle">
            <h5 class="mb-0">Результат импорта</h5>
        </div>
        <div class="card-body">
            <p class="mb-3">
                Файл <strong><?= $e($importReport['file_name'] ?? '') ?></strong>
                → класс <strong><?= $e($importReport['class_name'] ?? '') ?></strong>.
                Добавлено: <strong><?= count($reportImported) ?></strong>,
                пропущено: <strong><?= count($reportSkipped) ?></strong>.
            </p>
            <?php if ($reportSkipped !== []): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Строка</th>
                                <th>Логин</th>
                                <th>ФИО</th>
                                <th>Причина</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportSkipped as $skipped): ?>
                                <?php if (!is_array($skipped)) { continue; } ?>
                                <?php $skippedErrors = is_array($skipped['errors'] ?? null) ? $skipped['errors'] : []; ?>
                                <tr>
                                    <td><?= (int) ($skipped['row'] ?? 0) ?></td>
                                    <td><?= $e($skipped['username'] ?? '') ?></td>
                                    <td><?= $e($skipped['full_name'] ?? '') ?></td>
                                    <td>
                                        <ul class="mb-0 ps-3">
                                            <?php foreach ($skippedErrors as $skippedError): ?>
                                                <li><?= $e($skippedError) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-success">Все строки импортированы без ошибок.</div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if (is_array($importPreview)): ?>
    <div class="card mb-4 border-primary">
        <div class="card-header bg-primary-subtle d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Предпросмотр импорта</h5>
            <span class="text-muted small">
                Файл <?= $e($importPreview['file_name'] ?? '') ?>
                → класс <?= $e($importPreview['class_name'] ?? '') ?>
            </span>
        </div>
        <div class="card-body">
            <div class="alert alert-<?= $importValidCount > 0 ? 'info' : 'warning' ?>">
                Всего строк: <strong><?= count($importRows) ?></strong>.
                Готово к импорту: <strong><?= $importValidCount ?></strong>.
                С ошибками: <strong><?= $importInvalidCount ?></strong>.
                <?php if ($importValidCount === 0): ?>
                    Исправьте файл и загрузите его заново.
                <?php elseif ($importInvalidCount > 0): ?>
                    Строки с ошибками будут пропущены.
                <?php endif; ?>
            </div>

            <?php if ($importRows !== []): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Строка</th>
                                <th>Логин</th>
                                <th>ФИО</th>
                                <th>Статус</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($importRows as $row): ?>
                                <?php if (!is_array($row)) { continue; } ?>
                                <?php $rowErrors = is_array($row['errors'] ?? null) ? $row['errors'] : []; ?>
                                <tr class="<?= $rowErrors === [] ? '' : 'table-warning' ?>">
                                    <td><?= (int) ($row['row'] ?? 0) ?></td>
                                    <td><?= $e($row['username'] ?? '') ?></td>
                                    <td><?= $e($row['full_name'] ?? '') ?></td>
                                    <td>
                                        <?php if ($rowErrors === []): ?>
                                            <span class="badge text-bg-success">Готов</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-danger">Пропуск</span>
                                            <ul class="mb-0 ps-3 mt-1">
                                                <?php foreach ($rowErrors as $rowError): ?>
                                                    <li><?= $e($rowError) ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="admin.php?tab=students">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="import_confirm">
                    <input type="hidden" name="import_token" value="<?= $e($importPreview['token'] ?? '') ?>">
                    <button type="submit" class="btn btn-primary" <?= $importValidCount === 0 ? 'disabled' : '' ?>>
                        Импортировать (<?= $importValidCount ?>)
                    </button>
                </form>
                <form method="POST" action="admin.php?tab=students">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="import_cancel">
                    <button type="submit" class="btn btn-outline-secondary">Отмена</button>
                </form>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Импорт учеников из файла</h5></div>
        <div class="card-body">
            <?php if ($classes === []): ?>
                <div class="alert alert-info mb-0">
                    Чтобы импортировать учеников, сначала <a href="admin.php?tab=classes">создайте класс</a>.
                </div>
            <?php else: ?>
                <form method="POST" action="admin.php?tab=students" enctype="multipart/form-data" class="row g-3 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="import_preview">

                    <div class="col-md-4">
                        <label for="import_class_id" class="form-label">Класс</label>
                        <select class="form-select" id="import_class_id" name="import_class_id" required>
                            <option value="">— Выберите класс —</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= ($old['import_class_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                                    <?= $e($c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="import_file" class="form-label">Файл CSV или XLSX</label>
                        <input type="file" class="form-control" id="import_file" name="import_file"
                               accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-outline-primary w-100">Проверить файл</button>
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            Первая строка — заголовок с колонками «Логин», «ФИО», «Пароль» (порядок любой, пароль обязателен).
                            Файл до <?= (int) ($importMaxMb ?? 2) ?> МБ, не более <?= (int) ($importMaxRows ?? 1000) ?> строк.
                            Сначала откроется предпросмотр, импорт — после подтверждения.
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
