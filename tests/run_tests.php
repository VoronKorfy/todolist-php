<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ob_start();

require_once __DIR__ . '/../src/Database/connect.inc.php';
require_once __DIR__ . '/../src/Repository/TaskRepository.php';
require_once __DIR__ . '/../src/Repository/LookupRepository.php';
require_once __DIR__ . '/../src/Csv.php';
require_once __DIR__ . '/../src/Ics.php';
require_once __DIR__ . '/../src/Session.php';
require_once __DIR__ . '/../src/Layout.php';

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
assertTrue($cat->getColor() === '#64748b' && $tag->getColor() === '#64748b', 'Lookup colors have a safe default');
$coloredTask = new Task(9, 'Colored', null, null, 1, 1, 1, difficulty: 'Hard', categoryColor: '#123456');
assertTrue($coloredTask->getDifficulty() === 'Hard' && $coloredTask->getCategoryColor() === '#123456', 'Task exposes difficulty and category color');
assertTrue(safeColor('#12aBcF') === '#12aBcF' && safeColor('red;display:none') === '#64748b', 'CSS colors are restricted to safe hex values');
assertTrue($task->getTitleTask() === 'Test Task' && count($task->getTags()) === 1, 'Task entity with Tag array');
assertTrue($task->getProgress() === 0 && !$task->isArchived() && !$task->isDeleted(), 'Task defaults are active and incomplete');
$todayForUnitTests = new DateTimeImmutable('today', new DateTimeZone('Asia/Baku'));
$yesterdayForUnitTests = $todayForUnitTests->modify('-1 day')->format('Y-m-d');
$tomorrowForUnitTests = $todayForUnitTests->modify('+1 day')->format('Y-m-d');
assertTrue(relativeDueDate($todayForUnitTests->format('Y-m-d')) === 'today', 'Relative due date uses Baku today');
assertTrue(relativeDueDate($yesterdayForUnitTests) === 'yesterday', 'Relative due date formats yesterday in PHP');
assertTrue(relativeDueDate($tomorrowForUnitTests) === 'tomorrow', 'Relative due date formats tomorrow in PHP');
assertTrue(relativeDueDate(null) === '', 'Missing due date has no relative label');
assertTrue(relativeDueDate('2026-02-31') === '', 'Invalid due date has no relative label');
$yesterday = $todayForUnitTests->modify('-1 day')->format('Y-m-d');
$today = $todayForUnitTests->format('Y-m-d');
$tomorrow = $todayForUnitTests->modify('+1 day')->format('Y-m-d');
assertTrue((new Task(11, 'Past', null, $yesterday, 1, 1, 1, statusName: 'Pending'))->isOverdue(), 'Pending task before today is overdue');
assertTrue(!(new Task(12, 'Today', null, $today, 1, 1, 1, statusName: 'Pending'))->isOverdue(), 'Task due today is not overdue');
assertTrue(!(new Task(13, 'Future', null, $tomorrow, 1, 1, 1, statusName: 'Pending'))->isOverdue(), 'Future task is not overdue');
assertTrue(!(new Task(14, 'No due date', null, null, 1, 1, 1, statusName: 'Pending'))->isOverdue(), 'Task without deadline is not overdue');
assertTrue(!(new Task(15, 'Completed', null, $yesterday, 1, 1, 3, statusName: 'Completed'))->isOverdue(), 'Completed task is not overdue');
assertTrue(!(new Task(16, 'Cancelled', null, $yesterday, 1, 1, 4, statusName: 'Cancelled'))->isOverdue(), 'Cancelled task is not overdue');
assertTrue(safeCsvCell('=1+1') === "'=1+1", 'CSV formula cell neutralized');
assertTrue(safeCsvCell('  @SUM(A1:A2)') === "'  @SUM(A1:A2)", 'CSV formula with leading spaces neutralized');
assertTrue(safeCsvCell('+1+1') === "'+1+1" && safeCsvCell('-1+1') === "'-1+1", 'CSV plus/minus formulas neutralized');
assertTrue(safeCsvCell('plain text') === 'plain text', 'Safe CSV text remains unchanged');
$csvOutput = fopen('php://temp', 'w+');
writeCsvRow($csvOutput, ['Title', 'Description']);
writeCsvRow($csvOutput, ['=1+1', 'notes; with delimiter']);
rewind($csvOutput);
$csvHeader = fgetcsv($csvOutput, 0, ';', '"', '\\');
$csvData = fgetcsv($csvOutput, 0, ';', '"', '\\');
$csvHasOnlyExpectedRows = fgetcsv($csvOutput, 0, ';', '"', '\\') === false;
fclose($csvOutput);
assertTrue(
    $csvHeader === ['Title', 'Description']
        && $csvData === ["'=1+1", 'notes; with delimiter']
        && $csvHasOnlyExpectedRows,
    'CSV rows use semicolon delimiters and formula-safe cells'
);
assertTrue(escapeIcsText("Task, title;\\\nNext") === 'Task\\, title\\;\\\\\\nNext', 'ICS text escaping');
assertTrue(escapeIcsText("CR\rOnly") === 'CR\\nOnly', 'ICS carriage returns are escaped');
assertTrue(str_contains(foldIcsLine(str_repeat('x', 90)), "\r\n "), 'ICS lines folded to calendar format');
$foldedUnicode = foldIcsLine(str_repeat('é', 50));
assertTrue(mb_check_encoding($foldedUnicode, 'UTF-8') && max(array_map('strlen', explode("\r\n", $foldedUnicode))) <= 75, 'ICS folding preserves UTF-8 and octet limit');

