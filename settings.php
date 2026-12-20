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
        if ($lookupRepo->updateCategory($id, $name)) {
            Session::setFlash('success', 'Category updated.');
        } else {
            Session::setFlash('error', 'Category could not be updated.');
        }
    } elseif ($action === 'delete_category' && $id > 0) {
        if ($lookupRepo->deleteCategory($id)) {
            Session::setFlash('success', 'Category deleted.');
        } else {
            Session::setFlash('error', 'Category is in use or could not be deleted.');
        }
    } elseif ($action === 'update_tag' && $id > 0) {
        $name = trim((string) ($_POST['tagName'] ?? ''));
        if ($lookupRepo->updateTag($id, $name)) {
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
        if ($name !== '' && $lookupRepo->createCategory($name)) {
            Session::setFlash('success', 'Category "' . $name . '" added.');
        } else {
            Session::setFlash('error', 'Category already exists or is empty.');
        }
    } elseif ($type === 'tag') {
        $name = trim((string) ($_POST['tagName'] ?? ''));
        if ($name !== '' && $lookupRepo->createTag($name)) {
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
$priorities = $lookupRepo->getAllPriorities();
$statuses   = $lookupRepo->getAllStatuses();
$dueAlerts  = $taskRepo->getDueNotifications(3);
$flash      = Session::getFlash();

renderHeader('Categories & Tags', 'settings.php', $dueAlerts);
?>
<main class="container">
    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-error' : 'alert-success' ?>">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:1.5rem;">
        <section class="card" style="margin:0;">
            <h2>Manage Categories (1:N)</h2>
            <form method="post" action="settings.php" style="display:flex; gap:0.5rem; margin-bottom:1rem;">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="type" value="category">
                <input type="text" name="categoryName" aria-label="New category name" maxlength="50" required placeholder="e.g., Research, Internship">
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
                            <button type="submit" class="btn btn-sm btn-secondary">Save</button>
                        </form>
                        <form method="post" action="settings.php" onsubmit="return confirm('Delete this category?');">
                            <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                            <input type="hidden" name="action" value="delete_category">
                            <input type="hidden" name="id" value="<?= $cat->getIdCategory() ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card" style="margin:0;">
            <h2>Manage Tags (M:N)</h2>
            <form method="post" action="settings.php" style="display:flex; gap:0.5rem; margin-bottom:1rem;">
                <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                <input type="hidden" name="type" value="tag">
                <input type="text" name="tagName" aria-label="New tag name" maxlength="50" required placeholder="e.g., Exam, Defense">
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
            <div style="display:flex; flex-wrap:wrap; gap:0.5rem;">
                <?php foreach ($tags as $tag): ?>
                    <form method="post" action="settings.php" class="tag-crud-form">
                        <input type="hidden" name="_csrf" value="<?= e(Session::csrfToken()) ?>">
                        <input type="hidden" name="id" value="<?= $tag->getIdTag() ?>">
                        <input type="text" name="tagName" aria-label="Tag name" maxlength="50" required value="<?= e($tag->getTagName()) ?>">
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