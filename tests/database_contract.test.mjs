import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');
const schema = read('sql/schema.sql');
const migrationV2 = read('sql/migration_v2.sql');
const migrationV3 = read('sql/migration_v3.sql');
const bonusQueries = read('sql/bonus_queries.sql');
const workflow = read('.github/workflows/tests.yml');

test('fresh schema creates normalized lookup, task, association, and relation tables', () => {
    for (const table of ['categories', 'priorities', 'statuses', 'tasks', 'tags', 'tasks_tags', 'task_dependencies', 'task_recurrences']) {
        assert.match(schema, new RegExp(`CREATE TABLE IF NOT EXISTS ${table}\\s*\\(`), `${table} should be created`);
    }
    assert.match(schema, /PRIMARY KEY\s*\(idTask,\s*idTag\)/);
    assert.match(schema, /FOREIGN KEY \(idCategory\) REFERENCES categories/);
    assert.match(schema, /FOREIGN KEY \(idPriority\) REFERENCES priorities/);
    assert.match(schema, /FOREIGN KEY \(idStatus\)\s+REFERENCES statuses/);
    assert.match(schema, /FOREIGN KEY \(idTag\)\s+REFERENCES tags/);
});

test('schema import does not select/create a database or drop user data', () => {
    assert.doesNotMatch(schema, /^\s*USE\b/im);
    assert.doesNotMatch(schema, /^\s*CREATE\s+DATABASE\b/im);
    assert.doesNotMatch(schema, /^\s*DROP\s+(?:TABLE|DATABASE)\b/im);
});

test('both migrations are repeatable and record their schema versions', () => {
    assert.match(migrationV2, /information_schema\.COLUMNS/);
    assert.match(migrationV2, /INSERT IGNORE INTO schema_migrations\s*\(version\)\s*VALUES\s*\('2'\)/i);
    assert.match(migrationV3, /information_schema\.STATISTICS/);
    assert.match(migrationV3, /INSERT IGNORE INTO schema_migrations\s*\(version\)\s*VALUES\s*\('3'\)/i);
    for (const migration of [migrationV2, migrationV3]) {
        assert.doesNotMatch(migration, /^\s*DROP\s+(?:TABLE|DATABASE)\b/im);
    }
});

test('tasks schema includes business rules, analytics, dependency, and recurrence constraints', () => {
    assert.match(schema, /CHECK \(progress BETWEEN 0 AND 100\)/);
    assert.match(schema, /completedAt TIMESTAMP NULL/);
    assert.match(schema, /UNIQUE KEY uq_recurrence_occurrence \(idRecurrence, dueDate\)/);
    assert.match(schema, /PRIMARY KEY \(idTask, dependsOnTask\)/);
    assert.match(schema, /FOREIGN KEY \(parentTaskId\) REFERENCES tasks/);
});

test('bonus SQL demonstrates required joins, aggregation, ordering, and NULL predicates', () => {
    for (const pattern of [
        /\bJOIN\b/i,
        /\bLEFT JOIN\b/i,
        /\bRIGHT JOIN\b/i,
        /\bWHERE\b/i,
        /\bGROUP BY\b/i,
        /\bHAVING\b/i,
        /\bORDER BY\b/i,
        /\bIS NULL\b/i,
        /\bIS NOT NULL\b/i,
    ]) {
        assert.match(bonusQueries, pattern);
    }
});

test('CI uses a disposable MySQL test database and runs all available suites', () => {
    assert.match(workflow, /image:\s*mysql:8\.0/);
    assert.match(workflow, /TEST_DB_NAME:\s*todolist_php_test/);
    assert.match(workflow, /sql\/schema\.sql/);
    assert.match(workflow, /sql\/migration_v2\.sql/);
    assert.match(workflow, /sql\/migration_v3\.sql/);
    assert.match(workflow, /npm run test:contracts/);
    assert.match(workflow, /npx playwright install --with-deps chromium/);
    assert.match(workflow, /php tests\/run_tests\.php$/m);
    assert.match(workflow, /npm run test:e2e/);
});

test('integration runner refuses to reuse application database credentials', () => {
    const env = { ...process.env, APP_ENV: 'test', TEST_DB_NAME: 'todolist_php_test' };
    delete env.TEST_DB_HOST;
    delete env.TEST_DB_USER;
    delete env.TEST_DB_PASS;
    const result = spawnSync('php', ['tests/run_tests.php'], { encoding: 'utf8', env });
    assert.equal(result.status, 2, result.stderr);
    assert.match(result.stderr, /explicit TEST_DB_HOST.*TEST_DB_PASS/);
});
