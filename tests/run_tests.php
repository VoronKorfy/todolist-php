<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database/connect.inc.php';
require_once __DIR__ . '/../src/Repository/TaskRepository.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $testName): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$testName}\n";
    } else {
        $failed++;
        echo "[FAIL] {$testName}\n";
    }
}

echo "=== 1. Unit Tests: Entity Classes ===\n";
$cat  = new Category(1, 'University');
$prio = new Priority(4, 'Urgent');
$stat = new Status(1, 'Pending');
$tag  = new Tag(2, 'UFAZ');
$task = new Task(10, 'Test Task', 'Desc', '2026-12-31', 1, 4, 1, 'University', 'Urgent', 'Pending', [$tag]);

assertTrue($cat->getIdCategory() === 1 && $cat->getCategoryName() === 'University', 'Category getters');
assertTrue($prio->getIdPriority() === 4 && $prio->getPriorityLevel() === 'Urgent', 'Priority getters');
assertTrue($stat->getIdStatus() === 1 && $stat->getStatusName() === 'Pending', 'Status getters');
assertTrue($tag->getIdTag() === 2 && $tag->getTagName() === 'UFAZ', 'Tag getters');
assertTrue($task->getTitleTask() === 'Test Task' && count($task->getTags()) === 1, 'Task entity with Tag array');

echo "\n=== 2. Integration Tests: PDO + TaskRepository ===\n";
$pdo = Database::getConnection();
$repo = new TaskRepository($pdo);

assertTrue(count($repo->getAllCategories()) >= 3, 'Categories lookup loaded');
assertTrue(count($repo->getAllPriorities()) >= 4, 'Priorities lookup loaded');
assertTrue(count($repo->getAllStatuses()) >= 3, 'Statuses lookup loaded');
assertTrue(count($repo->getAllTags()) >= 3, 'Tags lookup loaded');

// Remove stale test data left by interrupted runs.
$stale = $pdo->prepare("DELETE FROM tasks WHERE titleTask = '__AUTO_TEST_TASK__'");
$stale->execute();

// ÃÂ¡ÃÂ¾ÃÂ·ÃÂ´ÃÂ°Ã‘â€˜ÃÂ¼ Ã‘â€šÃÂµÃ‘ÂÃ‘â€šÃÂ¾ÃÂ²Ã‘Æ’Ã‘Å½ ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡Ã‘Æ’ Ã‘ÂÃÂ¾ Ã‘ÂÃÂ²Ã‘ÂÃÂ·Ã‘Å’Ã‘Å½ Many-to-Many (Ã‘â€šÃÂµÃÂ³ÃÂ¸ 1 ÃÂ¸ 2)
$newId = $repo->createTask('__AUTO_TEST_TASK__', 'Unit test note', '2026-12-25', 1, 4, 1, [1, 2]);
assertTrue($newId > 0, "Created test task with ID={$newId}");

// ÃÅ¸ÃÂ¾ÃÂ¸Ã‘ÂÃÂº ÃÂ¸ Ã‘â€žÃÂ¸ÃÂ»Ã‘Å’Ã‘â€šÃ‘â‚¬ÃÂ°Ã‘â€ ÃÂ¸Ã‘Â ÃÂ¿ÃÂ¾ Ã‘â€šÃÂµÃÂ³Ã‘Æ’
$found = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'idTag' => 2]);
assertTrue(count($found) === 1 && count($found[0]->getTags()) === 2, 'Filtered by search + M:N tag');

$completedUpdate = new Task($newId, '__AUTO_TEST_TASK__', 'Unit test note', '2026-12-25', 1, 4, 3, 'University', 'Urgent', 'Completed', [], false, null, null, 5);
assertTrue($repo->update($completedUpdate, [1, 2]), 'Updated full task with Completed status');
$_fullUpdated = $repo->findById($newId);
assertTrue($_fullUpdated !== null && $_fullUpdated->getProgress() === 100, 'Full update synchronizes Completed progress');

