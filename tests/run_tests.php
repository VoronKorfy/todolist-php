<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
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

// Создаём тестовую задачу со связью Many-to-Many (теги 1 и 2)
$newId = $repo->createTask('__AUTO_TEST_TASK__', 'Unit test note', '2026-12-25', 1, 4, 1, [1, 2]);
assertTrue($newId > 0, "Created test task with ID={$newId}");

// Поиск и фильтрация по тегу
$found = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'idTag' => 2]);
assertTrue(count($found) === 1 && count($found[0]->getTags()) === 2, 'Filtered by search + M:N tag');

// Обновление статуса на Completed (idStatus = 3)
$updated = $repo->updateStatus($newId, 3);
assertTrue($updated === true, 'Updated status to Completed');

// Проверка, что без showCompleted завершённая задача скрыта
$hiddenWhenActiveOnly = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => false]);
assertTrue(count($hiddenWhenActiveOnly) === 0, 'Completed task hidden when showCompleted=false');

// Проверка, что со showCompleted=true она видна
$visibleWhenIncluded = $repo->findFilteredTasks(['search' => '__AUTO_TEST_TASK__', 'showCompleted' => true]);
assertTrue(count($visibleWhenIncluded) === 1 && $visibleWhenIncluded[0]->getStatusName() === 'Completed', 'Completed task visible when showCompleted=true');

// Проверка защиты от SQL-инъекции через подготовленные выражения
$sqli = $repo->findFilteredTasks(['search' => "' OR '1'='1"]);
assertTrue(count($sqli) === 0, 'SQL injection payload safely neutralized');

// Удаление тестовой задачи (и каскадная очистка tasks_tags)
$deleted = $repo->deleteTask($newId);
assertTrue($deleted === true, 'Deleted test task cleanly');

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);