<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$testDatabase = getenv('TEST_DB_NAME');
if (getenv('APP_ENV') !== 'test' || !is_string($testDatabase) || !str_ends_with($testDatabase, '_test')) {
    fwrite(STDERR, "Tests require APP_ENV=test and TEST_DB_NAME ending in _test.\n");
    exit(2);
}
putenv('DB_NAME=' . $testDatabase);
foreach (['HOST', 'USER', 'PASS'] as $suffix) {
    $testValue = getenv('TEST_DB_' . $suffix);
    if ($testValue !== false) putenv('DB_' . $suffix . '=' . $testValue);
}

require_once __DIR__ . '/../src/Database/connect.inc.php';
require_once __DIR__ . '/../src/Repository/TaskRepository.php';
require_once __DIR__ . '/../src/Csv.php';
require_once __DIR__ . '/../src/Ics.php';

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
assertTrue(safeCsvCell('=1+1') === "'=1+1", 'CSV formula cell neutralized');
assertTrue(safeCsvCell('  @SUM(A1:A2)') === "'  @SUM(A1:A2)", 'CSV formula with leading spaces neutralized');
assertTrue(escapeIcsText("Task, title;\\\nNext") === 'Task\\, title\\;\\\\\\nNext', 'ICS text escaping');
assertTrue(str_contains(foldIcsLine(str_repeat('x', 90)), "\r\n "), 'ICS lines folded to calendar format');
$foldedUnicode = foldIcsLine(str_repeat('é', 50));
assertTrue(mb_check_encoding($foldedUnicode, 'UTF-8') && max(array_map('strlen', explode("\r\n", $foldedUnicode))) <= 75, 'ICS folding preserves UTF-8 and octet limit');

echo "\n=== 2. Integration Tests: PDO + TaskRepository ===\n";
$pdo = Database::getConnection();
$repo = new TaskRepository($pdo);

assertTrue(count($repo->getAllCategories()) >= 3, 'Categories lookup loaded');
assertTrue(count($repo->getAllPriorities()) >= 4, 'Priorities lookup loaded');
assertTrue(count($repo->getAllStatuses()) >= 3, 'Statuses lookup loaded');
assertTrue(count($repo->getAllTags()) >= 3, 'Tags lookup loaded');

$categoryId = $repo->getAllCategories()[0]->getIdCategory();
$priorityId = $repo->getAllPriorities()[0]->getIdPriority();
$tagIds = array_map(static fn(Tag $item): int => $item->getIdTag(), array_slice($repo->getAllTags(), 0, 2));
$statusIds = [];
foreach ($repo->getAllStatuses() as $status) {
    $statusIds[$status->getStatusName()] = $status->getIdStatus();
}
foreach (['Pending', 'Completed', 'Cancelled'] as $requiredStatus) {
    if (!isset($statusIds[$requiredStatus])) {
        fwrite(STDERR, "Missing required status: {$requiredStatus}. Apply schema migrations first.\n");
        exit(2);
    }
}

// Remove stale test data left by interrupted runs.
$stale = $pdo->prepare("DELETE FROM tasks WHERE titleTask IN ('__AUTO_TEST_TASK__','__AUTO_TEST_SUBTASK__','__AUTO_TEST_DEPENDENCY__','__AUTO_OVERDUE_TEST__','__AUTO_MONTHLY_TEST__')");
$stale->execute();
$pdo->exec('DELETE FROM task_recurrences WHERE NOT EXISTS (SELECT 1 FROM tasks WHERE tasks.idRecurrence=task_recurrences.idRecurrence)');
$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Baku'));
$testDueDate = $today->modify('+5 days')->format('Y-m-d');
$rangeFrom = $today->modify('-10 days')->format('Y-m-d');
$rangeTo = $today->modify('+10 days')->format('Y-m-d');
$farFuture = $today->modify('+10 years')->format('Y-m-d');

