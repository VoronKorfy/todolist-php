<?php
declare(strict_types=1);

require_once __DIR__ . '/Session.php';

function renderHeader(string $pageTitle, string $activeNav, array $dueNotifications = []): void
{
    date_default_timezone_set('Asia/Baku');
    $stylesheetVersion = filemtime(__DIR__ . '/../css/style.css') ?: 1;
    $navItems = [
        'index.php'     => 'New Task',
        'list.php'      => 'Task List',
        'kanban.php'    => 'Kanban Board',
        'dashboard.php' => 'Dashboard',
        'settings.php'  => 'Categories & Tags',
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — TaskManager</title>
    <link rel="stylesheet" href="css/style.css?v=<?= e((string) $stylesheetVersion) ?>">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.30.1/moment.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
</head>
<body>
<header class="navbar">
    <div class="container nav-inner">
        <a class="brand" href="index.php">TaskManager</a>
        <nav class="nav-links" aria-label="Main navigation">
            <?php foreach ($navItems as $href => $label): ?>
                <a href="<?= e($href) ?>" class="<?= $activeNav === $href ? 'active' : '' ?>"><?= e($label) ?></a>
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
$(function () {
    // Format relative due dates with Moment.js
    $('.js-relative-date').each(function () {
        const rawDate = $(this).data('date');
        if (rawDate) {
            const rel = moment(rawDate, 'YYYY-MM-DD').endOf('day').fromNow();
            $(this).text('(' + rel + ')');
        }
    });

    // Live progress slider readout with jQuery
    $('#progressRange').on('input change', function () {
        const val = parseInt($(this).val(), 10) || 0;
        $('#progressValue').text(val + '%');
        if (val === 100) {
            $('#idStatus option').filter(function () {
                return $(this).text().trim() === 'Completed';
            }).prop('selected', true);
        }
    });
    $('#idStatus').on('change', function () {
        const selectedName = $(this).find('option:selected').text().trim();
        if (selectedName === 'Completed' && $('#progressRange').length) {
            $('#progressRange').val(100).trigger('input');
        }
    });
});
</script>
</body>
</html>
    <?php
}