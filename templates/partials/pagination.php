<?php
/**
 * Постраничная навигация.
 *
 * @var \App\Util\Paginator $pagination
 * @var string $paginationBase базовый URL с уже добавленными параметрами, оканчивается на «?» или «&»
 */
if (!isset($pagination) || $pagination->pages <= 1) {
    return;
}
$link = static fn (int $p): string => $paginationBase . 'page=' . $p;
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 px-3 py-2 border-top">
    <span class="text-muted small">
        Страница <?= $pagination->page ?> из <?= $pagination->pages ?> · всего: <?= $pagination->total ?>
    </span>
    <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= $pagination->hasPrev() ? '' : 'disabled' ?>">
            <a class="page-link" href="<?= $e($link(max(1, $pagination->page - 1))) ?>" aria-label="Предыдущая">«</a>
        </li>
        <?php foreach ($pagination->window() as $p): ?>
            <li class="page-item <?= $p === $pagination->page ? 'active' : '' ?>">
                <a class="page-link" href="<?= $e($link($p)) ?>"><?= $p ?></a>
            </li>
        <?php endforeach; ?>
        <li class="page-item <?= $pagination->hasNext() ? '' : 'disabled' ?>">
            <a class="page-link" href="<?= $e($link(min($pagination->pages, $pagination->page + 1))) ?>" aria-label="Следующая">»</a>
        </li>
    </ul>
</div>