putenv('APP_ACCESS_PASSWORD=');
$_SERVER['HTTPS'] = '';
$_SERVER['SERVER_PORT'] = '';
Session::start();
$csrfToken = Session::csrfToken();
assertTrue((bool) preg_match('/^[a-f0-9]{64}$/', $csrfToken), 'CSRF token is 256-bit hex');
$_POST = [];
assertTrue(!Session::verifyCsrf(), 'Missing CSRF token is rejected');
$_POST['_csrf'] = str_repeat('0', 64);
assertTrue(!Session::verifyCsrf(), 'Incorrect CSRF token is rejected');
$_POST['_csrf'] = $csrfToken;
assertTrue(Session::verifyCsrf(), 'Valid CSRF token is accepted');
Session::setFlash('success', 'One-time message');
assertTrue(Session::getFlash() === ['type' => 'success', 'message' => 'One-time message'], 'Flash message is returned');
assertTrue(Session::getFlash() === null, 'Flash message is consumed once');
Session::saveFilters(['status' => '2']);
assertTrue(Session::getFilters() === ['status' => '2'], 'List filters persist in session');
Session::clearFilters();
assertTrue(Session::getFilters() === [], 'List filters can be cleared');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

if (in_array('--unit-only', $argv, true)) {
    echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
    exit($failed > 0 ? 1 : 0);
}

$testDatabase = getenv('TEST_DB_NAME');
$testHost = getenv('TEST_DB_HOST');
$testUser = getenv('TEST_DB_USER');
$testPassword = getenv('TEST_DB_PASS');
if (
    getenv('APP_ENV') !== 'test'
    || !is_string($testDatabase)
    || !str_ends_with($testDatabase, '_test')
    || !is_string($testHost)
    || $testHost === ''
    || !is_string($testUser)
    || $testUser === ''
    || $testPassword === false
) {
    fwrite(STDERR, "Integration tests require APP_ENV=test and explicit TEST_DB_HOST, TEST_DB_NAME ending in _test, TEST_DB_USER, and TEST_DB_PASS values.\n");
    exit(2);
}
putenv('DB_HOST=' . $testHost);
putenv('DB_NAME=' . $testDatabase);
putenv('DB_USER=' . $testUser);
putenv('DB_PASS=' . $testPassword);

echo "\n=== 2. Integration Tests: PDO + TaskRepository ===\n";
$pdo = Database::getConnection();
$repo = new TaskRepository($pdo);