// ÃÂ¡ÃÂ¾ÃÂ·ÃÂ´ÃÂ°Ã‘â€˜ÃÂ¼ Ã‘â€šÃÂµÃ‘ÂÃ‘â€šÃÂ¾ÃÂ²Ã‘Æ’Ã‘Å½ ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡Ã‘Æ’ Ã‘ÂÃÂ¾ Ã‘ÂÃÂ²Ã‘ÂÃÂ·Ã‘Å’Ã‘Å½ Many-to-Many (Ã‘â€šÃÂµÃÂ³ÃÂ¸ 1 ÃÂ¸ 2)
$newId = $repo->createTask('__AUTO_TEST_TASK__', 'Unit test note', $testDueDate, $categoryId, $priorityId, $statusIds['Pending'], $tagIds);
assertTrue($newId > 0, "Created test task with ID={$newId}");
assertTrue($repo->getUpcomingTasks(10, ['date_from' => $farFuture]) === [], 'Upcoming table obeys Dashboard date filters');
$overdueId = $repo->createTask('__AUTO_OVERDUE_TEST__', null, $today->modify('-5 days')->format('Y-m-d'), $categoryId, $priorityId, $statusIds['Pending']);
assertTrue(count($repo->getOverdueTasks(10)) >= 1, 'Overdue table includes overdue task');
assertTrue($repo->getOverdueTasks(10, ['date_from' => $farFuture]) === [], 'Overdue table obeys Dashboard date filters');

// ÃÅ¸ÃÂ¾ÃÂ¸Ã‘ÂÃÂº ÃÂ¸ Ã‘â€žÃÂ¸ÃÂ»Ã‘Å’Ã‘â€šÃ‘â‚¬ÃÂ°Ã‘â€ ÃÂ¸Ã‘Â ÃÂ¿ÃÂ¾ Ã‘â€šÃÂµÃÂ³Ã‘Æ’
$found = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'idTag' => $tagIds[1]]);
assertTrue(count($found) === 1 && count($found[0]->getTags()) === 2, 'Filtered by search + M:N tag');
$filteredStats = $repo->getDashboardStats(
    $rangeFrom,
    $rangeTo,
    ['category' => $categoryId, 'priority' => $priorityId, 'tag' => $tagIds[1], 'date_from' => $rangeFrom, 'date_to' => $rangeTo]
);
assertTrue((int) $filteredStats['summary']['totalTasks'] >= 1, 'Dashboard aggregation accepts combined filters');
assertTrue(is_array($repo->getTagDistribution(['category' => $categoryId, 'date_from' => $rangeFrom, 'date_to' => $rangeTo])), 'Tag distribution accepts dashboard date filters');
assertTrue($repo->getTagDistribution(['date_from' => $farFuture, 'date_to' => $farFuture]) === [], 'Tag distribution obeys dashboard date filters');

$completedUpdate = new Task($newId, '__AUTO_TEST_TASK__', 'Unit test note', $testDueDate, $categoryId, $priorityId, $statusIds['Completed'], 'University', 'Urgent', 'Completed', [], false, null, null, 5);
assertTrue($repo->update($completedUpdate, [1, 2]), 'Updated full task with Completed status');
$_fullUpdated = $repo->findById($newId);
assertTrue($_fullUpdated !== null && $_fullUpdated->getProgress() === 100, 'Full update synchronizes Completed progress');

// ÃÅ¾ÃÂ±ÃÂ½ÃÂ¾ÃÂ²ÃÂ»ÃÂµÃÂ½ÃÂ¸ÃÂµ Ã‘ÂÃ‘â€šÃÂ°Ã‘â€šÃ‘Æ’Ã‘ÂÃÂ° ÃÂ½ÃÂ° Completed (idStatus = 3)
$updated = $repo->updateStatus($newId, $statusIds['Completed']);
assertTrue($updated === true, 'Updated status to Completed');
$_completed = $repo->findById($newId);
assertTrue($_completed !== null && $_completed->getProgress() === 100, 'Completed status synchronizes progress to 100');
assertTrue($repo->updateStatus($newId, $statusIds['Pending']), 'Moved completed task back to Pending');
$_pending = $repo->findById($newId);
assertTrue($_pending !== null && $_pending->getProgress() === 99, 'Pending status removes 100 percent progress');

$subtaskId = $repo->createSubtask($newId, '__AUTO_TEST_SUBTASK__');
assertTrue($subtaskId > 0 && count($repo->getSubtasks($newId)) === 1, 'Created and listed subtask');
$dependencyTaskId = $repo->createTask('__AUTO_TEST_DEPENDENCY__', null, null, $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->addTaskDependency($newId, $dependencyTaskId), 'Added task dependency');
assertTrue(count($repo->getTaskDependencies($newId)) === 1, 'Listed task dependency');
assertTrue(!$repo->addTaskDependency($dependencyTaskId, $newId), 'Rejected cyclic task dependency');
assertTrue(!$repo->updateStatus($newId, $statusIds['Completed']), 'Blocked completion while dependency is incomplete');
$blockedUpdate = new Task($newId, '__AUTO_TEST_TASK__', 'Unit test note', '2026-12-25', $categoryId, $priorityId, $statusIds['Completed'], progress: 5);
assertTrue(!$repo->update($blockedUpdate, $tagIds), 'Full edit cannot bypass incomplete dependencies');
assertTrue($repo->updateStatus($dependencyTaskId, $statusIds['Completed']), 'Completed prerequisite task');

