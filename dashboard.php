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
$statusId = (int) ($_GET['status'] ?? 0);
$priorityId = (int) ($_GET['priority'] ?? 0);
$categoryId = (int) ($_GET['category'] ?? 0);
$tagId = (int) ($_GET['tag'] ?? 0);
$filters = ['status' => $statusId, 'priority' => $priorityId, 'category' => $categoryId, 'tag' => $tagId];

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
            <a class="kpi-card" href="list.php"><span>Total Active Tasks</span><strong><?= $total ?></strong></a>
            <a class="kpi-card kpi-success" href="list.php?status=<?= $completedStatusId ?>"><span>Completion Rate</span><strong><?= $completionRate ?>%</strong></a>
            <div class="kpi-card kpi-progress"><span>Average Progress</span><strong><?= (int) ($summary['avgProgress'] ?? 0) ?>%</strong></div>
            <a class="kpi-card kpi-danger" href="list.php?overdue=1"><span>Overdue Tasks</span><strong><?= (int) ($summary['overdueTasks'] ?? 0) ?></strong></a>
        </div>

        <div class="charts-grid">
            <div class="card chart-card"><h3>Tasks by Status</h3><canvas id="statusChart"></canvas></div>
            <div class="card chart-card"><h3>Tasks by Priority</h3><canvas id="priorityChart"></canvas></div>
            <div class="card chart-card"><h3>Tasks by Category</h3><canvas id="categoryChart"></canvas></div>
            <div class="card chart-card"><h3>Tag Distribution</h3><canvas id="tagChart"></canvas></div>
            <div class="card chart-card chart-wide"><h3>Monthly Productivity</h3><canvas id="monthlyChart"></canvas></div>
        </div>

        <div class="dashboard-tables">
            <section class="card"><h3>Overdue Tasks</h3><?= renderDashboardTaskTable($overdueTasks) ?></section>
            <section class="card"><h3>Upcoming Tasks (14 Days)</h3><?= renderDashboardTaskTable($upcomingTasks) ?></section>
        </div>
    </section>
</main>
<script>
Chart.defaults.color = '#d7dce7';
Chart.defaults.borderColor = '#354052';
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