$fetchModeRow = $pdo->query('SELECT 1 AS marker')->fetch();
assertTrue(is_array($fetchModeRow) && array_key_exists('marker', $fetchModeRow), 'PDO defaults to associative fetch mode');
$positionalStmt = $pdo->prepare('SELECT ? + ?');
$positionalStmt->execute([2, 3]);
assertTrue((int) $positionalStmt->fetchColumn() === 5, 'Positional placeholders bind values safely');
$boundValue = 4;
$boundStmt = $pdo->prepare('SELECT :value');
$boundStmt->bindParam(':value', $boundValue, PDO::PARAM_INT);
$boundStmt->execute();
assertTrue((int) $boundStmt->fetchColumn() === 4, 'bindParam uses the variable value at execute time');
$boundValue = 7;
$boundStmt->execute();
assertTrue((int) $boundStmt->fetchColumn() === 7, 'bindParam observes updated variable values');

assertTrue(count($repo->getAllCategories()) >= 3, 'Categories lookup loaded');
assertTrue(count($repo->getAllPriorities()) >= 4, 'Priorities lookup loaded');
assertTrue(count($repo->getAllStatuses()) >= 3, 'Statuses lookup loaded');
assertTrue(count($repo->getAllTags()) >= 3, 'Tags lookup loaded');
$lookupRepo = new LookupRepository($pdo);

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
$stale = $pdo->prepare("DELETE FROM tasks WHERE titleTask IN ('__AUTO_TEST_TASK__','__AUTO_TEST_SUBTASK__','__AUTO_TEST_DEPENDENCY__','__AUTO_OVERDUE_TEST__','__AUTO_SOON_TEST__','__AUTO_MONTHLY_TEST__','__AUTO_YEARLY_TEST__','__AUTO_LOOKUP_TEST__','__AUTO_TAG_ARCHIVE_TEST__','__AUTO_DIFFICULTY_TEST__')");
$stale->execute();
$pdo->exec('DELETE FROM task_recurrences WHERE NOT EXISTS (SELECT 1 FROM tasks WHERE tasks.idRecurrence=task_recurrences.idRecurrence)');
$pdo->exec("DELETE FROM categories WHERE categoryName LIKE '__AUTO_TEST_CATEGORY_%' AND idCategory NOT IN (SELECT idCategory FROM tasks)");
$pdo->exec("DELETE FROM tags WHERE tagName LIKE '__AUTO_TEST_TAG_%'");

$lookupSuffix = bin2hex(random_bytes(5));
$categoryName = '__AUTO_TEST_CATEGORY_' . $lookupSuffix;
$renamedCategory = $categoryName . '_RENAMED';
$tagName = '__AUTO_TEST_TAG_' . $lookupSuffix;
$renamedTag = $tagName . '_RENAMED';
assertTrue($lookupRepo->createCategory(' ' . $categoryName . ' '), 'Category names are trimmed on create');
assertTrue(!$lookupRepo->createCategory(strtolower($categoryName)), 'Duplicate categories are rejected case-insensitively');
assertTrue(!$lookupRepo->createCategory(''), 'Empty category names are rejected');
assertTrue(!$lookupRepo->createCategory(str_repeat('x', 51)), 'Overlong category names are rejected');
assertTrue(!$lookupRepo->createCategory('__AUTO_BAD_COLOR__', 'red'), 'Invalid category colors are rejected');
$createdCategoryStmt = $pdo->prepare('SELECT idCategory FROM categories WHERE categoryName=:name');
$createdCategoryStmt->execute([':name' => $categoryName]);
$testCategoryId = (int) $createdCategoryStmt->fetchColumn();
assertTrue($testCategoryId > 0, 'Created category can be retrieved');
assertTrue($lookupRepo->updateCategory($testCategoryId, $renamedCategory, '#123456'), 'Category can be renamed and colored');
assertTrue($lookupRepo->updateCategory($testCategoryId, $renamedCategory), 'Unchanged category update succeeds');
assertTrue(!$lookupRepo->updateCategory($testCategoryId, 'University'), 'Category rename rejects duplicate names');
assertTrue(!$lookupRepo->updateCategory(0, $renamedCategory), 'Invalid category IDs are rejected');
assertTrue(!$lookupRepo->updateCategory($testCategoryId, $renamedCategory, 'url(javascript:alert(1))'), 'Invalid category colors are rejected on update');

