<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/LookupRepository.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

Session::start();
$search = trim((string) ($_GET['search'] ?? ''));
$difficulty = in_array(($_GET['difficulty'] ?? ''), ['Easy', 'Medium', 'Hard'], true)
    ? (string) $_GET['difficulty']
    : '';
$kanbanFilters = array_filter(['search' => $search, 'difficulty' => $difficulty], static fn(string $value): bool => $value !== '');
$searchQuery = $kanbanFilters !== [] ? '?' . http_build_query($kanbanFilters) : '';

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
    header('Location: kanban.php' . $searchQuery);
    exit;
}

$statuses  = $lookupRepo->getAllStatuses();
$tasks     = $taskRepo->findAll(['sort' => 'priority_desc', 'search' => $search, 'difficulty' => $difficulty]);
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
<main class="container kanban-page">
    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="section-header">
            <h1>Kanban Workflow Board</h1>
        </div>

        <form method="get" action="kanban.php" class="filter-bar kanban-filter" aria-label="Filter Kanban tasks">
            <div>
                <label for="kanbanSearch">Search tasks</label>
                <input type="search" id="kanbanSearch" name="search"
                       value="<?= e($search) ?>" placeholder="Search task titles or notes...">
            </div>
            <div>
                <label for="kanbanDifficulty">Difficulty</label>
                <select id="kanbanDifficulty" name="difficulty">
                    <option value="">All difficulties</option>
                    <?php foreach (['Easy', 'Medium', 'Hard'] as $level): ?>
                        <option value="<?= e($level) ?>" <?= $difficulty === $level ? 'selected' : '' ?>><?= e($level) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <?php if ($search !== ''): ?>
                <a href="kanban.php" class="btn btn-secondary">Clear</a>
            <?php endif; ?>
        </form>

        <div class="kanban-board">
            <?php foreach ($statuses as $st): ?>
                <?php $colTasks = $grouped[$st->getIdStatus()] ?? []; ?>
                <div class="kanban-column">
                    <h3 class="kanban-column-heading">
                        <span><?= e($st->getStatusName()) ?></span>
                        <span class="badge"><?= count($colTasks) ?></span>
                    </h3>

                    <?php if ($colTasks === []): ?>
                        <p class="muted small">No tasks in this stage.</p>
                    <?php else: ?>
                        <div class="kanban-task-list">
                            <?php foreach ($colTasks as $task): ?>
                                <div class="card kanban-card">
                                    <div class="kanban-task-title">
                                        <strong><?= e($task->getTitleTask()) ?></strong>
                                        <span class="badge priority-<?= strtolower(e($task->getPriorityLevel())) ?>">
                                            <?= e($task->getPriorityLevel()) ?>
                                        </span>
                                        <span class="badge difficulty-<?= strtolower(e($task->getDifficulty())) ?>"><?= e($task->getDifficulty()) ?></span>
                                    </div>
                                    <div class="muted small kanban-task-meta">
                                        <span class="color-label" style="--label-color:<?= e(safeColor($task->getCategoryColor())) ?>"><?= e($task->getCategoryName()) ?></span>
                                        <?php if ($task->getDueDate() !== null): ?>
                                            • <?= e($task->getDueDate()) ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="kanban-progress">
                                        <div class="kanban-progress-value" style="width:<?= $task->getProgress() ?>%;"></div>
                                    </div>
                                    <div class="muted small" style="margin-bottom:0.5rem;">Progress: <?= $task->getProgress() ?>%</div>

                                    <div class="kanban-task-controls">
                                        <form method="post" action="kanban.php<?= e($searchQuery) ?>" style="flex:1;">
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
<?php renderFooter(); ?>