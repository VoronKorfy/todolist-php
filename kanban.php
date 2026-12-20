<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/LookupRepository.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

Session::start();

$pdo = Database::getConnection();
$lookupRepo = new LookupRepository($pdo);
$taskRepo = new TaskRepository($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf()) {
        Session::setFlash('error', 'Invalid or expired form session.');
        header('Location: kanban.php');
        exit;
    }
    $idTask   = (int) ($_POST['idTask'] ?? 0);
    $idStatus = (int) ($_POST['idStatus'] ?? 0);
    if ($idTask > 0 && $idStatus > 0 && $taskRepo->updateStatus($idTask, $idStatus)) {
        Session::setFlash('success', 'Task moved to new column.');
    } else {
        Session::setFlash('error', 'Task status was not updated. Check that its dependencies are complete.');
    }
    header('Location: kanban.php');
    exit;
}

$statuses  = $lookupRepo->getAllStatuses();
$tasks     = $taskRepo->findAll(['sort' => 'priority_desc']);
$dueAlerts = $taskRepo->getDueNotifications(3);
$flash     = Session::getFlash();

$grouped = [];
foreach ($statuses as $st) {
    $grouped[$st->getIdStatus()] = [];
}
foreach ($tasks as $task) {
    $grouped[$task->getIdStatus()][] = $task;
}

renderHeader('Kanban Board', 'kanban.php', $dueAlerts);
?>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
            <h1>Kanban Workflow Board</h1>
            <input type="text" id="kanbanQuickFilter" placeholder="Quick filter cards..." style="max-width:260px;">
        </div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:1rem; align-items:start;">
            <?php foreach ($statuses as $st): ?>
                <?php $colTasks = $grouped[$st->getIdStatus()] ?? []; ?>
                <div class="card" style="margin:0; background:#f8fafc;">
                    <h3 style="margin-top:0; display:flex; justify-content:space-between;">
                        <span><?= e($st->getStatusName()) ?></span>
                        <span class="badge"><?= count($colTasks) ?></span>
                    </h3>

                    <?php if ($colTasks === []): ?>
                        <p class="muted small">No tasks in this stage.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:0.75rem;">
                            <?php foreach ($colTasks as $task): ?>
                                <div class="card js-kanban-card" style="margin:0; padding:0.85rem;">
                                    <div style="display:flex; justify-content:space-between; gap:0.5rem;">
                                        <strong><?= e($task->getTitleTask()) ?></strong>
                                        <span class="badge priority-<?= strtolower(e($task->getPriorityLevel())) ?>">
                                            <?= e($task->getPriorityLevel()) ?>
                                        </span>
                                    </div>
                                    <div class="muted small" style="margin-top:0.25rem;">
                                        <?= e($task->getCategoryName()) ?>
                                        <?php if ($task->getDueDate() !== null): ?>
                                            • <?= e($task->getDueDate()) ?>
                                        <?php endif; ?>
                                    </div>

                                    <div style="background:#e5e7eb; border-radius:999px; height:6px; overflow:hidden; margin:0.5rem 0;">
                                        <div style="background:#2563eb; height:100%; width:<?= $task->getProgress() ?>%;"></div>
                                    </div>
                                    <div class="muted small" style="margin-bottom:0.5rem;">Progress: <?= $task->getProgress() ?>%</div>

                                    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem;">
                                        <form method="post" action="kanban.php" style="flex:1;">
                                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                            <select name="idStatus" onchange="this.form.submit()" style="width:100%; font-size:0.85rem;">
                                                <?php foreach ($statuses as $opt): ?>
                                                    <option value="<?= $opt->getIdStatus() ?>" <?= $opt->getIdStatus() === $task->getIdStatus() ? 'selected' : '' ?>>
                                                        Move: <?= e($opt->getStatusName()) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                        <a href="edit.php?id=<?= $task->getIdTask() ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<script>
$(function () {
    $('#kanbanQuickFilter').on('keyup', function () {
        const q = $(this).val().toLowerCase();
        $('.js-kanban-card').each(function () {
            const text = $(this).text().toLowerCase();
            $(this).toggle(text.indexOf(q) !== -1);
        });
    });
});
</script>
<?php renderFooter(); ?>