assertTrue($lookupRepo->createTag('#' . $tagName, '#abcdef'), 'Tag names normalize a leading hash and retain color');
assertTrue(!$lookupRepo->createTag('__AUTO_BAD_COLOR__', 'currentColor'), 'Invalid tag colors are rejected');
assertTrue(!$lookupRepo->createTag($tagName), 'Duplicate tags are rejected');
assertTrue(!$lookupRepo->createTag(strtoupper($tagName)), 'Duplicate tags are rejected case-insensitively');
assertTrue(!$lookupRepo->createTag('###'), 'Hash-only tag names are rejected');
assertTrue(!$lookupRepo->createTag(str_repeat('x', 51)), 'Overlong tag names are rejected');
$createdTagStmt = $pdo->prepare('SELECT idTag FROM tags WHERE tagName=:name');
$createdTagStmt->execute([':name' => $tagName]);
$testTagId = (int) $createdTagStmt->fetchColumn();
assertTrue($testTagId > 0, 'Created tag can be retrieved');
assertTrue($lookupRepo->updateTag($testTagId, '#' . $renamedTag, '#abcdef'), 'Tag can be renamed, normalized, and colored');
assertTrue($lookupRepo->updateTag($testTagId, $renamedTag), 'Unchanged tag update succeeds');
assertTrue(!$lookupRepo->updateTag($testTagId, 'Urgent'), 'Tag rename rejects duplicate names');
assertTrue(!$lookupRepo->updateTag(0, $renamedTag), 'Invalid tag IDs are rejected');

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Baku'));
$testDueDate = $today->modify('+5 days')->format('Y-m-d');
$soonDueDate = $today->modify('+1 day')->format('Y-m-d');
$rangeFrom = $today->modify('-10 days')->format('Y-m-d');
$rangeTo = $today->modify('+10 days')->format('Y-m-d');
$farFuture = $today->modify('+10 years')->format('Y-m-d');