assertTrue($repo->configureRecurrence($newId, 'daily', 2, '2027-01-15'), 'Configured recurring schedule');
assertTrue($repo->updateStatus($newId, $statusIds['Completed']), 'Completed recurring task');
$recurrence = $repo->getRecurrence($newId);
assertTrue($recurrence !== null && $recurrence['nextDueDate'] === $today->modify('+9 days')->format('Y-m-d'), 'Generated next recurring occurrence');
$occurrenceTagCount = $pdo->prepare('SELECT COUNT(*) FROM tasks_tags tt JOIN tasks t ON t.idTask=tt.idTask WHERE t.idRecurrence=:series AND t.idTask<>:template');
$occurrenceTagCount->execute([':series' => $recurrence['idRecurrence'], ':template' => $newId]);
assertTrue((int) $occurrenceTagCount->fetchColumn() === count($tagIds), 'Recurring occurrence inherits task tags');
$seriesCount = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idRecurrence=:id');
$seriesCount->execute([':id' => $recurrence['idRecurrence']]);
assertTrue($repo->updateStatus($newId, $statusIds['Completed']), 'Repeated completion request is accepted');
$seriesCountAfterRepeat = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idRecurrence=:id');
$seriesCountAfterRepeat->execute([':id' => $recurrence['idRecurrence']]);
assertTrue((int) $seriesCountAfterRepeat->fetchColumn() === 2, 'Repeated completion does not duplicate recurrence occurrence');

$monthlyId = $repo->createTask('__AUTO_MONTHLY_TEST__', null, '2027-01-31', $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->configureRecurrence($monthlyId, 'monthly', 1, '2027-03-31'), 'Configured month-end recurrence');
assertTrue($repo->updateStatus($monthlyId, $statusIds['Completed']), 'Completed month-end recurring task');
$monthlyRecurrence = $repo->getRecurrence($monthlyId);
assertTrue($monthlyRecurrence !== null && $monthlyRecurrence['nextDueDate'] === '2027-03-31', 'Month-end recurrence preserves its anchor day');

assertTrue($repo->updateStatus($newId, $statusIds['Cancelled']), 'Moved test task to Cancelled');
$_cancelled = $repo->findById($newId);
assertTrue($_cancelled !== null && $_cancelled->getProgress() === 0, 'Cancelled status synchronizes progress to 0');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ°, Ã‘â€¡Ã‘â€šÃÂ¾ ÃÂ±ÃÂµÃÂ· showCompleted ÃÂ·ÃÂ°ÃÂ²ÃÂµÃ‘â‚¬Ã‘Ë†Ã‘â€˜ÃÂ½ÃÂ½ÃÂ°Ã‘Â ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡ÃÂ° Ã‘ÂÃÂºÃ‘â‚¬Ã‘â€¹Ã‘â€šÃÂ°
$hiddenWhenActiveOnly = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => false]);
assertTrue(count(array_filter($hiddenWhenActiveOnly, static fn(Task $item): bool => $item->getStatusName() === 'Cancelled')) === 1, 'Cancelled test task remains excluded from Completed view');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ°, Ã‘â€¡Ã‘â€šÃÂ¾ Ã‘ÂÃÂ¾ showCompleted=true ÃÂ¾ÃÂ½ÃÂ° ÃÂ²ÃÂ¸ÃÂ´ÃÂ½ÃÂ°
$visibleWhenIncluded = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => true]);
assertTrue(count(array_filter($visibleWhenIncluded, static fn(Task $item): bool => $item->getStatusName() === 'Cancelled')) === 1, 'Cancelled task remains visible');

assertTrue($repo->countAll(['search' => '__AUTO_TEST_TASK__']) === count($repo->findAll(['search' => '__AUTO_TEST_TASK__'])), 'SQL count matches filtered task count');
$assertActiveHardDelete = $repo->permanentlyDeleteTask($newId);
assertTrue(!$assertActiveHardDelete, 'Permanent delete requires task to be in Trash');
$page = $repo->findAll(['search' => '__AUTO_TEST_TASK__', 'limit' => 1, 'offset' => 0]);
assertTrue(count($page) === 1, 'SQL pagination returns requested page');
assertTrue($repo->softDelete($newId), 'Moved task to Trash');
assertTrue(count(array_filter($repo->findAll(['search' => '__AUTO_TEST_TASK__']), static fn(Task $item): bool => $item->getIdTask() === $newId)) === 0, 'Trash excludes deleted tasks from normal list');
assertTrue(count($repo->findAll(['view' => 'trash', 'search' => '__AUTO_TEST_TASK__'])) === 1, 'Trash view includes deleted task');
assertTrue($repo->restoreDeleted($newId), 'Restored task from Trash');

