import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');
const layout = read('src/Layout.php');
const css = read('css/style.css');
const pages = ['index.php', 'list.php', 'edit.php', 'kanban.php', 'dashboard.php', 'settings.php'];

test('shared layout declares English, responsive viewport, accessible navigation, and cache-busted CSS', () => {
    assert.match(layout, /<html lang="en">/);
    assert.match(layout, /name="viewport"[^>]+width=device-width/);
    assert.match(layout, /<nav class="nav-links" aria-label="Main navigation">/);
    assert.match(layout, /css\/style\.css\?v=/);
});

test('Apache denies direct access to private config, test, and tooling files', () => {
    const rules = read('.htaccess');
    assert.match(rules, /RewriteRule \^\(\?:config\|src\|sql\|tests\)/);
    assert.match(rules, /package\(\?:-lock\)\?\\\.json/);
    assert.match(rules, /playwright\\\.config\\\.mjs/);
});

test('every page uses the shared layout', () => {
    for (const page of pages) {
        assert.match(read(page), /require_once __DIR__ \. '\/src\/Layout\.php'/, `${page} should use the shared layout`);
    }
});

test('every state-changing form has exactly one CSRF token', () => {
    let postForms = 0;
    for (const page of pages) {
        const source = read(page);
        const forms = source.matchAll(/<form\b[^>]*>[\s\S]*?<\/form>/gi);
        for (const [form] of forms) {
            const method = form.match(/\bmethod\s*=\s*["']([^"']+)["']/i)?.[1]?.toLowerCase() ?? 'get';
            if (method !== 'post') continue;
            postForms++;
            const tokenCount = [...form.matchAll(/name=["']_csrf["']/gi)].length;
            assert.equal(tokenCount, 1, `${page} POST form must contain one CSRF token`);
        }
        if (/\bmethod\s*=\s*["']post["']/i.test(source)) {
            assert.match(source, /Session::verifyCsrf\(\)/, `${page} POST handlers must validate CSRF`);
        }
    }
    assert.ok(postForms >= 10, 'expected coverage across task and lookup workflows');
});

test('list filter defaults safely when the optional view query parameter is absent', () => {
    const source = read('list.php');
    assert.match(source, /\$requestedView\s*=\s*\(string\)\s*\(\$activeFilters\['view'\]\s*\?\?\s*'active'\)/);
    assert.doesNotMatch(source, /\(string\)\s*\$activeFilters\['view'\]/);
});

test('restoring archived or trashed tasks redirects back to active tasks', () => {
    const source = read('list.php');
    assert.equal([...source.matchAll(/\$redirect = 'list\.php\?view=active';/g)].length, 2);
});

test('dashboard charts expose accessible names and encode data for safe inline JSON', () => {
    const source = read('dashboard.php');
    assert.equal([...source.matchAll(/<canvas\b[^>]*role="img"[^>]*aria-label=/g)].length, 5);
    assert.match(source, /JSON_HEX_TAG\s*\|\s*JSON_HEX_AMP\s*\|\s*JSON_HEX_APOS\s*\|\s*JSON_HEX_QUOT/);
});

test('Kanban quick filter is accessible and targets task cards', () => {
    const source = read('kanban.php');
    assert.match(source, /id="kanbanQuickFilter"[^>]+aria-label="Filter Kanban tasks"/);
    assert.match(source, /['"]\.js-kanban-card['"]/);
    assert.match(css, /\.kanban-column\s*\{/);
    assert.match(css, /\.kanban-progress-value\s*\{/);
});

test('styles preserve the original dark palette and responsive/print layouts', () => {
    assert.match(css, /font-family:\s*'Poppins',\s*sans-serif/);
    assert.match(css, /background-color:\s*var\(--bg\)/);
    assert.match(css, /repeating-linear-gradient/);
    assert.match(css, /--primary:\s*#d287af/i);
    assert.match(css, /--accent:\s*#ff8b8b/i);
    assert.match(css, /@media\s*\(max-width:\s*600px\)/);
    assert.match(css, /@media\s+print/);
    assert.match(css, /\.task-progress-value\s*\{/);
});

test('application templates do not reintroduce light inline progress/column colors', () => {
    for (const page of ['list.php', 'kanban.php']) {
        const source = read(page);
        assert.doesNotMatch(source, /#(?:f8fafc|e5e7eb|2563eb)\b/i, `${page} should use theme classes`);
    }
});

test('dashboard filters are server-submitted GET controls', () => {
    const source = read('dashboard.php');
    assert.match(source, /<form method="get" action="dashboard\.php" class="filter-bar dashboard-filter">/);
    for (const name of ['date_from', 'date_to', 'category', 'status', 'priority', 'tag']) {
        assert.match(source, new RegExp(`name="${name}"`), `dashboard should expose ${name} filtering`);
    }
});

test('task and lookup filters have accessible names and keyboard focus styling', () => {
    const list = read('list.php');
    const settings = read('settings.php');
    assert.match(list, /name="search" aria-label="Search task titles or notes"/);
    for (const filter of ['category', 'priority', 'status', 'tag', 'sort']) {
        assert.match(list, new RegExp(`name="${filter}" aria-label=`));
    }
    for (const label of ['New category name', 'Category name', 'New tag name', 'Tag name']) {
        assert.ok(settings.includes(`aria-label="${label}"`), `settings input should label ${label}`);
    }
    assert.match(css, /:focus-visible\s*\{/);
    assert.match(css, /prefers-reduced-motion:\s*reduce/);
});

test('tag edit and delete buttons submit unambiguous actions', () => {
    const settings = read('settings.php');
    assert.match(settings, /<button[^>]+name="action" value="update_tag"/);
    assert.match(settings, /<button[^>]+name="action" value="delete_tag"/);
    assert.doesNotMatch(settings, /<input type="hidden" name="action" value="update_tag">/);
});