// Create a test task with its many-to-many tags.
$newId = $repo->createTask('__AUTO_TEST_TASK__', 'Unit test note', $testDueDate, $categoryId, $priorityId, $statusIds['Pending'], $tagIds);
assertTrue($newId > 0, "Created test task with ID={$newId}");
assertTrue($repo->findById($newId)?->getDifficulty() === 'Medium', 'Existing task creation defaults to Medium difficulty');
$difficultyId = $repo->createTask('__AUTO_DIFFICULTY_TEST__', null, $today->format('Y-m-d'), $categoryId, $priorityId, $statusIds['Pending'], [], 0, false, null, 'Hard');
assertTrue($repo->findById($difficultyId)?->getDifficulty() === 'Hard', 'Task repository persists allowed difficulty');
assertTrue(in_array($difficultyId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getCalendarTasks($today->format('Y-m-d'), $today->format('Y-m-d'))), true), 'Calendar query returns tasks for the requested date');
$todayGroups = $repo->getTodayGroups($today->format('Y-m-d'));
assertTrue(in_array($difficultyId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $todayGroups['today']), true), 'Today query groups due-today tasks');
$repo->softDelete($difficultyId);
assertTrue($repo->permanentlyDeleteTask($difficultyId), 'Difficulty test task can be cleaned up');
$distributionTagStmt = $pdo->prepare('SELECT tagName FROM tags WHERE idTag=:idTag');
$distributionTagStmt->execute([':idTag' => $tagIds[1]]);
$distributionTagName = (string) $distributionTagStmt->fetchColumn();
$activeTagCount = static function () use ($repo, $distributionTagName): int {
    foreach ($repo->getTagDistribution() as $row) {
        if ($row['tagName'] === $distributionTagName) {
            return (int) $row['totalTasks'];
        }
    }
    return 0;
};
$baselineTagCount = $activeTagCount();
$taggedArchiveTestId = $repo->createTask(
    '__AUTO_TAG_ARCHIVE_TEST__',
    null,
    null,
    $categoryId,
    $priorityId,
    $statusIds['Pending'],
    [$tagIds[1]]
);
assertTrue($activeTagCount() === $baselineTagCount + 1, 'Active tagged task increments dashboard tag distribution');
assertTrue($repo->archive($taggedArchiveTestId), 'Tagged task can be archived for distribution test');
assertTrue($activeTagCount() === $baselineTagCount, 'Dashboard tag distribution excludes archived tasks');
assertTrue($repo->restore($taggedArchiveTestId), 'Tagged distribution task can be restored');
assertTrue($repo->softDelete($taggedArchiveTestId), 'Tagged task can be moved to Trash for distribution test');
assertTrue($activeTagCount() === $baselineTagCount, 'Dashboard tag distribution excludes trashed tasks');
assertTrue($repo->restoreDeleted($taggedArchiveTestId), 'Tagged distribution task can be restored from Trash');
assertTrue($repo->softDelete($taggedArchiveTestId), 'Tagged distribution task can be returned to Trash');
assertTrue($repo->permanentlyDeleteTask($taggedArchiveTestId), 'Tagged distribution task can be permanently deleted');
assertTrue($activeTagCount() === $baselineTagCount, 'Permanent deletion leaves dashboard tag distribution unchanged');
$lookupTaskId = $repo->createTask('__AUTO_LOOKUP_TEST__', null, null, $testCategoryId, $priorityId, $statusIds['Pending'], [$testTagId]);
assertTrue($lookupTaskId > 0, 'Created task for lookup deletion checks');
assertTrue(!$lookupRepo->deleteCategory($testCategoryId), 'Category in use cannot be deleted');
assertTrue(($lookupRepo->getCategoryTaskCounts()[$testCategoryId]['active'] ?? 0) === 1, 'Category counts include active task usage');
assertTrue(($lookupRepo->getTagTaskCounts()[$testTagId]['active'] ?? 0) === 1, 'Tag counts include active task usage');
assertTrue($lookupRepo->deleteCategory($testCategoryId, $categoryId), 'Category tasks can be reassigned transactionally before deletion');
$reassignedTask = $repo->findById($lookupTaskId);
assertTrue($reassignedTask !== null && $reassignedTask->getIdCategory() === $categoryId, 'Category reassignment preserves task references');
assertTrue($lookupRepo->deleteTag($testTagId), 'Tag can be deleted');
$tagLinkCount = $pdo->prepare('SELECT COUNT(*) FROM tasks_tags WHERE idTask=:task AND idTag=:tag');
$tagLinkCount->execute([':task' => $lookupTaskId, ':tag' => $testTagId]);
assertTrue((int) $tagLinkCount->fetchColumn() === 0, 'Deleting a tag cascades its task links');
$repo->softDelete($lookupTaskId);
assertTrue($repo->permanentlyDeleteTask($lookupTaskId), 'Test task can be permanently deleted from Trash');
assertTrue($repo->getUpcomingTasks(10, ['date_from' => $farFuture]) === [], 'Upcoming table obeys Dashboard date filters');
$overdueId = $repo->createTask('__AUTO_OVERDUE_TEST__', null, $today->modify('-5 days')->format('Y-m-d'), $categoryId, $priorityId, $statusIds['Pending']);
assertTrue(count($repo->getOverdueTasks(10)) >= 1, 'Overdue table includes overdue task');
assertTrue($repo->getOverdueTasks(10, ['date_from' => $farFuture]) === [], 'Overdue table obeys Dashboard date filters');
assertTrue($repo->updateStatus($overdueId, $statusIds['Cancelled']), 'Overdue task can be cancelled');
assertTrue(!in_array($overdueId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getOverdueTasks(100)), true), 'Overdue list excludes cancelled tasks');
assertTrue($repo->updateStatus($overdueId, $statusIds['Pending']), 'Overdue task can be reopened');
$soonId = $repo->createTask('__AUTO_SOON_TEST__', null, $soonDueDate, $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->archive($soonId), 'Task can be archived');
assertTrue($repo->findAll(['search' => '__AUTO_SOON_TEST__']) === [], 'Archived tasks are hidden from active results');
assertTrue(count($repo->findAll(['archived_only' => true, 'search' => '__AUTO_SOON_TEST__'])) === 1, 'Archived task view includes archived tasks');
assertTrue(!in_array($soonId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getUpcomingTasks(100)), true), 'Upcoming table excludes archived tasks');
assertTrue(!in_array($soonId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getDueNotifications(3)), true), 'Due-date alerts exclude archived tasks');
assertTrue($repo->restore($soonId), 'Archived task can be restored');
assertTrue(in_array($soonId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getUpcomingTasks(100)), true), 'Upcoming table includes restored tasks');
$alertIds = array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getDueNotifications(3));
assertTrue(in_array($soonId, $alertIds, true), 'Due-date alerts include tasks within the notification window');
assertTrue(in_array($overdueId, $alertIds, true), 'Due-date alerts include overdue tasks');
assertTrue($repo->updateStatus($soonId, $statusIds['Cancelled']), 'Cancelled task status can be set for alert test');
assertTrue(!in_array($soonId, array_map(static fn(Task $item): int => (int) $item->getIdTask(), $repo->getDueNotifications(3)), true), 'Due-date alerts exclude cancelled tasks');
assertTrue($repo->updateStatus($soonId, $statusIds['Pending']), 'Due-date alert task can be restored to Pending');

