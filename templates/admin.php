<h1 class="mb-4">Админ-панель</h1>

<?php $old = $old ?? []; ?>

<?= $this->partial('alerts', compact('message', 'error', 'errors')) ?>

<ul class="nav nav-tabs mb-4">
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'students' ? 'active' : '' ?>" href="admin.php?tab=students">Ученики</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'classes' ? 'active' : '' ?>" href="admin.php?tab=classes">Классы</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'files' ? 'active' : '' ?>" href="admin.php?tab=files">Файлы учеников</a>
    </li>
</ul>

<?php require __DIR__ . '/admin/' . $tab . '.php'; ?>
