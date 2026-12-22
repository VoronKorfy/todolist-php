<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$read = static function (string $relativePath) use ($root): string {
    $path = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException("Unable to read {$relativePath}");
    }
    return $contents;
};

$tests = [];
$tests[] = ['shared layout provides language, viewport, navigation, and cache-busted CSS', static function () use ($read): void {
    $layout = $read('src/Layout.php');
    foreach ([
        '~<html lang="en">~',
        '~name="viewport"[^>]+width=device-width~',
        '~<nav class="nav-links" aria-label="Main navigation">~',
        '~css/style\.css\?v=~',
    ] as $pattern) {
        if (preg_match($pattern, $layout) !== 1) {
            throw new RuntimeException("Missing layout contract: {$pattern}");
        }
    }
}];
$tests[] = ['Apache rules deny private source and configuration paths', static function () use ($read): void {
    $rules = $read('.htaccess');
    if (preg_match('~RewriteRule \^\(\?:config\|src\|sql\|tests\)\(\?:/\|\$\) - \[F,L\]~', $rules) !== 1) {
        throw new RuntimeException('Private project directories are not denied');
    }
}];
$tests[] = ['all application pages use the shared layout', static function () use ($read): void {
    foreach (['index.php', 'list.php', 'edit.php', 'kanban.php', 'dashboard.php', 'settings.php', 'today.php', 'calendar.php'] as $page) {
        if (strpos($read($page), "require_once __DIR__ . '/src/Layout.php'") === false) {
            throw new RuntimeException("{$page} does not use the shared layout");
        }
    }
}];
$tests[] = ['navigation preserves Dashboard and links directly to Statistics', static function () use ($read): void {
    $layout = $read('src/Layout.php');
    $dashboard = $read('dashboard.php');
    if (strpos($layout, "'dashboard.php' => 'Dashboard'") === false
        || strpos($layout, "'dashboard.php#statistics' => 'Statistics'") === false
        || strpos($dashboard, '<div class="charts-grid" id="statistics">') === false) {
        throw new RuntimeException('Dashboard and Statistics navigation must remain separately accessible');
    }
}];
$tests[] = ['All Tasks navigation explicitly leaves the archived view', static function () use ($read): void {
    $layout = $read('src/Layout.php');
    $list = $read('list.php');
    if (strpos($layout, "'list.php?view=active' => 'All Tasks'") === false
        || strpos($list, "'active' => 'list.php?view=active'") === false) {
        throw new RuntimeException('All Tasks navigation must explicitly select the active list view');
    }
}];
$tests[] = ['settings page has a semantic primary heading', static function () use ($read): void {
    if (preg_match('~<main\b[^>]*>[\s\S]*?<h1>\s*Categories\s*&amp;\s*Tags\s*</h1>~', $read('settings.php')) !== 1) {
        throw new RuntimeException('Categories & Tags page must have a primary heading');
    }
}];
$tests[] = ['every POST form contains one CSRF token and its handler verifies it', static function () use ($read): void {
    $postForms = 0;
    foreach (['index.php', 'list.php', 'edit.php', 'kanban.php', 'dashboard.php', 'settings.php'] as $page) {
        $source = $read($page);
        preg_match_all('~<form\b[^>]*>.*?</form>~is', $source, $matches);
        foreach ($matches[0] as $form) {
            preg_match('~\bmethod\s*=\s*["\']([^"\']+)["\']~i', $form, $methodMatch);
            if (strtolower($methodMatch[1] ?? 'get') !== 'post') {
                continue;
            }
            $postForms++;
            preg_match_all('~name=["\']_csrf["\']~i', $form, $tokens);
            if (count($tokens[0]) !== 1) {
                throw new RuntimeException("{$page} POST form must contain exactly one CSRF token");
            }
        }
        if (preg_match('~\bmethod\s*=\s*["\']post["\']~i', $source) === 1
            && strpos($source, 'Session::verifyCsrf()') === false) {
            throw new RuntimeException("{$page} POST handler does not verify CSRF");
        }
    }
    if ($postForms < 10) {
        throw new RuntimeException('Expected coverage across task and lookup forms');
    }
}];
$tests[] = ['list view safely defaults when the optional view parameter is absent', static function () use ($read): void {
    $source = $read('list.php');
    if (preg_match('~\$requestedView\s*=\s*\(string\)\s*\(\$activeFilters\[\'view\'\]\s*\?\?\s*\'active\'\)~', $source) !== 1
        || preg_match('~\(string\)\s*\$activeFilters\[\'view\'\]~', $source) === 1) {
        throw new RuntimeException('Optional list view is not read safely');
    }
}];
$tests[] = ['restoring archived or trashed tasks redirects to active tasks', static function () use ($read): void {
    if (substr_count($read('list.php'), "\$redirect = 'list.php?view=active';") !== 2) {
        throw new RuntimeException('Both restore actions must redirect to active tasks');
    }
}];
$tests[] = ['dashboard charts have accessible labels and safe inline JSON encoding', static function () use ($read): void {
    $source = $read('dashboard.php');
    $css = $read('css/style.css');
    preg_match_all('~<canvas\b[^>]*role="img"[^>]*aria-label=~i', $source, $canvases);
    if (count($canvases[0]) !== 6
        || substr_count($source, 'class="chart-plot"') !== 6
        || preg_match('~JSON_HEX_TAG\s*\|\s*JSON_HEX_AMP\s*\|\s*JSON_HEX_APOS\s*\|\s*JSON_HEX_QUOT~', $source) !== 1
        || preg_match('~\.chart-plot\s*\{[^}]*position:\s*relative;[^}]*min-height:\s*0;[^}]*flex:\s*1\s+1\s+auto;~', $css) !== 1
        || preg_match('~@media\s*\(max-width:\s*900px\)\s*\{[^}]*\.navbar\s*\{\s*position:\s*static;~s', $css) !== 1
        || preg_match('~\.dashboard-tables\s*>\s*\.card\s*\{[^}]*min-width:\s*0;~', $css) !== 1
        || preg_match('~\.charts-grid,\s*\.dashboard-tables\s*\{\s*grid-template-columns:\s*minmax\(0,\s*1fr\);~', $css) !== 1) {
        throw new RuntimeException('Dashboard chart accessibility or JSON encoding contract failed');
    }
}];
$tests[] = ['new task workflow pages and difficulty migration are integrated safely', static function () use ($read): void {
    $migration = $read('sql/migration_v4.sql');
    $repository = $read('src/Repository/TaskRepository.php');
    $calendar = $read('calendar.php');
    foreach (['today.php', 'calendar.php'] as $page) {
        if (strpos($read($page), "require_once __DIR__ . '/src/Repository/TaskRepository.php'") === false) {
            throw new RuntimeException("{$page} must load task data from the repository");
        }
    }
    if (preg_match('~^\s*USE\b~im', $migration) === 1
        || strpos($migration, "VALUES ('4')") === false
        || strpos($repository, "['Easy', 'Medium', 'Hard']") === false
        || strpos($repository, 'getTodayGroups') === false
        || strpos($repository, 'getCalendarTasks') === false
        || strpos($repository, "s.statusName NOT IN ('Completed','Cancelled')") === false
        || strpos($calendar, "monday this week") === false
        || strpos($calendar, 'index.php?dueDate=') === false) {
        throw new RuntimeException('Difficulty migration or SQL-powered calendar features are incomplete');
    }
}];
$tests[] = ['lookup colors and counts are managed with safe reassignment', static function () use ($read): void {
    $lookup = $read('src/Repository/LookupRepository.php');
    $settings = $read('settings.php');
    $css = $read('css/style.css');
    if (strpos($lookup, "/^#[0-9a-fA-F]{6}$/") === false
        || strpos($lookup, 'getCategoryTaskCounts') === false
        || strpos($lookup, 'getTagTaskCounts') === false
        || strpos($lookup, 'beginTransaction()') === false
        || strpos($settings, 'replacementCategory') === false
        || strpos($settings, 'class="lookup-usage"') === false
        || preg_match('~\.crud-row\s*\{\s*display:\s*grid;~', $css) !== 1
        || preg_match('~\.tag-crud-form\s*\{\s*grid-template-columns:~', $css) !== 1
        || substr_count($settings, 'type="color"') !== 4) {
        throw new RuntimeException('Lookup color validation, counts, or transactional category reassignment is missing');
    }
}];
$tests[] = ['calendar and Today styles are not restricted to reduced-motion mode', static function () use ($read): void {
    $css = $read('css/style.css');
    if (preg_match('~animation-iteration-count:\s*1\s*!important;\s*\}\s*\}\s*\.color-label\s*\{~', $css) !== 1
        || preg_match('~\.calendar-grid\s*\{\s*display:\s*grid;~', $css) !== 1
        || preg_match('~\.today-groups\s*\{\s*display:\s*grid;~', $css) !== 1) {
        throw new RuntimeException('Calendar, Today, and color styles must apply regardless of motion preference');
    }
}];
$tests[] = ['dashboard tag distribution counts filtered active task rows', static function () use ($read): void {
    $source = $read('src/Repository/TaskRepository.php');
    if (preg_match('~COUNT\(DISTINCT t\.idTask\)\s+AS totalTasks~', $source) !== 1) {
        throw new RuntimeException('Tag distribution must count only tasks surviving its active-task join');
    }
}];
$tests[] = ['Kanban filtering is an accessible GET form handled by PHP', static function () use ($read): void {
    $kanban = $read('kanban.php');
    $css = $read('css/style.css');
    if (preg_match('~<form method="get" action="kanban\.php" class="filter-bar kanban-filter" aria-label="Filter Kanban tasks">~', $kanban) !== 1
        || preg_match('~<label for="kanbanSearch">Search tasks</label>\s*<input type="search" id="kanbanSearch" name="search"~', $kanban) !== 1
        || strpos($kanban, "\$taskRepo->findAll(['sort' => 'priority_desc', 'search' => \$search, 'difficulty' => \$difficulty])") === false
        || strpos($kanban, "$('.js-kanban-card')") !== false
        || strpos($kanban, 'indexOf(q)') !== false
        || preg_match('~\.kanban-column\s*\{~', $css) !== 1
        || preg_match('~\.kanban-progress-value\s*\{~', $css) !== 1) {
        throw new RuntimeException('Kanban must use the server-side task filter');
    }
}];
$tests[] = ['CSV export writes one escaped header followed by escaped task rows', static function () use ($read): void {
    $source = $read('export_csv.php');
    $headerWrite = strpos($source, "writeCsvRow(\$output, [");
    $taskLoop = strpos($source, 'foreach ($tasks as $task)');
    if ($headerWrite === false
        || $taskLoop === false
        || $headerWrite > $taskLoop
        || substr_count($source, 'writeCsvRow($output,') !== 2) {
        throw new RuntimeException('CSV export must write its header once before task rows');
    }
}];
$tests[] = ['production settings hide PHP errors and log them server-side', static function () use ($read): void {
    $settings = $read('.user.ini');
    if (preg_match('~^\s*display_errors\s*=\s*Off\s*$~im', $settings) !== 1
        || preg_match('~^\s*display_startup_errors\s*=\s*Off\s*$~im', $settings) !== 1
        || preg_match('~^\s*log_errors\s*=\s*On\s*$~im', $settings) !== 1
        || preg_match('~RewriteRule \(\^\|/\)\\\.~', $read('.htaccess')) !== 1
        || strpos($read('.htaccess'), '\.user\.ini') === false) {
        throw new RuntimeException('Production PHP error handling or private ini protection is missing');
    }
}];
$tests[] = ['shared layout provides a local favicon', static function () use ($read): void {
    if (strpos($read('src/Layout.php'), 'href="css/favicon.svg"') === false
        || strpos($read('css/favicon.svg'), '<svg') === false) {
        throw new RuntimeException('The local favicon is not linked or present');
    }
}];
$tests[] = ['charts are the only third-party JavaScript library used by the app', static function () use ($read): void {
    $layout = $read('src/Layout.php');
    $dashboard = $read('dashboard.php');
    if (preg_match('~<script[^>]+src="https?://~i', $layout) === 1
        || strpos($dashboard, 'https://cdn.jsdelivr.net/npm/chart.js') === false
        || strpos($layout, 'moment(') !== false
        || strpos($layout, '$(function') !== false) {
        throw new RuntimeException('Unnecessary external JavaScript dependency remains');
    }
}];
$tests[] = ['styles preserve the original dark theme, responsive layout, and print mode', static function () use ($read): void {
    $css = $read('css/style.css');
    foreach ([
        '~font-family:\s*\'Poppins\',\s*sans-serif~',
        '~background-color:\s*var\(--bg\)~',
        '~repeating-linear-gradient~',
        '~--primary:\s*#d287af~i',
        '~--accent:\s*#ff8b8b~i',
        '~@media\s*\(max-width:\s*600px\)~',
        '~@media\s+print~',
        '~\.task-progress-value\s*\{~',
    ] as $pattern) {
        if (preg_match($pattern, $css) !== 1) {
            throw new RuntimeException("Missing style contract: {$pattern}");
        }
    }
}];
$tests[] = ['horizontal form buttons align with their input and select controls', static function () use ($read): void {
    $css = $read('css/style.css');
    $settings = $read('settings.php');
    foreach ([
        '~\.filter-bar\s+input,[\r\n\s]*\.filter-bar\s+select,[\r\n\s]*\.filter-bar\s+textarea\s*\{[^}]*margin-bottom:\s*0;~',
        '~\.dashboard-filter\s*\{\s*grid-template-columns:\s*repeat\(4,\s*minmax\(0,\s*1fr\)\);~',
        '~\.kanban-filter\s*\{\s*grid-template-columns:\s*minmax\(0,\s*1fr\)\s+minmax\(150px,\s*auto\)\s+auto\s+auto;~',
        '~\.kanban-filter\s+\.btn\s*\{[^}]*min-width:\s*120px;~',
        '~\.lookup-add-form,\s*\.crud-row\s*\{[^}]*align-items:\s*center;~',
        '~\.crud-form,\s*\.tag-crud-form\s*\{[^}]*align-items:\s*center;~',
        '~\.kanban-task-controls\s+\.btn\s*\{[^}]*min-height:\s*42px;~',
    ] as $pattern) {
        if (preg_match($pattern, $css) !== 1) {
            throw new RuntimeException("Horizontal control alignment is missing: {$pattern}");
        }
    }
    if (substr_count($settings, 'class="lookup-add-form"') !== 2) {
        throw new RuntimeException('Category and tag add forms must share the aligned control layout');
    }
}];
$tests[] = ['task templates do not reintroduce light inline progress or column colors', static function () use ($read): void {
    foreach (['list.php', 'kanban.php'] as $page) {
        if (preg_match('~#(?:f8fafc|e5e7eb|2563eb)\b~i', $read($page)) === 1) {
            throw new RuntimeException("{$page} contains a light-theme inline color");
        }
    }
}];
$tests[] = ['dashboard filters are server-submitted GET controls', static function () use ($read): void {
    $source = $read('dashboard.php');
    if (preg_match('~<form method="get" action="dashboard\.php" class="filter-bar dashboard-filter">~', $source) !== 1) {
        throw new RuntimeException('Dashboard filter form must submit with GET');
    }
    foreach (['date_from', 'date_to', 'created_from', 'created_to', 'category', 'status', 'priority', 'tag', 'difficulty'] as $name) {
        if (strpos($source, 'name="' . $name . '"') === false) {
            throw new RuntimeException("Dashboard is missing {$name} filter");
        }
    }
}];
$tests[] = ['task and lookup filters have accessible labels and keyboard focus styling', static function () use ($read): void {
    $list = $read('list.php');
    $settings = $read('settings.php');
    if (strpos($list, 'name="search" aria-label="Search task titles or notes"') === false) {
        throw new RuntimeException('Task search input is missing its accessible label');
    }
    foreach (['category', 'priority', 'status', 'tag', 'sort'] as $name) {
        if (preg_match('~name="' . $name . '" aria-label=~', $list) !== 1) {
            throw new RuntimeException("List {$name} filter is missing its accessible label");
        }
    }
    foreach (['New category name', 'Category name', 'New tag name', 'Tag name'] as $label) {
        if (strpos($settings, 'aria-label="' . $label . '"') === false) {
            throw new RuntimeException("Settings input is missing the {$label} label");
        }
    }
    if (preg_match('~:focus-visible\s*\{~', $read('css/style.css')) !== 1
        || preg_match('~prefers-reduced-motion:\s*reduce~', $read('css/style.css')) !== 1) {
        throw new RuntimeException('Keyboard focus or reduced-motion styles are missing');
    }
}];
$tests[] = ['tag edit and delete buttons submit distinct actions', static function () use ($read): void {
    $settings = $read('settings.php');
    if (preg_match('~<button[^>]+name="action" value="update_tag"~', $settings) !== 1
        || preg_match('~<button[^>]+name="action" value="delete_tag"~', $settings) !== 1
        || preg_match('~<input type="hidden" name="action" value="update_tag">~', $settings) === 1) {
        throw new RuntimeException('Tag update and delete actions are ambiguous');
    }
}];
$tests[] = ['fresh schema creates normalized lookup, task, and relation tables', static function () use ($read): void {
    $schema = $read('sql/schema.sql');
    foreach (['categories', 'priorities', 'statuses', 'tasks', 'tags', 'tasks_tags', 'task_dependencies', 'task_recurrences'] as $table) {
        if (preg_match('~CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '~') . '\s*\(~i', $schema) !== 1) {
            throw new RuntimeException("Schema is missing {$table}");
        }
    }
    foreach ([
        '~PRIMARY KEY\s*\(idTask,\s*idTag\)~i',
        '~FOREIGN KEY \(idCategory\) REFERENCES categories~i',
        '~FOREIGN KEY \(idPriority\) REFERENCES priorities~i',
        '~FOREIGN KEY \(idStatus\)\s+REFERENCES statuses~i',
        '~FOREIGN KEY \(idTag\)\s+REFERENCES tags~i',
    ] as $pattern) {
        if (preg_match($pattern, $schema) !== 1) {
            throw new RuntimeException("Schema relationship contract failed: {$pattern}");
        }
    }
}];
$tests[] = ['schema import does not select/create a database or drop user data', static function () use ($read): void {
    if (preg_match('~^\s*USE\b|^\s*CREATE\s+DATABASE\b|^\s*DROP\s+(?:TABLE|DATABASE)\b~im', $read('sql/schema.sql')) === 1) {
        throw new RuntimeException('Fresh schema contains a destructive or database-selecting statement');
    }
}];
$tests[] = ['migrations are repeatable and record their schema versions', static function () use ($read): void {
    $migrationV2 = $read('sql/migration_v2.sql');
    $migrationV3 = $read('sql/migration_v3.sql');
    $migrationV4 = $read('sql/migration_v4.sql');
    if (preg_match('~information_schema\.COLUMNS~i', $migrationV2) !== 1
        || preg_match('~INSERT IGNORE INTO schema_migrations\s*\(version\)\s*VALUES\s*\(\'2\'\)~i', $migrationV2) !== 1
        || preg_match('~information_schema\.STATISTICS~i', $migrationV3) !== 1
        || preg_match('~INSERT IGNORE INTO schema_migrations\s*\(version\)\s*VALUES\s*\(\'3\'\)~i', $migrationV3) !== 1
        || preg_match('~information_schema\.COLUMNS~i', $migrationV4) !== 1
        || preg_match('~INSERT IGNORE INTO schema_migrations\s*\(version\)\s*VALUES\s*\(\'4\'\)~i', $migrationV4) !== 1
        || preg_match('~^\s*USE\b~im', $migrationV4) === 1) {
        throw new RuntimeException('Migration version/idempotence markers are missing');
    }
    foreach ([$migrationV2, $migrationV3, $migrationV4] as $migration) {
        if (preg_match('~^\s*DROP\s+(?:TABLE|DATABASE)\b~im', $migration) === 1) {
            throw new RuntimeException('Migration contains a destructive DROP statement');
        }
    }
}];
$tests[] = ['task schema includes progress, analytics, dependency, and recurrence constraints', static function () use ($read): void {
    $schema = $read('sql/schema.sql');
    foreach ([
        '~CHECK \(progress BETWEEN 0 AND 100\)~i',
        '~completedAt TIMESTAMP NULL~i',
        '~UNIQUE KEY uq_recurrence_occurrence \(idRecurrence, dueDate\)~i',
        '~PRIMARY KEY \(idTask, dependsOnTask\)~i',
        '~FOREIGN KEY \(parentTaskId\) REFERENCES tasks~i',
    ] as $pattern) {
        if (preg_match($pattern, $schema) !== 1) {
            throw new RuntimeException("Task schema contract failed: {$pattern}");
        }
    }
}];
$tests[] = ['bonus SQL demonstrates required joins, aggregation, ordering, and NULL predicates', static function () use ($read): void {
    $queries = $read('sql/bonus_queries.sql');
    foreach (['JOIN', 'LEFT JOIN', 'RIGHT JOIN', 'WHERE', 'GROUP BY', 'HAVING', 'ORDER BY', 'IS NULL', 'IS NOT NULL'] as $keyword) {
        if (preg_match('~\b' . preg_quote($keyword, '~') . '\b~i', $queries) !== 1) {
            throw new RuntimeException("Bonus SQL is missing {$keyword}");
        }
    }
}];
$tests[] = ['CI runs PHP and MySQL checks without Node tooling', static function () use ($read): void {
    $workflow = $read('.github/workflows/tests.yml');
    foreach (['image: mysql:8.0', 'TEST_DB_NAME: todolist_php_test', 'sql/schema.sql', 'sql/migration_v2.sql', 'sql/migration_v3.sql', 'DROP COLUMN difficulty', 'DROP COLUMN color', 'sql/migration_v4.sql', 'php tests/contracts.php', 'php tests/run_tests.php --unit-only', 'php tests/run_tests.php'] as $required) {
        if (strpos($workflow, $required) === false) {
            throw new RuntimeException("CI workflow is missing {$required}");
        }
    }
    if (preg_match('~\b(?:node|npm|npx|playwright)\b~i', $workflow) === 1) {
        throw new RuntimeException('CI workflow should not require Node or Playwright');
    }
}];
$tests[] = ['integration runner refuses to reuse application database credentials', static function () use ($root): void {
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['APP_ENV'] = 'test';
    $environment['TEST_DB_NAME'] = 'todolist_php_test';
    unset($environment['TEST_DB_HOST'], $environment['TEST_DB_USER'], $environment['TEST_DB_PASS']);
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open([PHP_BINARY, $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'run_tests.php'], $descriptors, $pipes, $root, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to launch the isolated integration-runner check');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 2 || !str_contains((string) $stderr, 'explicit TEST_DB_HOST')) {
        throw new RuntimeException("Integration runner did not fail closed: {$stdout} {$stderr}");
    }
}];

$passed = 0;
$failed = 0;
foreach ($tests as [$name, $run]) {
    try {
        $run();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        $failed++;
        echo "[FAIL] {$name}: {$error->getMessage()}\n";
    }
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed === 0 ? 0 : 1);