// Search and filter by task tag.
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

$completedUpdate = new Task($newId, '__AUTO_TEST_TASK__', 'Unit test note', $testDueDate, $categoryId, $priorityId, $statusIds['Completed'], 'University', 'Urgent', 'Completed', [], false, null, null, 5, difficulty: 'Hard');
assertTrue($repo->update($completedUpdate, [1, 2]), 'Updated full task with Completed status');
$_fullUpdated = $repo->findById($newId);
assertTrue($_fullUpdated !== null && $_fullUpdated->getProgress() === 100, 'Full update synchronizes Completed progress');

// Transition to Completed and verify synchronized progress.
$updated = $repo->updateStatus($newId, $statusIds['Completed']);
assertTrue($updated === true, 'Updated status to Completed');
$_completed = $repo->findById($newId);
assertTrue($_completed !== null && $_completed->getProgress() === 100, 'Completed status synchronizes progress to 100');
$completionStats = $repo->getDashboardStats(null, null, [
    'created_from' => $today->format('Y-m-d'),
    'created_to' => $today->format('Y-m-d'),
]);
assertTrue((int) ($completionStats['completionMetrics']['completedEarly'] ?? 0) >= 1, 'Analytics counts tasks completed before their due date');
assertTrue(count(array_filter($completionStats['byDifficulty'], static fn(array $row): bool => $row['label'] === 'Hard')) === 1, 'Analytics returns the difficulty distribution');
assertTrue($repo->updateStatus($newId, $statusIds['Pending']), 'Moved completed task back to Pending');
$_pending = $repo->findById($newId);
assertTrue($_pending !== null && $_pending->getProgress() === 99, 'Pending status removes 100 percent progress');