// ÃÅ¸Ã‘â‚¬ÃÂ¾ÃÂ²ÃÂµÃ‘â‚¬ÃÂºÃÂ° ÃÂ·ÃÂ°Ã‘â€°ÃÂ¸Ã‘â€šÃ‘â€¹ ÃÂ¾Ã‘â€š SQL-ÃÂ¸ÃÂ½Ã‘Å ÃÂµÃÂºÃ‘â€ ÃÂ¸ÃÂ¸ Ã‘â€¡ÃÂµÃ‘â‚¬ÃÂµÃÂ· ÃÂ¿ÃÂ¾ÃÂ´ÃÂ³ÃÂ¾Ã‘â€šÃÂ¾ÃÂ²ÃÂ»ÃÂµÃÂ½ÃÂ½Ã‘â€¹ÃÂµ ÃÂ²Ã‘â€¹Ã‘â‚¬ÃÂ°ÃÂ¶ÃÂµÃÂ½ÃÂ¸Ã‘Â
$sqli = $repo->findFilteredTasks(['search' => "' OR '1'='1"]);
assertTrue(count($sqli) === 0, 'SQL injection payload safely neutralized');

// ÃÂ£ÃÂ´ÃÂ°ÃÂ»ÃÂµÃÂ½ÃÂ¸ÃÂµ Ã‘â€šÃÂµÃ‘ÂÃ‘â€šÃÂ¾ÃÂ²ÃÂ¾ÃÂ¹ ÃÂ·ÃÂ°ÃÂ´ÃÂ°Ã‘â€¡ÃÂ¸ (ÃÂ¸ ÃÂºÃÂ°Ã‘ÂÃÂºÃÂ°ÃÂ´ÃÂ½ÃÂ°Ã‘Â ÃÂ¾Ã‘â€¡ÃÂ¸Ã‘ÂÃ‘â€šÃÂºÃÂ° tasks_tags)
$recurrenceId = $pdo->prepare('SELECT idRecurrence FROM tasks WHERE idTask=:id');
$recurrenceId->execute([':id' => $newId]);
$seriesId = $recurrenceId->fetchColumn();
if ($seriesId !== false) {
    $occurrenceIds = $pdo->prepare('SELECT idTask FROM tasks WHERE idRecurrence=:series AND idTask<>:task');
    $occurrenceIds->execute([':series' => $seriesId, ':task' => $newId]);
    foreach ($occurrenceIds->fetchAll(PDO::FETCH_COLUMN) as $occurrenceId) {
        $repo->softDelete((int) $occurrenceId);
        $repo->permanentlyDeleteTask((int) $occurrenceId);
    }
}
$repo->softDelete($newId);
$deleted = $repo->permanentlyDeleteTask($newId);
assertTrue($deleted === true, 'Deleted test task cleanly');
$repo->softDelete($subtaskId);
$repo->permanentlyDeleteTask($subtaskId);
$repo->softDelete($dependencyTaskId);
$repo->permanentlyDeleteTask($dependencyTaskId);
$repo->softDelete($overdueId);
$repo->permanentlyDeleteTask($overdueId);
$monthlySeries = $pdo->prepare('SELECT idRecurrence FROM tasks WHERE idTask=:id');
$monthlySeries->execute([':id' => $monthlyId]);
$monthlySeriesId = $monthlySeries->fetchColumn();
if ($monthlySeriesId !== false) {
    $monthlyOccurrences = $pdo->prepare('SELECT idTask FROM tasks WHERE idRecurrence=:series AND idTask<>:task');
    $monthlyOccurrences->execute([':series' => $monthlySeriesId, ':task' => $monthlyId]);
    foreach ($monthlyOccurrences->fetchAll(PDO::FETCH_COLUMN) as $occurrenceId) {
        $repo->softDelete((int) $occurrenceId);
        $repo->permanentlyDeleteTask((int) $occurrenceId);
    }
}
$repo->softDelete($monthlyId);
$repo->permanentlyDeleteTask($monthlyId);

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);