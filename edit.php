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
if ($task->isDeleted()) {
    Session::setFlash('error', 'Restore this task from Trash before editing it.');
    header('Location: list.php?view=trash');
    exit;
}

$categories = $lookupRepo->getAllCategories();
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$tags       = $lookupRepo->getAllTags();
$subtasks = $taskRepo->getSubtasks($idTask);
$dependencies = $taskRepo->getTaskDependencies($idTask);
$availableTasks = $taskRepo->findAll();
$recurrence = $taskRepo->getRecurrence($idTask);

$errors = [];
$titleTask   = $task->getTitleTask();
$description = $task->getDescription() ?? '';
$dueDate     = $task->getDueDate() ?? '';
$progress    = $task->getProgress();
$idCategory  = $task->getIdCategory();
$idPriority  = $task->getIdPriority();
$idStatus    = $task->getIdStatus();
$difficulty  = $task->getDifficulty();
$isArchived  = $task->isArchived();
$selectedTagIds = array_map(static fn(Tag $t): int => $t->getIdTag(), $task->getTags());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Session::verifyCsrf()) {
        Session::setFlash('error', 'Invalid or expired form session.');
        header('Location: list.php');
        exit;
    }
    $specialAction = (string) ($_POST['action'] ?? '');
    if ($specialAction === 'add_subtask') {
        $subtaskId = $taskRepo->createSubtask($idTask, (string) ($_POST['subtaskTitle'] ?? ''));
        Session::setFlash($subtaskId > 0 ? 'success' : 'error', $subtaskId > 0 ? 'Subtask created.' : 'Subtask title is invalid.');
        header('Location: edit.php?id=' . $idTask);
        exit;
    }
    if ($specialAction === 'add_dependency') {
        $added = $taskRepo->addTaskDependency($idTask, (int) ($_POST['dependsOnTask'] ?? 0));
        Session::setFlash($added ? 'success' : 'error', $added ? 'Dependency added.' : 'Dependency is invalid, duplicated, or would create a cycle.');
        header('Location: edit.php?id=' . $idTask);
        exit;
    }
    if ($specialAction === 'remove_dependency') {
        $removed = $taskRepo->removeTaskDependency($idTask, (int) ($_POST['dependsOnTask'] ?? 0));
        Session::setFlash($removed ? 'success' : 'error', $removed ? 'Dependency removed.' : 'Dependency not found.');
        header('Location: edit.php?id=' . $idTask);
        exit;
    }
    if ($specialAction === 'save_recurrence') {
        $frequency = trim((string) ($_POST['frequency'] ?? ''));
        $endsOnValue = trim((string) ($_POST['endsOn'] ?? ''));
        $saved = $taskRepo->configureRecurrence(
            $idTask,
            $frequency !== '' ? $frequency : null,
            (int) ($_POST['intervalCount'] ?? 1),
            $endsOnValue !== '' ? $endsOnValue : null
        );
        Session::setFlash($saved ? 'success' : 'error', $saved ? 'Recurrence saved.' : 'Set a valid due date, frequency, interval, and end date.');
        header('Location: edit.php?id=' . $idTask);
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
    $isArchived  = isset($_POST['isArchived']) && $_POST['isArchived'] === '1';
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
        $errors[] = 'Invalid due date format (expected YYYY-MM-DD).';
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
        $updatedTask = new Task(
            idTask: $idTask,
            titleTask: $titleTask,
            description: $description !== '' ? $description : null,
            dueDate: $dueDate !== '' ? $dueDate : null,
            idCategory: $idCategory,
            idPriority: $idPriority,
            idStatus: $idStatus,
            difficulty: $difficulty,
            isArchived: $isArchived,
            progress: $progress,
            parentTaskId: $task->getParentTaskId()
        );

        $saved = $taskRepo->update($updatedTask, $selectedTagIds);
        Session::setFlash(
            $saved ? 'success' : 'error',
            $saved ? 'Task "' . $titleTask . '" updated successfully.' : 'Complete this task dependencies before marking it Completed.'
        );
        header('Location: list.php');
        exit;
    }
}

