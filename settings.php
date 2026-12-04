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
    $type = (string) ($_POST['type'] ?? '');
    if ($type === 'category') {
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
                <input type="hidden" name="type" value="category">
                <input type="text" name="categoryName" maxlength="50" required placeholder="e.g., Research, Internship">
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
            <ul>
                <?php foreach ($categories as $cat): ?>
                    <li><strong>#<?= $cat->getIdCategory() ?></strong> — <?= e($cat->getCategoryName()) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="card" style="margin:0;">
            <h2>Manage Tags (M:N)</h2>
            <form method="post" action="settings.php" style="display:flex; gap:0.5rem; margin-bottom:1rem;">
                <input type="hidden" name="type" value="tag">
                <input type="text" name="tagName" maxlength="50" required placeholder="e.g., Exam, Defense">
                <button type="submit" class="btn btn-primary">Add</button>
            </form>
            <div style="display:flex; flex-wrap:wrap; gap:0.5rem;">
                <?php foreach ($tags as $tag): ?>
                    <span class="tag-chip">#<?= e($tag->getTagName()) ?></span>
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