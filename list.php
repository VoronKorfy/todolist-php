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
        header('Location: list.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    $idTask = (int) ($_POST['idTask'] ?? 0);
    $redirect = 'list.php';

    if ($idTask > 0) {
        if ($action === 'update_status') {
            $idStatus = (int) ($_POST['idStatus'] ?? 0);
            if ($idStatus > 0 && $taskRepo->updateStatus($idTask, $idStatus)) {
                Session::setFlash('success', 'Task status updated.');
            } else {
                Session::setFlash('error', 'Task status was not updated. Check that its dependencies are complete.');
            }
        } elseif ($action === 'archive') {
            if ($taskRepo->archive($idTask)) {
                Session::setFlash('success', 'Task moved to archive.');
            }
        } elseif ($action === 'restore') {
            if ($taskRepo->restore($idTask)) {
                Session::setFlash('success', 'Task restored to active list.');
                $redirect = 'list.php?view=active';
            }
        } elseif ($action === 'delete') {
            if ($taskRepo->delete($idTask)) {
                Session::setFlash('success', 'Task moved to Trash.');
            }
        } elseif ($action === 'restore_deleted') {
            if ($taskRepo->restoreDeleted($idTask)) {
                Session::setFlash('success', 'Task restored from Trash.');
                $redirect = 'list.php?view=active';
            }
        } elseif ($action === 'permanent_delete') {
            if ($taskRepo->permanentlyDeleteTask($idTask)) {
                Session::setFlash('success', 'Task permanently deleted.');
            }
        }
    }

    header('Location: ' . $redirect);
    exit;
}

if (isset($_GET['reset'])) {
    Session::clearFilters();
    header('Location: list.php');
    exit;
}

if ($_GET !== []) {
    Session::saveFilters($_GET);
    $activeFilters = $_GET;
} else {
    $activeFilters = Session::getFilters();
}

$requestedView = (string) ($activeFilters['view'] ?? 'active');
$view = in_array($requestedView, ['active', 'archived', 'trash'], true)
    ? $requestedView
    : 'active';
$statusId    = !empty($activeFilters['status']) ? (int) $activeFilters['status'] : null;
$priorityId  = !empty($activeFilters['priority']) ? (int) $activeFilters['priority'] : null;
$categoryId  = !empty($activeFilters['category']) ? (int) $activeFilters['category'] : null;
$tagId       = !empty($activeFilters['tag']) ? (int) $activeFilters['tag'] : null;
$difficulty  = in_array(($activeFilters['difficulty'] ?? ''), ['Easy', 'Medium', 'Hard'], true)
    ? (string) $activeFilters['difficulty']
    : '';
$search      = trim((string) ($activeFilters['search'] ?? ''));
$noDeadline  = !empty($activeFilters['no_deadline']);
$sort        = (string) ($activeFilters['sort'] ?? 'priority_desc');
$overdue     = !empty($activeFilters['overdue']);
$page        = max(1, (int) ($activeFilters['page'] ?? 1));
$pageSize    = 15;

$taskFilters = [
    'status'        => $statusId,
    'priority'      => $priorityId,
    'category'      => $categoryId,
    'tag'           => $tagId,
    'difficulty'    => $difficulty,
    'search'        => $search !== '' ? $search : null,
    'no_deadline'   => $noDeadline,
    'archived_only' => $view === 'archived',
    'view'          => $view,
    'sort'          => $sort,
    'overdue'       => $overdue,
];
$totalTasks = $taskRepo->countAll($taskFilters);
$totalPages = max(1, (int) ceil($totalTasks / $pageSize));
$page = min($page, $totalPages);
$tasks = $taskRepo->findAll($taskFilters + ['limit' => $pageSize, 'offset' => ($page - 1) * $pageSize]);

$categories = $lookupRepo->getAllCategories();
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$tags       = $lookupRepo->getAllTags();
$dueAlerts  = $taskRepo->getDueNotifications(3);
$flash      = Session::getFlash();