renderHeader('Edit Task #' . $idTask, 'list.php?view=active');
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
                            <span class="color-label" style="--label-color:<?= e(safeColor($tag->getColor())) ?>"><?= e($tag->getTagName()) ?></span>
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

        <section class="task-relations" aria-labelledby="subtasks-heading">
            <h2 id="subtasks-heading">Subtasks</h2>
            <?php if ($subtasks !== []): ?>
                <ul>
                    <?php foreach ($subtasks as $subtask): ?>
                        <li><a href="edit.php?id=<?= $subtask->getIdTask() ?>"><?= e($subtask->getTitleTask()) ?></a> — <?= e($subtask->getStatusName()) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted">No subtasks yet.</p>
            <?php endif; ?>
            <form method="post" action="edit.php?id=<?= $idTask ?>" class="inline-action-form">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="action" value="add_subtask">
                <label for="subtaskTitle">New subtask</label>
                <input id="subtaskTitle" name="subtaskTitle" maxlength="100" required>
                <button class="btn btn-secondary" type="submit">Add Subtask</button>
            </form>
        </section>

        <section class="task-relations" aria-labelledby="dependencies-heading">
            <h2 id="dependencies-heading">Dependencies</h2>
            <?php if ($dependencies !== []): ?>
                <ul>
                    <?php foreach ($dependencies as $dependency): ?>
                        <li>
                            <a href="edit.php?id=<?= (int) $dependency['idTask'] ?>"><?= e($dependency['titleTask']) ?></a>
                            — <?= e($dependency['statusName']) ?>
                            <form method="post" action="edit.php?id=<?= $idTask ?>" class="inline-action-form">
                                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                                <input type="hidden" name="action" value="remove_dependency">
                                <input type="hidden" name="dependsOnTask" value="<?= (int) $dependency['idTask'] ?>">
                                <button class="btn btn-sm btn-danger" type="submit">Remove</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="muted">No dependencies.</p>
            <?php endif; ?>
            <form method="post" action="edit.php?id=<?= $idTask ?>" class="inline-action-form">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="action" value="add_dependency">
                <label for="dependsOnTask">This task depends on</label>
                <select id="dependsOnTask" name="dependsOnTask" required>
                    <option value="">Select a task</option>
                    <?php foreach ($availableTasks as $candidate): ?>
                        <?php if ($candidate->getIdTask() !== $idTask): ?>
                            <option value="<?= $candidate->getIdTask() ?>"><?= e($candidate->getTitleTask()) ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-secondary" type="submit">Add Dependency</button>
            </form>
        </section>

        <section class="task-relations" aria-labelledby="recurrence-heading">
            <h2 id="recurrence-heading">Repeat Schedule</h2>
            <?php if ($recurrence !== null && (int) $recurrence['isEnabled'] === 1): ?>
                <p class="muted">Next occurrence: <?= e((string) $recurrence['nextDueDate']) ?></p>
            <?php endif; ?>
            <form method="post" action="edit.php?id=<?= $idTask ?>" class="inline-action-form">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="action" value="save_recurrence">
                <label for="frequency">Repeat</label>
                <select id="frequency" name="frequency">
                    <option value="">Does not repeat</option>
                    <?php foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= ($recurrence['frequency'] ?? '') === $value && (int) ($recurrence['isEnabled'] ?? 0) === 1 ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="intervalCount">Every N periods</label>
                <input id="intervalCount" type="number" name="intervalCount" min="1" max="365" value="<?= (int) ($recurrence['intervalCount'] ?? 1) ?>">
                <label for="endsOn">Ends on (optional)</label>
                <input id="endsOn" type="date" name="endsOn" value="<?= e((string) ($recurrence['endsOn'] ?? '')) ?>">
                <button class="btn btn-secondary" type="submit">Save Repeat Schedule</button>
            </form>
            <p class="muted small">A new task is generated when this task is completed.</p>
        </section>
    </section>
</main>
<?php renderFooter(); ?>