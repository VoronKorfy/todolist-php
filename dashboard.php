<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';
require_once __DIR__ . '/src/Repository/LookupRepository.php';

Session::start();
$pdo = Database::getConnection();
$taskRepo = new TaskRepository($pdo);
$lookupRepo = new LookupRepository($pdo);

$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$filterErrors = [];
foreach (['date_from', 'date_to'] as $dateKey) {
    $dateValue = $dateKey === 'date_from' ? $dateFrom : $dateTo;
    if ($dateValue === '') continue;
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
    if ($parsed === false || $parsed->format('Y-m-d') !== $dateValue) {
        $filterErrors[] = 'Enter valid dates using the calendar controls.';
        if ($dateKey === 'date_from') $dateFrom = '';
        else $dateTo = '';
    }
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $filterErrors[] = 'The start date must not be later than the end date.';
    $dateFrom = '';
    $dateTo = '';
}
$readFilterId = static function (string $key) use (&$filterErrors): int {
    $raw = $_GET[$key] ?? '';
    if ($raw === '') return 0;
    $value = filter_var($raw, FILTER_VALIDATE_INT);
    if ($value === false || $value < 1) {
        $filterErrors[] = 'One or more lookup filters are invalid.';
        return 0;
    }
    return (int) $value;
};
$statusId = $readFilterId('status');
$priorityId = $readFilterId('priority');
$categoryId = $readFilterId('category');
$tagId = $readFilterId('tag');
$filters = [
    'status' => $statusId,
    'priority' => $priorityId,
    'category' => $categoryId,
    'tag' => $tagId,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
];

$stats = $taskRepo->getDashboardStats($dateFrom ?: null, $dateTo ?: null, $filters);
$dueAlerts = $taskRepo->getDueNotifications(3);
$overdueTasks = $taskRepo->getOverdueTasks(10, $filters);
$upcomingTasks = $taskRepo->getUpcomingTasks(10, $filters);
$tagDistribution = $taskRepo->getTagDistribution($filters);
$statuses = $lookupRepo->getAllStatuses();
$priorities = $lookupRepo->getAllPriorities();
$categories = $lookupRepo->getAllCategories();
$tags = $lookupRepo->getAllTags();

$summary = $stats['summary'];
$total = (int) ($summary['totalTasks'] ?? 0);
$completed = (int) ($summary['completedTasks'] ?? 0);
$completionRate = $total > 0
    ? (int) round(($completed / max(1, $total - (int) ($summary['cancelledTasks'] ?? 0))) * 100)
    : 0;
$completionRate = max(0, min(100, $completionRate));

$statusLabels = array_column($stats['byStatus'], 'label');
$statusCounts = array_map('intval', array_column($stats['byStatus'], 'total'));
$priorityLabels = array_column($stats['byPriority'], 'label');
$priorityCounts = array_map('intval', array_column($stats['byPriority'], 'total'));
$categoryLabels = array_column($stats['byCategory'], 'label');
$categoryCounts = array_map('intval', array_column($stats['byCategory'], 'total'));
$monthLabels = array_column($stats['byMonth'], 'monthLabel');
$monthTotal = array_map('intval', array_column($stats['byMonth'], 'totalCount'));
$monthCompleted = array_map('intval', array_column($stats['byMonth'], 'completedCount'));
$tagLabels = array_column($tagDistribution, 'tagName');
$tagCounts = array_map('intval', array_column($tagDistribution, 'totalTasks'));
$statusFilterIds = [];
foreach ($statuses as $status) {
    $statusFilterIds[$status->getStatusName()] = $status->getIdStatus();
}
$completedStatusId = 0;
foreach ($statuses as $status) {
    if ($status->getStatusName() === 'Completed') {
        $completedStatusId = $status->getIdStatus();
        break;
    }
}

