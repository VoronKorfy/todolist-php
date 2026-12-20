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

$idTask = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'idTask', FILTER_VALIDATE_INT);

if (!$idTask) {
    Session::setFlash('error', 'Invalid task ID.');
    header('Location: list.php');
    exit;
}

$task = $taskRepo->findById($idTask);
if ($task === null) {
    Session::setFlash('error', 'Task not found.');
    header('Location: list.php');
    exit;
}

$categories = $lookupRepo->getAllCategories();
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$tags       = $lookupRepo->getAllTags();

$errors = [];
$titleTask   = $task->getTitleTask();
$description = $task->getDescription() ?? '';
$dueDate     = $task->getDueDate() ?? '';
$progress    = $task->getProgress();
$idCategory  = $task->getIdCategory();
$idPriority  = $task->getIdPriority();
$idStatus    = $task->getIdStatus();
$isArchived  = $task->isArchived();
$selectedTagIds = array_map(static fn(Tag $t): int => $t->getIdTag(), $task->getTags());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf()) {
        Session::setFlash('error', 'Invalid or expired form session.');
        header('Location: list.php');
        exit;
    }
    $titleTask   = trim((string) ($_POST['titleTask'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $dueDate     = trim((string) ($_POST['dueDate'] ?? ''));
    $progressRaw = filter_var($_POST['progress'] ?? 0, FILTER_VALIDATE_INT);
    $progress    = $progressRaw === false ? -1 : $progressRaw;
    $idCategory  = (int) ($_POST['idCategory'] ?? 1);
    $idPriority  = (int) ($_POST['idPriority'] ?? 1);
    $idStatus    = (int) ($_POST['idStatus'] ?? 1);
    $isArchived  = isset($_POST['isArchived']) && $_POST['isArchived'] === '1';
    $selectedTagIds = array_map('intval', (array) ($_POST['tags'] ?? []));

    if ($titleTask === '') {
        $errors[] = 'Task title is required.';
    } elseif (mb_strlen($titleTask) > 100) {
        $errors[] = 'Task title cannot exceed 100 characters.';
    }

    if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        $errors[] = 'Invalid due date format (expected YYYY-MM-DD).';
    } elseif ($dueDate !== '' && !checkdate((int) substr($dueDate, 5, 2), (int) substr($dueDate, 8, 2), (int) substr($dueDate, 0, 4))) {
        $errors[] = 'Invalid due date.';
    }
    if (strlen($description) > 500) {
        $errors[] = 'Description cannot exceed 500 characters.';
    }
    if ($progress < 0 || $progress > 100) {
        $errors[] = 'Progress must be between 0 and 100.';
    }
    if (!array_filter($categories, static fn(Category $c): bool => $c->getIdCategory() === $idCategory)) {
        $errors[] = 'Invalid category.';
    }
    if (!array_filter($priorities, static fn(Priority $p): bool => $p->getIdPriority() === $idPriority)) {
        $errors[] = 'Invalid priority.';
    }
    if (!array_filter($statuses, static fn(Status $s): bool => $s->getIdStatus() === $idStatus)) {
        $errors[] = 'Invalid status.';
    }
    $validTagIds = array_map(static fn(Tag $tag): int => $tag->getIdTag(), $tags);
    foreach ($selectedTagIds as $tagId) {
        if (!in_array($tagId, $validTagIds, true)) {
            $errors[] = 'Invalid tag selection.';
            break;
        }
    }

    if ($errors === []) {
        $updatedTask = new Task(
            idTask: $idTask,
            titleTask: $titleTask,
            description: $description !== '' ? $description : null,
            dueDate: $dueDate !== '' ? $dueDate : null,
            idCategory: $idCategory,
            idPriority: $idPriority,
            idStatus: $idStatus,
            isArchived: $isArchived,
            progress: $progress
        );

        $taskRepo->update($updatedTask, $selectedTagIds);
        Session::setFlash('success', 'Task "' . $titleTask . '" updated successfully.');
        header('Location: list.php');
        exit;
    }
}

renderHeader('Edit Task #' . $idTask, 'list.php');
?>
<main class="container">
    <section class="card">
        <h1>Edit Task #<?= $idTask ?></h1>
        <p class="muted">
            Created: <?= e($task->getCreatedAt() ?? '—') ?> |
            Last updated: <?= e($task->getUpdatedAt() ?? '—') ?>
        </p>

        <?php if ($errors !== []): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="edit.php?id=<?= $idTask ?>" class="form-grid">
            <input type="hidden" name="idTask" value="<?= $idTask ?>">
            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">

            <div class="form-group full-width">
                <label for="titleTask">Task Title *</label>
                <input type="text" id="titleTask" name="titleTask" maxlength="100" required value="<?= e($titleTask) ?>">
            </div>

            <div class="form-group full-width">
                <label for="description">Description (optional)</label>
                <textarea id="description" name="description" rows="3" maxlength="500"><?= e($description) ?></textarea>
            </div>

            <div class="form-group">
                <label for="idCategory">Category *</label>
                <select id="idCategory" name="idCategory" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat->getIdCategory() ?>" <?= $cat->getIdCategory() === $idCategory ? 'selected' : '' ?>>
                            <?= e($cat->getCategoryName()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="idPriority">Priority *</label>
                <select id="idPriority" name="idPriority" required>
                    <?php foreach ($priorities as $prio): ?>
                        <option value="<?= $prio->getIdPriority() ?>" <?= $prio->getIdPriority() === $idPriority ? 'selected' : '' ?>>
                            <?= e($prio->getPriorityLevel()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="idStatus">Status *</label>
                <select id="idStatus" name="idStatus" required>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= $st->getIdStatus() ?>" <?= $st->getIdStatus() === $idStatus ? 'selected' : '' ?>>
                            <?= e($st->getStatusName()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="dueDate">Due Date (optional)</label>
                <input type="date" id="dueDate" name="dueDate" value="<?= e($dueDate) ?>">
            </div>

            <div class="form-group full-width">
                <label for="progressRange">Completion Progress: <strong id="progressValue"><?= $progress ?>%</strong></label>
                <input type="range" id="progressRange" name="progress" min="0" max="100" step="5" value="<?= $progress ?>" style="width:100%;">
            </div>

            <div class="form-group full-width">
                <label>Tags (Many-to-Many)</label>
                <div class="checkbox-group">
                    <?php foreach ($tags as $tag): ?>
                        <label class="checkbox-pill">
                            <input type="checkbox" name="tags[]" value="<?= $tag->getIdTag() ?>"
                                <?= in_array($tag->getIdTag(), $selectedTagIds, true) ? 'checked' : '' ?>>
                            <span><?= e($tag->getTagName()) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-group full-width">
                <label class="checkbox-pill">
                    <input type="checkbox" name="isArchived" value="1" <?= $isArchived ? 'checked' : '' ?>>
                    <span>Archive this task (hide from active workspace)</span>
                </label>
            </div>

            <div class="form-actions full-width">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <a href="list.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    </section>
</main>
<?php renderFooter(); ?>