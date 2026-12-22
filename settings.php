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
        header('Location: settings.php');
        exit;
    }
    $type = (string) ($_POST['type'] ?? '');
    $action = (string) ($_POST['action'] ?? 'create');
    $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'update_category' && $id > 0) {
        $name = trim((string) ($_POST['categoryName'] ?? ''));
        $color = trim((string) ($_POST['color'] ?? '#64748b'));
        if ($lookupRepo->updateCategory($id, $name, $color)) {
            Session::setFlash('success', 'Category updated.');
        } else {
            Session::setFlash('error', 'Category could not be updated. Use a unique name and a valid color.');
        }
    } elseif ($action === 'delete_category' && $id > 0) {
        $replacementId = filter_var($_POST['replacementCategory'] ?? null, FILTER_VALIDATE_INT);
        if ($lookupRepo->deleteCategory($id, $replacementId !== false && $replacementId > 0 ? $replacementId : null)) {
            Session::setFlash('success', 'Category deleted.');
        } else {
            Session::setFlash('error', 'Category is in use; reassign its tasks to another category before deleting it.');
        }
    } elseif ($action === 'update_tag' && $id > 0) {
        $name = trim((string) ($_POST['tagName'] ?? ''));
        $color = trim((string) ($_POST['color'] ?? '#64748b'));
        if ($lookupRepo->updateTag($id, $name, $color)) {
            Session::setFlash('success', 'Tag updated.');
        } else {
            Session::setFlash('error', 'Tag could not be updated.');
        }
    } elseif ($action === 'delete_tag' && $id > 0) {
        if ($lookupRepo->deleteTag($id)) {
            Session::setFlash('success', 'Tag deleted.');
        } else {
            Session::setFlash('error', 'Tag could not be deleted.');
        }
    } elseif ($type === 'category') {
        $name = trim((string) ($_POST['categoryName'] ?? ''));
        $color = trim((string) ($_POST['color'] ?? '#64748b'));
        if ($name !== '' && $lookupRepo->createCategory($name, $color)) {
            Session::setFlash('success', 'Category "' . $name . '" added.');
        } else {
            Session::setFlash('error', 'Category already exists or is empty.');
        }
    } elseif ($type === 'tag') {
        $name = trim((string) ($_POST['tagName'] ?? ''));
        $color = trim((string) ($_POST['color'] ?? '#64748b'));
        if ($name !== '' && $lookupRepo->createTag($name, $color)) {
            Session::setFlash('success', 'Tag "#' . ltrim($name, '#') . '" added.');
        } else {
            Session::setFlash('error', 'Tag already exists or is empty.');
        }
    }
    header('Location: settings.php');
    exit;
}

$categories = $lookupRepo->getAllCategories();
$tags       = $lookupRepo->getAllTags();
$categoryCounts = $lookupRepo->getCategoryTaskCounts();
$tagCounts = $lookupRepo->getTagTaskCounts();
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$dueAlerts  = $taskRepo->getDueNotifications(3);
$flash      = Session::getFlash();

renderHeader('Categories & Tags', 'settings.php', $dueAlerts);
?>
<main class="container">
    <h1>Categories &amp; Tags</h1>
    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="lookup-grid">
        <section class="card" id="categories" style="margin:0;">
            <h2>Manage Categories (1:N)</h2>
            <form method="post" action="settings.php" class="lookup-add-form">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="type" value="category">
                <input type="text" name="categoryName" aria-label="New category name" maxlength="50" required placeholder="e.g., Research, Internship">
                <input type="color" name="color" aria-label="New category color" value="#64748b">
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
            <ul>
                <?php foreach ($categories as $cat): ?>
                    <li class="crud-row">
                        <form method="post" action="settings.php" class="crud-form">
                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                            <input type="hidden" name="action" value="update_category">
                            <input type="hidden" name="id" value="<?= $cat->getIdCategory() ?>">
                            <input type="text" name="categoryName" aria-label="Category name" maxlength="50" required value="<?= e($cat->getCategoryName()) ?>">
                            <input type="color" name="color" aria-label="Category color" value="<?= e(safeColor($cat->getColor())) ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">Save</button>
                        </form>
                        <div class="lookup-usage">
                            <span class="color-label" style="--label-color:<?= e(safeColor($cat->getColor())) ?>"><?= e($cat->getCategoryName()) ?></span>
                            <span class="muted small lookup-usage-count">Active <?= $categoryCounts[$cat->getIdCategory()]['active'] ?? 0 ?> · Archived <?= $categoryCounts[$cat->getIdCategory()]['archived'] ?? 0 ?></span>
                        </div>
                        <form method="post" action="settings.php" class="category-delete-form" onsubmit="return confirm('Delete this category?');">
                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                            <input type="hidden" name="action" value="delete_category">
                            <input type="hidden" name="id" value="<?= $cat->getIdCategory() ?>">
                            <select name="replacementCategory" aria-label="Reassign category tasks to">
                                <option value="">Do not reassign</option>
                                <?php foreach ($categories as $other): if ($other->getIdCategory() === $cat->getIdCategory()) continue; ?>
                                    <option value="<?= $other->getIdCategory() ?>">Move to <?= e($other->getCategoryName()) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card" id="tags" style="margin:0;">
            <h2>Manage Tags (M:N)</h2>
            <form method="post" action="settings.php" class="lookup-add-form">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="type" value="tag">
                <input type="text" name="tagName" aria-label="New tag name" maxlength="50" required placeholder="e.g., Exam, Defense">
                <input type="color" name="color" aria-label="New tag color" value="#64748b">
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
            <div style="display:flex; flex-wrap:wrap; gap:0.5rem;">
                <?php foreach ($tags as $tag): ?>
                    <form method="post" action="settings.php" class="tag-crud-form">
                        <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                        <input type="hidden" name="id" value="<?= $tag->getIdTag() ?>">
                        <input type="text" name="tagName" aria-label="Tag name" maxlength="50" required value="<?= e($tag->getTagName()) ?>">
                        <input type="color" name="color" aria-label="Tag color" value="<?= e(safeColor($tag->getColor())) ?>">
                        <span class="tag-chip" style="--label-color:<?= e(safeColor($tag->getColor())) ?>">#<?= e($tag->getTagName()) ?></span>
                        <span class="muted small lookup-usage-count">Active <?= $tagCounts[$tag->getIdTag()]['active'] ?? 0 ?> · Archived <?= $tagCounts[$tag->getIdTag()]['archived'] ?? 0 ?></span>
                        <button type="submit" name="action" value="update_tag" class="btn btn-sm btn-secondary">Save</button>
                        <button type="submit" formaction="settings.php" formmethod="post" name="action" value="delete_tag"
                                class="btn btn-sm btn-danger" onclick="return confirm('Delete this tag?')">Delete</button>
                    </form>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="card" style="margin:0;">
            <h2>System Reference Tables</h2>
            <p class="muted small">Fixed workflow lookup tables normalized in 3NF:</p>
            <p><strong>Priorities:</strong>
                <?= implode(', ', array_map(static fn(Priority $p): string => e($p->getPriorityLevel()), $priorities)) ?>
            </p>
            <p><strong>Statuses:</strong>
                <?= implode(', ', array_map(static fn(Status $s): string => e($s->getStatusName()), $statuses)) ?>
            </p>
        </section>
    </div>
</main>
<?php renderFooter(); ?>