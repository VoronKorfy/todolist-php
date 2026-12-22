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

$categories = $lookupRepo->getAllCategories();
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$tags       = $lookupRepo->getAllTags();
$dueAlerts  = $taskRepo->getDueNotifications(3);

$errors = [];
$titleTask   = '';
$description = '';
$dueDate     = (string) ($_GET['dueDate'] ?? '');
if ($dueDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)
    || !checkdate((int) substr($dueDate, 5, 2), (int) substr($dueDate, 8, 2), (int) substr($dueDate, 0, 4)))) {
    $dueDate = '';
}
$difficulty  = 'Medium';
$progress    = 0;
$idCategory  = 1;
$idPriority  = 2;
$idStatus    = 1;
$selectedTagIds = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf()) {
        Session::setFlash('error', 'Invalid or expired form session.');
        header('Location: index.php');
        exit;
    }
    $titleTask   = trim((string) ($_POST['titleTask'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $dueDate     = trim((string) ($_POST['dueDate'] ?? ''));
    $difficulty  = trim((string) ($_POST['difficulty'] ?? ''));
    $progressRaw = filter_var($_POST['progress'] ?? 0, FILTER_VALIDATE_INT);
    $progress    = $progressRaw === false ? -1 : $progressRaw;
    $idCategoryRaw = filter_var($_POST['idCategory'] ?? null, FILTER_VALIDATE_INT);
    $idPriorityRaw = filter_var($_POST['idPriority'] ?? null, FILTER_VALIDATE_INT);
    $idStatusRaw = filter_var($_POST['idStatus'] ?? null, FILTER_VALIDATE_INT);
    $idCategory = $idCategoryRaw === false ? -1 : (int) $idCategoryRaw;
    $idPriority = $idPriorityRaw === false ? -1 : (int) $idPriorityRaw;
    $idStatus = $idStatusRaw === false ? -1 : (int) $idStatusRaw;
    $rawTagIds = $_POST['tags'] ?? [];
    $selectedTagIds = [];
    $invalidTagInput = !is_array($rawTagIds);
    foreach (is_array($rawTagIds) ? $rawTagIds : [] as $rawTagId) {
        $tagId = filter_var($rawTagId, FILTER_VALIDATE_INT);
        if ($tagId === false || $tagId < 1) {
            $invalidTagInput = true;
            continue;
        }
        $selectedTagIds[] = (int) $tagId;
    }

    if ($titleTask === '') {
        $errors[] = 'Task title is required.';
    } elseif (mb_strlen($titleTask) > 100) {
        $errors[] = 'Task title cannot exceed 100 characters.';
    }

    if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        $errors[] = 'Invalid due date format.';
    } elseif ($dueDate !== '' && !checkdate((int) substr($dueDate, 5, 2), (int) substr($dueDate, 8, 2), (int) substr($dueDate, 0, 4))) {
        $errors[] = 'Invalid due date.';
    }

    if (mb_strlen($description) > 500) {
        $errors[] = 'Description cannot exceed 500 characters.';
    }
    if ($progress < 0 || $progress > 100) {
        $errors[] = 'Progress must be between 0 and 100.';
    }
    if (!in_array($difficulty, ['Easy', 'Medium', 'Hard'], true)) {
        $errors[] = 'Select a valid difficulty.';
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
    if ($invalidTagInput) {
        $errors[] = 'Invalid tag selection.';
    }
    $validTagIds = array_map(static fn(Tag $tag): int => $tag->getIdTag(), $tags);
    if (array_diff($selectedTagIds, $validTagIds) !== []) {
        $errors[] = 'Invalid tag selection.';
    }

    if ($errors === []) {
        $task = new Task(
            idTask: null,
            titleTask: $titleTask,
            description: $description !== '' ? $description : null,
            dueDate: $dueDate !== '' ? $dueDate : null,
            idCategory: $idCategory,
            idPriority: $idPriority,
            idStatus: $idStatus,
            progress: $progress,
            difficulty: $difficulty
        );
        $taskRepo->create($task, $selectedTagIds);
        Session::setFlash('success', 'Task "' . $titleTask . '" created successfully.');
        header('Location: list.php');
        exit;
    }
}

renderHeader('New Task', 'index.php', $dueAlerts);
?>
<main class="container">
    <section class="card">
        <h1>Create a New Task</h1>

        <?php if ($errors !== []): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="index.php" class="form-grid">
            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
            <div class="form-group full-width">
                <label for="titleTask">Task Title *</label>
                <input type="text" id="titleTask" name="titleTask" maxlength="100" required
                       placeholder="e.g., Prepare SQL defense report" value="<?= e($titleTask) ?>">
            </div>

            <div class="form-group full-width">
                <label for="description">Description (optional)</label>
                <textarea id="description" name="description" rows="3" maxlength="500"
                          placeholder="Add notes, sub-steps, or links..."><?= e($description) ?></textarea>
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
                <label for="difficulty">Difficulty *</label>
                <select id="difficulty" name="difficulty" required>
                    <?php foreach (['Easy', 'Medium', 'Hard'] as $level): ?>
                        <option value="<?= e($level) ?>" <?= $difficulty === $level ? 'selected' : '' ?>><?= e($level) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="dueDate">Due Date (optional)</label>
                <input type="date" id="dueDate" name="dueDate" value="<?= e($dueDate) ?>">
            </div>

            <div class="form-group full-width">
                <label for="progressRange">Initial Completion Progress: <strong id="progressValue"><?= $progress ?>%</strong></label>
                <input type="range" id="progressRange" name="progress" min="0" max="100" step="5" value="<?= $progress ?>" style="width:100%;">
            </div>

            <div class="form-group full-width">
                <label>Tags (Many-to-Many)</label>
                <div class="checkbox-group">
                    <?php foreach ($tags as $tag): ?>
                        <label class="checkbox-pill">
                            <input type="checkbox" name="tags[]" value="<?= $tag->getIdTag() ?>"
                                <?= in_array($tag->getIdTag(), $selectedTagIds, true) ? 'checked' : '' ?>>
                            <span class="color-label" style="--label-color:<?= e(safeColor($tag->getColor())) ?>"><?= e($tag->getTagName()) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-actions full-width">
                <button type="submit" class="btn btn-primary">Save Task</button>
                <a href="list.php" class="btn btn-secondary">View All Tasks</a>
            </div>
        </form>
    </section>
</main>
<?php renderFooter(); ?>