$subtaskId = $repo->createSubtask($newId, '__AUTO_TEST_SUBTASK__');
assertTrue($subtaskId > 0 && count($repo->getSubtasks($newId)) === 1, 'Created and listed subtask');
$dependencyTaskId = $repo->createTask('__AUTO_TEST_DEPENDENCY__', null, null, $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->addTaskDependency($newId, $dependencyTaskId), 'Added task dependency');
assertTrue(count($repo->getTaskDependencies($newId)) === 1, 'Listed task dependency');
assertTrue(!$repo->addTaskDependency($newId, $dependencyTaskId), 'Duplicate task dependency is rejected');
assertTrue($repo->removeTaskDependency($newId, $dependencyTaskId), 'Task dependency can be removed');
assertTrue($repo->addTaskDependency($newId, $dependencyTaskId), 'Task dependency can be restored');
assertTrue(!$repo->addTaskDependency($dependencyTaskId, $newId), 'Rejected cyclic task dependency');
assertTrue(!$repo->updateStatus($newId, $statusIds['Completed']), 'Blocked completion while dependency is incomplete');
$blockedUpdate = new Task($newId, '__AUTO_TEST_TASK__', 'Unit test note', '2026-12-25', $categoryId, $priorityId, $statusIds['Completed'], progress: 5);
assertTrue(!$repo->update($blockedUpdate, $tagIds), 'Full edit cannot bypass incomplete dependencies');
assertTrue($repo->updateStatus($dependencyTaskId, $statusIds['Completed']), 'Completed prerequisite task');

assertTrue($repo->configureRecurrence($newId, 'daily', 2, $today->modify('+40 days')->format('Y-m-d')), 'Configured recurring schedule');
assertTrue($repo->updateStatus($newId, $statusIds['Completed']), 'Completed recurring task');
$recurrence = $repo->getRecurrence($newId);
assertTrue($recurrence !== null && $recurrence['nextDueDate'] === $today->modify('+9 days')->format('Y-m-d'), 'Generated next recurring occurrence');
if ($recurrence !== null) {
    $occurrenceDifficulty = $pdo->prepare('SELECT difficulty FROM tasks WHERE idRecurrence=:series AND idTask<>:template LIMIT 1');
    $occurrenceDifficulty->execute([':series' => $recurrence['idRecurrence'], ':template' => $newId]);
    assertTrue($occurrenceDifficulty->fetchColumn() === 'Hard', 'Recurring occurrence preserves task difficulty');
}
$occurrenceTagCount = $pdo->prepare('SELECT COUNT(*) FROM tasks_tags tt JOIN tasks t ON t.idTask=tt.idTask WHERE t.idRecurrence=:series AND t.idTask<>:template');
$occurrenceTagCount->execute([':series' => $recurrence['idRecurrence'], ':template' => $newId]);
assertTrue((int) $occurrenceTagCount->fetchColumn() === count($tagIds), 'Recurring occurrence inherits task tags');
$seriesCount = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idRecurrence=:id');
$seriesCount->execute([':id' => $recurrence['idRecurrence']]);
assertTrue($repo->updateStatus($newId, $statusIds['Completed']), 'Repeated completion request is accepted');
$seriesCountAfterRepeat = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idRecurrence=:id');
$seriesCountAfterRepeat->execute([':id' => $recurrence['idRecurrence']]);
assertTrue((int) $seriesCountAfterRepeat->fetchColumn() === 2, 'Repeated completion does not duplicate recurrence occurrence');

$monthlyDueDate = $today->modify('last day of next month');
$followingMonth = $monthlyDueDate->modify('first day of this month')->modify('+1 month');
$monthlyExpectedNext = $followingMonth->setDate(
    (int) $followingMonth->format('Y'),
    (int) $followingMonth->format('m'),
    min((int) $monthlyDueDate->format('d'), (int) $followingMonth->format('t'))
);
$monthlyId = $repo->createTask('__AUTO_MONTHLY_TEST__', null, $monthlyDueDate->format('Y-m-d'), $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->configureRecurrence($monthlyId, 'monthly', 1, $monthlyExpectedNext->format('Y-m-d')), 'Configured month-end recurrence');
assertTrue($repo->updateStatus($monthlyId, $statusIds['Completed']), 'Completed month-end recurring task');
$monthlyRecurrence = $repo->getRecurrence($monthlyId);
assertTrue($monthlyRecurrence !== null, 'Month-end recurrence can be loaded');
if ($monthlyRecurrence !== null) {
    $monthlyOccurrenceStmt = $pdo->prepare('SELECT dueDate FROM tasks WHERE idRecurrence=:series AND idTask<>:template');
    $monthlyOccurrenceStmt->execute([':series' => $monthlyRecurrence['idRecurrence'], ':template' => $monthlyId]);
    assertTrue($monthlyOccurrenceStmt->fetchColumn() === $monthlyExpectedNext->format('Y-m-d'), 'Month-end occurrence preserves its anchor day');
}

