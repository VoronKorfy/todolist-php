<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

Session::start();
$pdo = Database::getConnection();
$taskRepo = new TaskRepository($pdo);
$timezone = new DateTimeZone('Asia/Baku');
$today = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
$groups = $taskRepo->getTodayGroups($today);
$dueAlerts = $taskRepo->getDueNotifications(3);

renderHeader('Today', 'today.php', $dueAlerts);
?>
<main class="container today-page">
    <section class="card">
        <div class="section-header">
            <div><h1>Today</h1><p class="muted"><?= e($today) ?> · Asia/Baku</p></div>
            <a class="btn btn-primary" href="index.php?dueDate=<?= e($today) ?>">+ New Task</a>
        </div>
        <div class="today-groups">
            <?php
            $labels = [
                'overdue' => 'Overdue',
                'today' => 'Due Today',
                'next7' => 'Next 7 Days',
                'in_progress' => 'In Progress',
            ];
            foreach ($labels as $key => $label):
                $tasks = $groups[$key];
            ?>
                <section class="card today-group">
                    <h2><?= e($label) ?> <span class="badge"><?= count($tasks) ?></span></h2>
                    <?php if ($tasks === []): ?>
                        <p class="muted">Nothing scheduled here.</p>
                    <?php else: ?>
                        <ul class="today-task-list">
                            <?php foreach ($tasks as $task): ?>
                                <li class="<?= $task->isOverdue() ? 'row-overdue' : '' ?>">
                                    <a href="edit.php?id=<?= $task->getIdTask() ?>"><strong><?= e($task->getTitleTask()) ?></strong></a>
                                    <span class="muted small"><?= e($task->getDueDate() ?? 'No due date') ?></span>
                                    <span class="color-label" style="--label-color:<?= e(safeColor($task->getCategoryColor())) ?>"><?= e($task->getCategoryName()) ?></span>
                                    <span class="badge priority-<?= strtolower(e($task->getPriorityLevel())) ?>"><?= e($task->getPriorityLevel()) ?></span>
                                    <span class="badge difficulty-<?= strtolower(e($task->getDifficulty())) ?>"><?= e($task->getDifficulty()) ?></span>
                                    <span class="muted small"><?= e($task->getStatusName()) ?> · <?= $task->getProgress() ?>%</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<?php renderFooter(); ?>
