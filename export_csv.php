<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Baku');

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';
require_once __DIR__ . '/src/Csv.php';

Session::start();

$pdo = Database::getConnection();
$taskRepo = new TaskRepository($pdo);

$filters = $_GET !== [] ? $_GET : Session::getFilters();
$tasks = $taskRepo->findAll([
    'status'        => !empty($filters['status']) ? (int) $filters['status'] : null,
    'priority'      => !empty($filters['priority']) ? (int) $filters['priority'] : null,
    'category'      => !empty($filters['category']) ? (int) $filters['category'] : null,
    'tag'           => !empty($filters['tag']) ? (int) $filters['tag'] : null,
    'difficulty'    => in_array(($filters['difficulty'] ?? ''), ['Easy', 'Medium', 'Hard'], true) ? $filters['difficulty'] : null,
    'search'        => $filters['search'] ?? null,
    'no_deadline'   => !empty($filters['no_deadline']),
    'archived_only' => ($filters['view'] ?? '') === 'archived',
    'sort'          => $filters['sort'] ?? 'priority_desc',
    'overdue'       => !empty($filters['overdue']),
]);

$filename = 'tasks_export_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'wb');
if ($output === false) {
    throw new RuntimeException('Unable to open CSV output stream.');
}
if (fwrite($output, "\xEF\xBB\xBF") === false) {
    throw new RuntimeException('Unable to write CSV output stream.');
}

writeCsvRow($output, [
    'ID',
    'Title',
    'Description',
    'Category',
    'Priority',
    'Difficulty',
    'Status',
    'Due Date',
    'Tags',
    'Progress',
    'Archived',
    'Created At',
    'Updated At',
]);

foreach ($tasks as $task) {
    $tagNames = array_map(static fn(Tag $t): string => $t->getTagName(), $task->getTags());
    writeCsvRow($output, [
        $task->getIdTask(),
        $task->getTitleTask(),
        $task->getDescription() ?? '',
        $task->getCategoryName(),
        $task->getPriorityLevel(),
        $task->getDifficulty(),
        $task->getStatusName(),
        $task->getDueDate() ?? 'No deadline',
        implode(', ', $tagNames),
        $task->getProgress() . '%',
        $task->isArchived() ? 'Yes' : 'No',
        $task->getCreatedAt() ?? '',
        $task->getUpdatedAt() ?? '',
    ]);
}

fclose($output);
exit;