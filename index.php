<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

$pdo = Database::getConnection();
$repo = new TaskRepository($pdo);

$categories = $repo->getAllCategories();
$priorities = $repo->getAllPriorities();
$statuses   = $repo->getAllStatuses();
$tags       = $repo->getAllTags();

$errors = $_SESSION['form_errors'] ?? [];
$old    = $_SESSION['form_old'] ?? [];
$flash  = $_SESSION['flash_success'] ?? null;
unset($_SESSION['form_errors'], $_SESSION['form_old'], $_SESSION['flash_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titleTask   = trim((string)($_POST['titleTask'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $dueDate     = trim((string)($_POST['dueDate'] ?? ''));
    $idPriority  = (int)($_POST['idPriority'] ?? 0);
    $idStatus    = (int)($_POST['idStatus'] ?? 0);
    $idCategory  = (int)($_POST['idCategory'] ?? 0);
    $selectedTags = array_map('intval', (array)($_POST['tagIds'] ?? []));

    $validationErrors = [];

    if ($titleTask === '') {
        $validationErrors[] = 'Task title is required.';
    } elseif (mb_strlen($titleTask) > 100) {
        $validationErrors[] = 'Task title must be 100 characters or fewer.';
    }

    if (mb_strlen($description) > 500) {
        $validationErrors[] = 'Description must be 500 characters or fewer.';
    }

    if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        $validationErrors[] = 'Due date must be a valid date (YYYY-MM-DD).';
    }

    $validPriorityIds = array_map(fn(Priority $p) => $p->getIdPriority(), $priorities);
    $validStatusIds   = array_map(fn(Status $s) => $s->getIdStatus(), $statuses);
    $validCategoryIds = array_map(fn(Category $c) => $c->getIdCategory(), $categories);
    $validTagIds      = array_map(fn(Tag $t) => $t->getIdTag(), $tags);

    if (!in_array($idPriority, $validPriorityIds, true)) {
        $validationErrors[] = 'Please choose a valid priority.';
    }
    if (!in_array($idStatus, $validStatusIds, true)) {
        $validationErrors[] = 'Please choose a valid status.';
    }
    if (!in_array($idCategory, $validCategoryIds, true)) {
        $validationErrors[] = 'Please choose a valid category.';
    }

    $selectedTags = array_values(array_intersect($selectedTags, $validTagIds));

    if ($validationErrors !== []) {
        $_SESSION['form_errors'] = $validationErrors;
        $_SESSION['form_old'] = $_POST;
        header('Location: index.php');
        exit;
    }

    $repo->createTask(
            $titleTask,
            $description,
            $dueDate !== '' ? $dueDate : null,
            $idCategory,
            $idPriority,
            $idStatus,
            $selectedTags
    );

    $_SESSION['flash_success'] = 'Saved!';
    header('Location: index.php');
    exit;
}

$selectedCatId = isset($old['idCategory']) ? (int)$old['idCategory'] : ($categories[0]?->getIdCategory() ?? 1);
$oldTagIds = array_map('intval', (array)($old['tagIds'] ?? []));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/index.css">
    <title>To-Do List</title>
</head>
<body>
<header><h1>Task Form</h1></header>

<?php if ($flash !== null): ?>
    <div id="savedMessage" style="display:block;"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div role="alert" style="max-width:520px;margin:1rem auto;padding:.75rem 1rem;background:#fee2e2;color:#991b1b;border-radius:8px;">
        <ul style="margin:0;padding-left:1.25rem;">
            <?php foreach ($errors as $err): ?>
                <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<main>
    <form id="taskForm" action="index.php" method="post">
        <label for="titleTask">Task Title *</label>
        <input type="text" id="titleTask" name="titleTask" maxlength="100"
               value="<?= htmlspecialchars((string)($old['titleTask'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
               placeholder="New task" required>

        <label for="description">Description</label>
        <textarea id="description" name="description" maxlength="500"
                  placeholder="Today's task..."><?= htmlspecialchars((string)($old['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>

        <label>Tags (Many-to-Many)</label>
        <div class="category-buttons" style="margin-bottom: .75rem;">
            <?php foreach ($tags as $tag): ?>
                <label style="display:inline-flex;align-items:center;gap:.35rem;margin-right:.75rem;cursor:pointer;">
                    <input type="checkbox" name="tagIds[]" value="<?= $tag->getIdTag() ?>"
                            <?= in_array($tag->getIdTag(), $oldTagIds, true) ? 'checked' : '' ?>>
                    <span>#<?= htmlspecialchars($tag->getTagName(), ENT_QUOTES, 'UTF-8') ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <label for="dueDate">Due Date (Optional)</label>
        <input type="date" id="dueDate" name="dueDate"
               value="<?= htmlspecialchars((string)($old['dueDate'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

        <label for="priority">Priority *</label>
        <select id="priority" name="idPriority" required>
            <option value="">Choose Priority</option>
            <?php foreach ($priorities as $priority): ?>
                <option value="<?= $priority->getIdPriority() ?>"
                        <?= ((int)($old['idPriority'] ?? 0) === $priority->getIdPriority()) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($priority->getPriorityLevel(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="status">Status *</label>
        <select id="status" name="idStatus" required>
            <option value="">Choose status</option>
            <?php foreach ($statuses as $status): ?>
                <?php $defaultStatus = !isset($old['idStatus']) && $status->getIdStatus() === 1; ?>
                <option value="<?= $status->getIdStatus() ?>"
                        <?= ($defaultStatus || (int)($old['idStatus'] ?? 0) === $status->getIdStatus()) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($status->getStatusName(), ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>Category *</label>
        <div id="categoryButtons" class="category-buttons">
            <?php foreach ($categories as $category): ?>
                <label style="display:inline-flex;align-items:center;gap:.35rem;margin-right:.75rem;cursor:pointer;">
                    <input type="radio" name="idCategory" value="<?= $category->getIdCategory() ?>"
                            <?= ($selectedCatId === $category->getIdCategory()) ? 'checked' : '' ?> required>
                    <span><?= htmlspecialchars($category->getCategoryName(), ENT_QUOTES, 'UTF-8') ?></span>
                </label>
            <?php endforeach; ?>
        </div>

        <hr>
        <button type="submit" id="saveBtn">Save Task</button>

        <p>
            <a href="list.php">View Task Summary</a> |
            <a href="dashboard.php">Analytics Dashboard</a>
        </p>
    </form>
</main>

<footer><p>© Nilufar Ilyasli 2026</p></footer>
</body>
</html>