// ÃÅ¾ÃÂ±ÃÂ½ÃÂ¾ÃÂ²ÃÂ»ÃÂµÃÂ½ÃÂ¸ÃÂµ Ã‘ÂÃ‘â€šÃÂ°Ã‘â€šÃ‘Æ’Ã‘ÂÃÂ° ÃÂ½ÃÂ° Completed (idStatus = 3)
$updated = $repo->updateStatus($newId, 3);
assertTrue($updated === true, 'Updated status to Completed');
$_completed = $repo->findById($newId);
assertTrue($_completed !== null && $_completed->getProgress() === 100, 'Completed status synchronizes progress to 100');
assertTrue($repo->updateStatus($newId, 1), 'Moved completed task back to Pending');
$_pending = $repo->findById($newId);
assertTrue($_pending !== null && $_pending->getProgress() === 99, 'Pending status removes 100 percent progress');
assertTrue($repo->updateStatus($newId, 4), 'Moved test task to Cancelled');
$_cancelled = $repo->findById($newId);
assertTrue($_cancelled !== null && $_cancelled->getProgress() === 0, 'Cancelled status synchronizes progress to 0');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ°, Ã‘â€¡Ã‘â€šÃÂ¾ ÃÂ±ÃÂµÃÂ· showCompleted ÃÂ·ÃÂ°ÃÂ²ÃÂµÃ‘â‚¬Ã‘Ë†Ã‘â€˜ÃÂ½ÃÂ½ÃÂ°Ã‘Â ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡ÃÂ° Ã‘ÂÃÂºÃ‘â‚¬Ã‘â€¹Ã‘â€šÃÂ°
$hiddenWhenActiveOnly = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => false]);
assertTrue(count($hiddenWhenActiveOnly) === 1, 'Cancelled test task remains excluded from Completed view');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ°, Ã‘â€¡Ã‘â€šÃÂ¾ Ã‘ÂÃÂ¾ showCompleted=true ÃÂ¾ÃÂ½ÃÂ° ÃÂ²ÃÂ¸ÃÂ´ÃÂ½ÃÂ°
$visibleWhenIncluded = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => true]);
assertTrue(count($visibleWhenIncluded) === 1 && $visibleWhenIncluded[0]->getStatusName() === 'Cancelled', 'Cancelled task remains visible');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ° ÃÂ·ÃÂ°Ã‘â€°ÃÂ¸Ã‘â€šÃ‘â€¹ ÃÂ¾Ã‘â€š SQL-ÃÂ¸ÃÂ½Ã‘Å ÃÂµÃÂºÃ‘â€ ÃÂ¸ÃÂ¸ Ã‘â€¡ÃÂµÃ‘â‚¬ÃÂµÃÂ· ÃÂ¿ÃÂ¾ÃÂ´ÃÂ³ÃÂ¾Ã‘â€šÃÂ¾ÃÂ²ÃÂ»ÃÂµÃÂ½ÃÂ½Ã‘â€¹ÃÂµ ÃÂ²Ã‘â€¹Ã‘â‚¬ÃÂ°ÃÂ¶ÃÂµÃÂ½ÃÂ¸Ã‘Â
$sqli = $repo->findFilteredTasks(['search' => "' OR '1'='1"]);
assertTrue(count($sqli) === 0, 'SQL injection payload safely neutralized');

// ÃÂ£ÃÂ´ÃÂ°ÃÂ»ÃÂµÃÂ½ÃÂ¸ÃÂµ Ã‘â€šÃÂµÃ‘ÂÃ‘â€šÃÂ¾ÃÂ²ÃÂ¾ÃÂ¹ ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡ÃÂ¸ (ÃÂ¸ ÃÂºÃÂ°Ã‘ÂÃÂºÃÂ°ÃÂ´ÃÂ½ÃÂ°Ã‘Â ÃÂ¾Ã‘â€¡ÃÂ¸Ã‘ÂÃ‘â€šÃÂºÃÂ° tasks_tags)
$deleted = $repo->deleteTask($newId);
assertTrue($deleted === true, 'Deleted test task cleanly');

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);