$yearlyId = $repo->createTask('__AUTO_YEARLY_TEST__', null, '2028-02-29', $categoryId, $priorityId, $statusIds['Pending']);
assertTrue($repo->configureRecurrence($yearlyId, 'yearly', 1, '2029-02-28'), 'Configured leap-day yearly recurrence');
assertTrue($repo->updateStatus($yearlyId, $statusIds['Completed']), 'Completed leap-day recurring task');
$yearlyRecurrence = $repo->getRecurrence($yearlyId);
assertTrue($yearlyRecurrence !== null, 'Yearly recurrence can be loaded');
if ($yearlyRecurrence !== null) {
    $yearlyOccurrenceStmt = $pdo->prepare('SELECT dueDate FROM tasks WHERE idRecurrence=:series AND idTask<>:template');
    $yearlyOccurrenceStmt->execute([':series' => $yearlyRecurrence['idRecurrence'], ':template' => $yearlyId]);
    assertTrue($yearlyOccurrenceStmt->fetchColumn() === '2029-02-28', 'Yearly occurrence clamps leap day in a non-leap year');
}

assertTrue($repo->updateStatus($newId, $statusIds['Cancelled']), 'Moved test task to Cancelled');
$_cancelled = $repo->findById($newId);
assertTrue($_cancelled !== null && $_cancelled->getProgress() === 0, 'Cancelled status synchronizes progress to 0');
$cancelledStats = $repo->getDashboardStats($rangeFrom, $rangeTo, ['category' => $categoryId]);
assertTrue((int) $cancelledStats['summary']['cancelledTasks'] >= 1, 'Dashboard reports cancelled tasks separately');
assertTrue((int) $cancelledStats['summary']['overdueTasks'] >= 1, 'Dashboard overdue metric excludes cancelled tasks');

// Cancelled tasks remain visible in the active task view.
$hiddenWhenActiveOnly = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => false]);
assertTrue(count(array_filter($hiddenWhenActiveOnly, static fn(Task $item): bool => $item->getStatusName() === 'Cancelled')) === 1, 'Cancelled test task remains excluded from Completed view');

// Cancelled tasks are also visible when completed tasks are included.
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

// Parameterized search treats SQL-like input as plain text.
$sqli = $repo->findFilteredTasks(['search' => "' OR '1'='1"]);
assertTrue(count($sqli) === 0, 'SQL injection payload safely neutralized');

// Delete test tasks and verify foreign-key cleanup.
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
assertTrue($repo->findById($subtaskId)?->getParentTaskId() === null, 'Deleting a parent detaches its subtasks');
$repo->softDelete($subtaskId);
$repo->permanentlyDeleteTask($subtaskId);
$repo->softDelete($dependencyTaskId);
$repo->permanentlyDeleteTask($dependencyTaskId);
$repo->softDelete($overdueId);
$repo->permanentlyDeleteTask($overdueId);
$repo->softDelete($soonId);
$repo->permanentlyDeleteTask($soonId);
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
$yearlySeries = $pdo->prepare('SELECT idRecurrence FROM tasks WHERE idTask=:id');
$yearlySeries->execute([':id' => $yearlyId]);
$yearlySeriesId = $yearlySeries->fetchColumn();
if ($yearlySeriesId !== false) {
    $yearlyOccurrences = $pdo->prepare('SELECT idTask FROM tasks WHERE idRecurrence=:series AND idTask<>:task');
    $yearlyOccurrences->execute([':series' => $yearlySeriesId, ':task' => $yearlyId]);
    foreach ($yearlyOccurrences->fetchAll(PDO::FETCH_COLUMN) as $occurrenceId) {
        $repo->softDelete((int) $occurrenceId);
        $repo->permanentlyDeleteTask((int) $occurrenceId);
    }
}
$repo->softDelete($yearlyId);
$repo->permanentlyDeleteTask($yearlyId);

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);