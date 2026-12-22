<?php
declare(strict_types=1);

require_once __DIR__ . '/Session.php';

function renderHeader(string $pageTitle, string $activeNav, array $dueNotifications = []): void
{
    date_default_timezone_set('Asia/Baku');
    $stylesheetVersion = filemtime(__DIR__ . '/../css/style.css') ?: 1;
    $navItems = [
        'index.php'     => 'New Task',
        'today.php'     => 'Today',
        'calendar.php'  => 'Calendar',
        'list.php?view=active' => 'All Tasks',
        'list.php?view=archived' => 'Archive',
        'kanban.php'    => 'Kanban Board',
        'dashboard.php' => 'Dashboard',
        'dashboard.php#statistics' => 'Statistics',
        'settings.php#categories' => 'Categories',
        'settings.php#tags' => 'Tags',
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — TaskManager</title>
    <link rel="stylesheet" href="css/style.css?v=<?= e((string) $stylesheetVersion) ?>">
    <link rel="icon" type="image/svg+xml" href="css/favicon.svg">
</head>
<body>
<header class="navbar">
    <div class="container nav-inner">
        <a class="brand" href="index.php">TaskManager</a>
        <nav class="nav-links" aria-label="Main navigation">
            <?php foreach ($navItems as $href => $label): ?>
                <a href="<?= e($href) ?>" class="<?= $activeNav === $href || ($activeNav === 'settings.php' && $href === 'settings.php#categories') ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>

<?php if ($dueNotifications !== []): ?>
<div class="container" style="margin-top: 1rem;">
    <div class="alert alert-error" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem;">
        <div>
            <strong>Due Date Alert (<?= count($dueNotifications) ?>):</strong>
            <?php
            $preview = array_slice($dueNotifications, 0, 3);
            $parts = [];
            foreach ($preview as $nt) {
                $tag = $nt->isOverdue() ? 'OVERDUE' : 'Due ' . $nt->getDueDate();
                $parts[] = e($nt->getTitleTask()) . ' (' . e($tag) . ')';
            }
            echo implode(' • ', $parts);
            if (count($dueNotifications) > 3) {
                echo ' • +' . (count($dueNotifications) - 3) . ' more';
            }
            ?>
        </div>
        <a href="list.php?sort=due_asc" class="btn btn-sm btn-secondary">Review Deadlines</a>
    </div>
</div>
<?php endif; ?>
    <?php
}

function renderFooter(): void
{
    ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const progress = document.getElementById('progressRange');
    const progressValue = document.getElementById('progressValue');
    const status = document.getElementById('idStatus');

    if (progress && progressValue) {
        const updateProgress = () => {
            const value = Number.parseInt(progress.value, 10) || 0;
            progressValue.textContent = `${value}%`;
            if (value === 100 && status) {
                const completed = Array.from(status.options).find(
                    option => option.textContent.trim() === 'Completed'
                );
                if (completed) status.value = completed.value;
            }
        };
        progress.addEventListener('input', updateProgress);
        progress.addEventListener('change', updateProgress);
        updateProgress();
    }

    if (status && progress && progressValue) {
        status.addEventListener('change', () => {
            const selected = status.options[status.selectedIndex];
            if (selected && selected.textContent.trim() === 'Completed') {
                progress.value = '100';
                progress.dispatchEvent(new Event('input'));
            }
        });
    }
});
</script>
</body>
</html>
    <?php
}

function relativeDueDate(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }

    $timezone = new DateTimeZone('Asia/Baku');
    $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    $parseErrors = DateTimeImmutable::getLastErrors();
    if ($dueDate === false || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
        return '';
    }

    $today = new DateTimeImmutable('today', $timezone);
    $days = (int) $today->diff($dueDate)->format('%r%a');
    return match ($days) {
        -1 => 'yesterday',
        0 => 'today',
        1 => 'tomorrow',
        default => $days > 0 ? "in {$days} days" : abs($days) . ' days ago',
    };
}

function safeColor(string $color): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#64748b';
}