<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Layout.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';

Session::start();

$pdo = Database::getConnection();
$taskRepo = new TaskRepository($pdo);

$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo   = trim((string) ($_GET['date_to'] ?? ''));

$stats     = $taskRepo->getDashboardStats($dateFrom !== '' ? $dateFrom : null, $dateTo !== '' ? $dateTo : null);
$dueAlerts = $taskRepo->getDueNotifications(3);

$summary   = $stats['summary'];
$total     = (int) ($summary['totalTasks'] ?? 0);
$completed = (int) ($summary['completedTasks'] ?? 0);
$overdue   = (int) ($summary['overdueTasks'] ?? 0);
$avgProg   = (int) ($summary['avgProgress'] ?? 0);
$completionRate = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

$statusLabels   = array_column($stats['byStatus'], 'label');
$statusCounts   = array_map('intval', array_column($stats['byStatus'], 'total'));
$priorityLabels = array_column($stats['byPriority'], 'label');
$priorityCounts = array_map('intval', array_column($stats['byPriority'], 'total'));
$categoryLabels = array_column($stats['byCategory'], 'label');
$categoryCounts = array_map('intval', array_column($stats['byCategory'], 'total'));

$monthLabels    = array_column($stats['byMonth'], 'monthLabel');
$monthTotal     = array_map('intval', array_column($stats['byMonth'], 'totalCount'));
$monthCompleted = array_map('intval', array_column($stats['byMonth'], 'completedCount'));

renderHeader('Analytics Dashboard', 'dashboard.php', $dueAlerts);
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<main class="container">
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
            <h1>Analytics & Productivity Dashboard</h1>
            <form method="get" action="dashboard.php" class="inline-form" style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <input type="date" name="date_from" value="<?= e($dateFrom) ?>" aria-label="Date from">
                <input type="date" name="date_to" value="<?= e($dateTo) ?>" aria-label="Date to">
                <button type="submit" class="btn btn-primary">Apply Date Range</button>
                <a href="dashboard.php" class="btn btn-secondary">Clear</a>
            </form>
        </div>

        <div class="kpi-grid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:1rem; margin-bottom:1.5rem;">
            <div class="card" style="margin:0; text-align:center;">
                <div class="muted small">Total Active Tasks</div>
                <div style="font-size:1.8rem; font-weight:700;"><?= $total ?></div>
            </div>
            <div class="card" style="margin:0; text-align:center;">
                <div class="muted small">Completion Rate</div>
                <div style="font-size:1.8rem; font-weight:700; color:#16a34a;"><?= $completionRate ?>% (<?= $completed ?>/<?= $total ?>)</div>
            </div>
            <div class="card" style="margin:0; text-align:center;">
                <div class="muted small">Average Task Progress</div>
                <div style="font-size:1.8rem; font-weight:700; color:#2563eb;"><?= $avgProg ?>%</div>
            </div>
            <div class="card" style="margin:0; text-align:center;">
                <div class="muted small">Overdue Tasks</div>
                <div style="font-size:1.8rem; font-weight:700; color:#dc2626;"><?= $overdue ?></div>
            </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:1.5rem;">
            <div class="card" style="margin:0;">
                <h3>Tasks by Status</h3>
                <canvas id="statusChart"></canvas>
            </div>
            <div class="card" style="margin:0;">
                <h3>Tasks by Priority</h3>
                <canvas id="priorityChart"></canvas>
            </div>
            <div class="card" style="margin:0;">
                <h3>Tasks by Category</h3>
                <canvas id="categoryChart"></canvas>
            </div>
            <div class="card" style="margin:0;">
                <h3>Monthly Productivity Indicators</h3>
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>
    </section>
</main>

<script>
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($statusLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            data: <?= json_encode($statusCounts) ?>,
            backgroundColor: ['#f59e0b', '#3b82f6', '#10b981', '#9ca3af']
        }]
    }
});

new Chart(document.getElementById('priorityChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($priorityLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            label: 'Tasks',
            data: <?= json_encode($priorityCounts) ?>,
            backgroundColor: ['#60a5fa', '#fbbf24', '#f97316', '#ef4444']
        }]
    },
    options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});

new Chart(document.getElementById('categoryChart'), {
    type: 'pie',
    data: {
        labels: <?= json_encode($categoryLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [{
            data: <?= json_encode($categoryCounts) ?>,
            backgroundColor: ['#6366f1', '#14b8a6', '#f43f5e', '#8b5cf6', '#eab308']
        }]
    }
});

new Chart(document.getElementById('monthlyChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($monthLabels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: [
            {
                label: 'Scheduled Tasks',
                data: <?= json_encode($monthTotal) ?>,
                backgroundColor: '#93c5fd'
            },
            {
                label: 'Completed Tasks',
                data: <?= json_encode($monthCompleted) ?>,
                backgroundColor: '#10b981'
            }
        ]
    },
    options: { scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
});
</script>
<?php renderFooter(); ?>