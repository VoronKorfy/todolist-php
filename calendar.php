<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

Session::start();
$timezone = new DateTimeZone('Asia/Baku');
$now = new DateTimeImmutable('today', $timezone);
$monthInput = trim((string) ($_GET['month'] ?? $now->format('Y-m')));
$monthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $monthInput . '-01', $timezone);
$monthErrors = DateTimeImmutable::getLastErrors();
$validMonth = preg_match('/^\d{4}-\d{2}$/', $monthInput) === 1
    && $monthDate !== false
    && $monthDate->format('Y-m') === $monthInput
    && (int) $monthDate->format('Y') >= 1970
    && (int) $monthDate->format('Y') <= 2100
    && ($monthErrors === false || ($monthErrors['warning_count'] === 0 && $monthErrors['error_count'] === 0));
if (!$validMonth) {
    $monthDate = $now->modify('first day of this month');
}
$monthDate = $monthDate->modify('first day of this month');
$monthStart = $monthDate->modify('monday this week');
$dayCount = (int) $monthDate->format('t');
$gridDays = (int) (ceil(((int) $monthDate->format('N') - 1 + $dayCount) / 7) * 7);
$gridEnd = $monthStart->modify('+' . ($gridDays - 1) . ' days');

$pdo = Database::getConnection();
$taskRepo = new TaskRepository($pdo);
$tasks = $taskRepo->getCalendarTasks($monthStart->format('Y-m-d'), $gridEnd->format('Y-m-d'));
$tasksByDate = [];
foreach ($tasks as $task) {
    $tasksByDate[$task->getDueDate()][] = $task;
}
$dueAlerts = $taskRepo->getDueNotifications(3);

renderHeader('Calendar', 'calendar.php', $dueAlerts);
?>
<main class="container calendar-page">
    <section class="card">
        <div class="section-header calendar-heading">
            <h1><?= e($monthDate->format('F Y')) ?></h1>
            <div class="calendar-nav">
                <a class="btn btn-secondary" href="calendar.php?month=<?= e($monthDate->modify('-1 month')->format('Y-m')) ?>">← Previous</a>
                <a class="btn btn-secondary" href="calendar.php?month=<?= e($now->format('Y-m')) ?>">Current Month</a>
                <a class="btn btn-secondary" href="calendar.php?month=<?= e($monthDate->modify('+1 month')->format('Y-m')) ?>">Next →</a>
            </div>
        </div>
        <?php if (!$validMonth): ?>
            <div class="alert alert-error" role="alert">Invalid month. Showing the current month instead.</div>
        <?php endif; ?>
        <div class="calendar-grid">
            <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $weekday): ?>
                <div class="calendar-weekday"><?= e($weekday) ?></div>
            <?php endforeach; ?>
            <?php for ($offset = 0; $offset < $gridDays; $offset++):
                $day = $monthStart->modify("+{$offset} days");
                $dateKey = $day->format('Y-m-d');
                $inMonth = $day->format('m') === $monthDate->format('m');
                $dayTasks = $tasksByDate[$dateKey] ?? [];
            ?>
                <div class="calendar-day <?= $inMonth ? '' : 'calendar-outside' ?> <?= $dateKey === $now->format('Y-m-d') ? 'calendar-today' : '' ?>">
                    <div class="calendar-day-heading">
                        <span><?= $day->format('j') ?></span>
                        <a href="index.php?dueDate=<?= e($dateKey) ?>" aria-label="Add task due <?= e($dateKey) ?>">+</a>
                    </div>
                    <?php foreach ($dayTasks as $task): ?>
                        <a class="calendar-task status-<?= strtolower(str_replace(' ', '-', e($task->getStatusName()))) ?>" href="edit.php?id=<?= $task->getIdTask() ?>" title="<?= e($task->getTitleTask() . ' — ' . $task->getStatusName()) ?>">
                            <?= e($task->getTitleTask()) ?><small><?= e($task->getStatusName()) ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>
    </section>
</main>
<?php renderFooter(); ?>