renderHeader('Analytics Dashboard', 'dashboard.php', $dueAlerts);
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<main class="container dashboard-page">
    <section class="card">
        <div class="section-header">
            <h1>Analytics &amp; Productivity Dashboard</h1>
        </div>
        <?php if ($filterErrors !== []): ?>
            <div class="alert alert-error" role="alert"><?= e(implode(' ', $filterErrors)) ?></div>
        <?php endif; ?>

        <form method="get" action="dashboard.php" class="filter-bar dashboard-filter">
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>" aria-label="Date from">
            <input type="date" name="date_to" value="<?= e($dateTo) ?>" aria-label="Date to">
            <select name="category"><option value="">All Categories</option><?php foreach ($categories as $cat): ?>
                <option value="<?= $cat->getIdCategory() ?>" <?= $categoryId === $cat->getIdCategory() ? 'selected' : '' ?>><?= e($cat->getCategoryName()) ?></option>
            <?php endforeach; ?></select>
            <select name="status"><option value="">All Statuses</option><?php foreach ($statuses as $st): ?>
                <option value="<?= $st->getIdStatus() ?>" <?= $statusId === $st->getIdStatus() ? 'selected' : '' ?>><?= e($st->getStatusName()) ?></option>
            <?php endforeach; ?></select>
            <select name="priority"><option value="">All Priorities</option><?php foreach ($priorities as $prio): ?>
                <option value="<?= $prio->getIdPriority() ?>" <?= $priorityId === $prio->getIdPriority() ? 'selected' : '' ?>><?= e($prio->getPriorityLevel()) ?></option>
            <?php endforeach; ?></select>
            <select name="tag"><option value="">All Tags</option><?php foreach ($tags as $tag): ?>
                <option value="<?= $tag->getIdTag() ?>" <?= $tagId === $tag->getIdTag() ? 'selected' : '' ?>>#<?= e($tag->getTagName()) ?></option>
            <?php endforeach; ?></select>
            <button type="submit" class="btn btn-primary">Apply Filters</button>
            <a href="dashboard.php" class="btn btn-secondary">Clear</a>
        </form>

        <div class="kpi-grid">
            <a class="kpi-card" href="list.php"><span>Total Active Tasks</span><strong><?= number_format($total) ?></strong></a>
            <a class="kpi-card kpi-success" href="list.php?status=<?= $completedStatusId ?>"><span>Completion Rate</span><strong><?= $completionRate ?>%</strong></a>
            <div class="kpi-card kpi-progress"><span>Average Progress</span><strong><?= (int) ($summary['avgProgress'] ?? 0) ?>%</strong></div>
            <a class="kpi-card kpi-danger" href="list.php?overdue=1"><span>Overdue Tasks</span><strong><?= number_format((int) ($summary['overdueTasks'] ?? 0)) ?></strong></a>
        </div>

        <div class="charts-grid">
            <div class="card chart-card"><h3>Tasks by Status</h3><div class="chart-plot"><canvas id="statusChart" role="img" aria-label="Tasks by status chart"></canvas></div></div>
            <div class="card chart-card"><h3>Tasks by Priority</h3><div class="chart-plot"><canvas id="priorityChart" role="img" aria-label="Tasks by priority chart"></canvas></div></div>
            <div class="card chart-card"><h3>Tasks by Category</h3><div class="chart-plot"><canvas id="categoryChart" role="img" aria-label="Tasks by category chart"></canvas></div></div>
            <div class="card chart-card"><h3>Tag Distribution</h3><div class="chart-plot"><canvas id="tagChart" role="img" aria-label="Tasks by tag chart"></canvas></div></div>
            <div class="card chart-card chart-wide"><h3>Monthly Productivity</h3><div class="chart-plot"><canvas id="monthlyChart" role="img" aria-label="Monthly tasks and completed tasks chart"></canvas></div></div>
        </div>

        <div class="dashboard-tables">
            <section class="card"><h3>Overdue Tasks</h3><?= renderDashboardTaskTable($overdueTasks) ?></section>
            <section class="card"><h3>Upcoming Tasks (14 Days)</h3><?= renderDashboardTaskTable($upcomingTasks) ?></section>
        </div>
    </section>
</main>
<script>
Chart.defaults.color = '#c9c2c3';
Chart.defaults.borderColor = 'rgba(201,194,195,.25)';
const chartOptions = { responsive: true, maintainAspectRatio: false };
const statusFilterIds = <?= json_encode($statusFilterIds, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
new Chart(document.getElementById('statusChart'), {type:'doughnut',data:{labels:<?= json_encode($statusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,datasets:[{data:<?= json_encode($statusCounts) ?>,backgroundColor:['#f59e0b','#3b82f6','#22c55e','#94a3b8']}]},options:{...chartOptions,onClick:(event,items)=>{if(items.length){const label=<?= json_encode($statusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>[items[0].index]; const status=statusFilterIds[label]; if(status) window.location.href='list.php?status='+status;}}}});
new Chart(document.getElementById('priorityChart'), {type:'bar',data:{labels:<?= json_encode($priorityLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,datasets:[{label:'Tasks',data:<?= json_encode($priorityCounts) ?>,backgroundColor:'#60a5fa'}]},options:{...chartOptions,scales:{y:{beginAtZero:true,ticks:{stepSize:1}}}}});
new Chart(document.getElementById('categoryChart'), {type:'pie',data:{labels:<?= json_encode($categoryLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,datasets:[{data:<?= json_encode($categoryCounts) ?>,backgroundColor:['#6366f1','#14b8a6','#f43f5e','#8b5cf6','#eab308']}]},options:chartOptions});
new Chart(document.getElementById('tagChart'), {type:'bar',data:{labels:<?= json_encode($tagLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,datasets:[{label:'Tasks',data:<?= json_encode($tagCounts) ?>,backgroundColor:'#d287af'}]},options:{...chartOptions,indexAxis:'y',scales:{x:{beginAtZero:true,ticks:{stepSize:1}}}}});
new Chart(document.getElementById('monthlyChart'), {type:'bar',data:{labels:<?= json_encode($monthLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,datasets:[{label:'Scheduled',data:<?= json_encode($monthTotal) ?>,backgroundColor:'#64748b'},{label:'Completed',data:<?= json_encode($monthCompleted) ?>,backgroundColor:'#22c55e'}]},options:{...chartOptions,scales:{y:{beginAtZero:true,ticks:{stepSize:1}}}}});
</script>
<?php

function renderDashboardTaskTable(array $tasks): string
{
    if ($tasks === []) return '<p class="muted">No tasks found.</p>';
    ob_start();
    ?>
    <div class="table-responsive"><table class="data-table"><thead><tr><th>Task</th><th>Due</th><th>Priority</th><th>Progress</th></tr></thead><tbody>
    <?php foreach ($tasks as $task): ?>
        <tr><td><a href="edit.php?id=<?= $task->getIdTask() ?>"><?= e($task->getTitleTask()) ?></a></td>
        <td><?= e($task->getDueDate() ?? '—') ?></td>
        <td><?= e($task->getPriorityLevel()) ?></td>
        <td><?= $task->getProgress() ?>%</td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
    return (string) ob_get_clean();
}

renderFooter();