$exportQuery = http_build_query([
    'view'        => $view,
    'status'      => $statusId,
    'priority'    => $priorityId,
    'category'    => $categoryId,
    'tag'         => $tagId,
    'difficulty'  => $difficulty,
    'search'      => $search,
    'no_deadline' => $noDeadline ? '1' : '',
    'sort'        => $sort,
    'overdue'     => $overdue ? '1' : '',
]);

$listNav = match ($view) {
    'active' => 'list.php?view=active',
    'archived' => 'list.php?view=archived',
    default => 'list.php?view=trash',
};
renderHeader('Task List', $listNav, $dueAlerts);
?>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Task list pages">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <?php $query = $activeFilters; $query['page'] = $p; ?>
                <a class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-secondary' ?>" href="list.php?<?= e(http_build_query($query)) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>

    <section class="card">
        <div class="section-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
            <div>
                <h1><?= $view === 'archived' ? 'Archived Tasks' : ($view === 'trash' ? 'Trash' : 'Active Tasks') ?> (<?= $totalTasks ?>)</h1>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <a href="list.php?view=active" class="btn <?= $view === 'active' ? 'btn-primary' : 'btn-secondary' ?>">Active</a>
                <a href="list.php?view=archived" class="btn <?= $view === 'archived' ? 'btn-primary' : 'btn-secondary' ?>">Archive</a>
                <a href="list.php?view=trash" class="btn <?= $view === 'trash' ? 'btn-primary' : 'btn-secondary' ?>">Trash</a>
                <a href="export_ics.php" class="btn btn-secondary">Export Calendar</a>
                <a href="export_csv.php?<?= e($exportQuery) ?>" class="btn btn-secondary">Export CSV</a>
                <button type="button" onclick="window.print()" class="btn btn-secondary">Print</button>
            </div>
        </div>

        <form method="get" action="list.php" class="filter-bar">
            <input type="hidden" name="view" value="<?= e($view) ?>">

            <input type="text" name="search" aria-label="Search task titles or notes" placeholder="Search title or notes..." value="<?= e($search) ?>">

            <select name="category" aria-label="Filter by category">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat->getIdCategory() ?>" <?= $categoryId === $cat->getIdCategory() ? 'selected' : '' ?>>
                        <?= e($cat->getCategoryName()) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="priority" aria-label="Filter by priority">
                <option value="">All Priorities</option>
                <?php foreach ($priorities as $prio): ?>
                    <option value="<?= $prio->getIdPriority() ?>" <?= $priorityId === $prio->getIdPriority() ? 'selected' : '' ?>>
                        <?= e($prio->getPriorityLevel()) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="difficulty" aria-label="Filter by difficulty">
                <option value="">All Difficulties</option>
                <?php foreach (['Easy', 'Medium', 'Hard'] as $level): ?>
                    <option value="<?= e($level) ?>" <?= $difficulty === $level ? 'selected' : '' ?>><?= e($level) ?></option>
                <?php endforeach; ?>
            </select>

            <select name="status" aria-label="Filter by status">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= $st->getIdStatus() ?>" <?= $statusId === $st->getIdStatus() ? 'selected' : '' ?>>
                        <?= e($st->getStatusName()) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="tag" aria-label="Filter by tag">
                <option value="">All Tags</option>
                <?php foreach ($tags as $tag): ?>
                    <option value="<?= $tag->getIdTag() ?>" <?= $tagId === $tag->getIdTag() ? 'selected' : '' ?>>
                        #<?= e($tag->getTagName()) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="sort" aria-label="Sort tasks">
                <option value="priority_desc" <?= $sort === 'priority_desc' ? 'selected' : '' ?>>Sort: Highest Priority</option>
                <option value="due_asc" <?= $sort === 'due_asc' ? 'selected' : '' ?>>Sort: Earliest Deadline</option>
                <option value="due_desc" <?= $sort === 'due_desc' ? 'selected' : '' ?>>Sort: Latest Deadline</option>
                <option value="progress_desc" <?= $sort === 'progress_desc' ? 'selected' : '' ?>>Sort: Highest Progress</option>
                <option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>Sort: Recently Added</option>
                <option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>Sort: Title A–Z</option>
            </select>

            <label class="checkbox-pill">
                <input type="checkbox" name="no_deadline" value="1" <?= $noDeadline ? 'checked' : '' ?>>
                <span>No deadline only</span>
            </label>
            <label class="checkbox-pill">
                <input type="checkbox" name="overdue" value="1" <?= $overdue ? 'checked' : '' ?>>
                <span>Overdue only</span>
            </label>

            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="list.php?reset=1" class="btn btn-secondary">Reset</a>
        </form>

        <?php if ($tasks === []): ?>
            <p class="muted" style="margin-top:1rem;">No tasks match the selected filters.</p>
        <?php else: ?>
            <div class="table-responsive" style="margin-top:1rem;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Task</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Difficulty</th>
                            <th>Progress</th>
                            <th>Status (Quick Update)</th>
                            <th>Due Date</th>
                            <th>Tags</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks as $task): ?>
                            <tr class="<?= $task->isOverdue() ? 'row-overdue' : '' ?>">
                                <td>
                                    <strong><?= e($task->getTitleTask()) ?></strong>
                                    <?php if ($task->getDescription() !== null): ?>
                                        <div class="muted small"><?= e($task->getDescription()) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="color-label" style="--label-color:<?= e(safeColor($task->getCategoryColor())) ?>"><?= e($task->getCategoryName()) ?></span></td>
                                <td>
                                    <span class="badge priority-<?= strtolower(e($task->getPriorityLevel())) ?>">
                                        <?= e($task->getPriorityLevel()) ?>
                                    </span>
                                </td>
                                <td><span class="badge difficulty-<?= strtolower(e($task->getDifficulty())) ?>"><?= e($task->getDifficulty()) ?></span></td>
                                <td style="min-width:110px;">
                                    <div class="task-progress">
                                        <div class="task-progress-value" style="width:<?= $task->getProgress() ?>%;"></div>
                                    </div>
                                    <span class="muted small"><?= $task->getProgress() ?>%</span>
                                </td>
                                <td>
                                    <form method="post" action="list.php" class="inline-form">
                                        <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                        <select name="idStatus" onchange="this.form.submit()" aria-label="Status">
                                            <?php foreach ($statuses as $st): ?>
                                                <option value="<?= $st->getIdStatus() ?>" <?= $st->getIdStatus() === $task->getIdStatus() ? 'selected' : '' ?>>
                                                    <?= e($st->getStatusName()) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td>
                                    <?php if ($task->getDueDate() !== null): ?>
                                        <div><?= e($task->getDueDate()) ?></div>
                                        <small class="muted">(<?= e(relativeDueDate($task->getDueDate())) ?>)</small>
                                        <?php if ($task->isOverdue()): ?>
                                            <span class="badge badge-danger">Overdue</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="muted">No deadline</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($task->getTags() === []): ?>
                                        <span class="muted">—</span>
                                    <?php else: ?>
                                        <?php foreach ($task->getTags() as $tag): ?>
                                            <span class="tag-chip" style="--label-color:<?= e(safeColor($tag->getColor())) ?>">#<?= e($tag->getTagName()) ?></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="actions-cell" style="white-space:nowrap;">
                                    <?php if ($view === 'trash'): ?>
                                        <form method="post" action="list.php" style="display:inline;">
                                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                            <input type="hidden" name="action" value="restore_deleted">
                                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                            <button type="submit" class="btn btn-sm btn-primary">Restore</button>
                                        </form>
                                        <form method="post" action="list.php" style="display:inline;" onsubmit="return confirm('Permanently delete this task?');">
                                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                            <input type="hidden" name="action" value="permanent_delete">
                                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Delete Forever</button>
                                        </form>
                                    <?php else: ?>
                                        <a href="edit.php?id=<?= $task->getIdTask() ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    <?php if (!$task->isArchived()): ?>
                                        <form method="post" action="list.php" style="display:inline;">
                                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                            <button type="submit" class="btn btn-sm btn-secondary">Archive</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" action="list.php" style="display:inline;">
                                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                            <button type="submit" class="btn btn-sm btn-primary">Restore</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="post" action="list.php" style="display:inline;" onsubmit="return confirm('Move this task to Trash?');">
                                        <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Move to Trash</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<?php renderFooter(); ?>