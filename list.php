<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

$pdo = Database::getConnection();
$repo = new TaskRepository($pdo);

$categories   = $repo->getAllCategories();
$priorities   = $repo->getAllPriorities();
$statuses     = $repo->getAllStatuses();
$tags         = $repo->getAllTags();
$statusCounts = $repo->getStatusCounts();

// Обработка POST-действий (смена статуса прямо из таблицы или удаление задачи)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $idTask = (int)($_POST['idTask'] ?? 0);

    if ($action === 'update_status' && $idTask > 0) {
        $idStatus = (int)($_POST['idStatus'] ?? 0);
        $validStatusIds = array_map(fn(Status $s) => $s->getIdStatus(), $statuses);
        if (in_array($idStatus, $validStatusIds, true)) {
            $repo->updateStatus($idTask, $idStatus);
            $_SESSION['list_flash'] = 'Task status updated.';
        }
    } elseif ($action === 'delete_task' && $idTask > 0) {
        $repo->deleteTask($idTask);
        $_SESSION['list_flash'] = 'Task deleted.';
    }

    // Сохраняем текущие GET-фильтры после редиректа
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: list.php' . ($queryString !== '' ? '?' . $queryString : ''));
    exit;
}

$flash = $_SESSION['list_flash'] ?? null;
unset($_SESSION['list_flash']);

// Читаем фильтры из $_GET и передаём в SQL
$showCompleted    = isset($_GET['showCompleted']) && $_GET['showCompleted'] === '1';
$selectedCategory = isset($_GET['category']) && $_GET['category'] !== '' ? (int)$_GET['category'] : null;
$selectedPriority = isset($_GET['priority']) && $_GET['priority'] !== '' ? (int)$_GET['priority'] : null;
$selectedStatus   = isset($_GET['status']) && $_GET['status'] !== '' ? (int)$_GET['status'] : null;
$selectedTag      = isset($_GET['tag']) && $_GET['tag'] !== '' ? (int)$_GET['tag'] : null;
$searchQuery      = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$tasks = $repo->findFilteredTasks([
        'showCompleted' => $showCompleted,
        'idCategory'    => $selectedCategory,
        'idPriority'    => $selectedPriority,
        'idStatus'      => $selectedStatus,
        'idTag'         => $selectedTag,
        'search'        => $searchQuery,
]);

$currentQuery = $_SERVER['QUERY_STRING'] ?? '';
$actionUrl = 'list.php' . ($currentQuery !== '' ? '?' . $currentQuery : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/list.css">
    <title>Task Summary</title>
</head>
<body>
<header>
    <h1>Task Summary</h1>
</header>

<main>
    <p>
        <a href="index.php">Back to Task Form</a> |
        <a href="dashboard.php">Analytics Dashboard</a>
    </p>

    <?php if ($flash !== null): ?>
        <div role="status" style="padding:.6rem 1rem;margin-bottom:1rem;background:#dcfce7;color:#166534;border-radius:6px;">
            <?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- Счётчики по статусам из SQL GROUP BY -->
    <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:1rem;">
        <?php foreach ($statusCounts as $sc): ?>
            <span style="padding:.4rem .8rem;background:#f1f5f9;border-radius:6px;">
                <strong><?= htmlspecialchars($sc['statusName'], ENT_QUOTES, 'UTF-8') ?>:</strong>
                <?= (int)$sc['totalTasks'] ?>
            </span>
        <?php endforeach; ?>
    </div>

    <!-- Серверная фильтрация через GET -> SQL WHERE -->
    <form method="get" action="list.php" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;margin-bottom:1rem;">
        <input type="text" name="q" placeholder="Search title or notes..."
               value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>">

        <select name="category">
            <option value="">All Categories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $cat->getIdCategory() ?>" <?= ($selectedCategory === $cat->getIdCategory()) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat->getCategoryName(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="priority">
            <option value="">All Priorities</option>
            <?php foreach ($priorities as $prio): ?>
                <option value="<?= $prio->getIdPriority() ?>" <?= ($selectedPriority === $prio->getIdPriority()) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($prio->getPriorityLevel(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="status">
            <option value="">Active Statuses (Default)</option>
            <?php foreach ($statuses as $st): ?>
                <option value="<?= $st->getIdStatus() ?>" <?= ($selectedStatus === $st->getIdStatus()) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($st->getStatusName(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="tag">
            <option value="">All Tags</option>
            <?php foreach ($tags as $tg): ?>
                <option value="<?= $tg->getIdTag() ?>" <?= ($selectedTag === $tg->getIdTag()) ? 'selected' : '' ?>>
                    #<?= htmlspecialchars($tg->getTagName(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="checkboxWrapper">
            <input type="checkbox" name="showCompleted" value="1" <?= $showCompleted ? 'checked' : '' ?>>
            <span>Show completed</span>
        </label>

        <button type="submit">Filter</button>
        <a href="list.php">Reset</a>
    </form>

    <table id="taskTable">
        <thead>
        <tr>
            <th>ID</th>
            <th>Title</th>
            <th>Description</th>
            <th>Due Date</th>
            <th>Priority</th>
            <th>Category</th>
            <th>Tags</th>
            <th>Change Status</th>
            <th>Action</th>
        </tr>
        </thead>
        <tbody id="taskTableBody">
        <?php if ($tasks === []): ?>
            <tr>
                <td colspan="9" style="text-align:center;">No tasks match the current filters.</td>
            </tr>
        <?php else: ?>
            <?php foreach ($tasks as $task): ?>
                <tr>
                    <td><?= $task->getIdTask() ?></td>
                    <td><?= htmlspecialchars($task->getTitleTask(), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($task->getDescription() ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($task->getDueDate() ?? 'No deadline', ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($task->getPriorityLevel(), ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($task->getCategoryName(), ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <?php if ($task->getTags() === []): ?>
                            —
                        <?php else: ?>
                            <?php foreach ($task->getTags() as $t): ?>
                                <span>#<?= htmlspecialchars($t->getTagName(), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8') ?>" style="display:flex;gap:.35rem;">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                            <select name="idStatus" aria-label="Status">
                                <?php foreach ($statuses as $st): ?>
                                    <option value="<?= $st->getIdStatus() ?>" <?= ($task->getIdStatus() === $st->getIdStatus()) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($st->getStatusName(), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit">Update</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8') ?>" onsubmit="return confirm('Delete this task?');">
                            <input type="hidden" name="action" value="delete_task">
                            <input type="hidden" name="idTask" value="<?= $task->getIdTask() ?>">
                            <button type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</main>

<footer>
    <p>© Nilufar Ilyasli 2026</p>
</footer>
</body>
</html>