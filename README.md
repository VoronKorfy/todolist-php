# TaskManager - PHP / MySQL

## Features

Task CRUD with Easy/Medium/Hard difficulty, archive/restore/Trash recovery, subtasks, cycle-checked dependencies, repeat schedules, status quick updates, Today planner, monthly Calendar, Kanban board, colored categories and tags with usage counts, filters, sorting, pagination, CSV/ICS export, print view, dashboard charts, completion analytics, overdue/upcoming lists, and due-date alerts.

## Requirements

- PHP 8.3+
- MySQL 8+ / MariaDB compatible
- PDO MySQL extension
- Chart.js loads through a CDN for charts; PHP handles filtering and date labels

## Local Setup

1. Create/select an empty database, then import `sql/schema.sql`. It does not create, drop, or select a database.
2. For an existing database, take a backup, then run `sql/migration_v2.sql`, `sql/migration_v3.sql`, and `sql/migration_v4.sql` in order. All migrations are safe to rerun.
3. Copy `config/database.example.php` to `config/database.php`, or set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS`.
4. Start PHP: `php -S localhost:8000`.
5. Open `http://localhost:8000/index.php`.

## Alwaysdata Deployment

1. Create a MySQL database in Alwaysdata and select it in phpMyAdmin. For a fresh install import `sql/schema.sql`; for an existing install back it up and apply `migration_v2.sql`, `migration_v3.sql`, then `migration_v4.sql`. The migration scripts contain no `USE` statement; choose the intended schema in the hosting SQL interface before importing.
2. Upload the project into the site directory.
3. Configure `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the hosting environment. The build archive intentionally omits the local `config/database.php`.
4. Set the PHP timezone to `Asia/Baku`; the application calls `date_default_timezone_set('Asia/Baku')` and PDO sets `+04:00`.
5. Ensure public PHP files and `css/` are readable, and upload `.htaccess` and `.user.ini`. The Apache rules deny direct web access to source, SQL, config, and tests; `.user.ini` disables browser-visible PHP errors and enables server-side error logging.
6. If the hosting panel overrides per-directory PHP settings, set `display_errors=Off` and `log_errors=On` there as well.
7. Optionally set `APP_ACCESS_USER` and a random `APP_ACCESS_PASSWORD` of at least 16 characters to enable HTTPS-only Basic authentication. Keep the password in the hosting environment, never in the archive.

## ERD

```text
categories (1) --------< tasks >-------- (1) priorities
                           |  \                 \---- (1) statuses
                           |   \__ parentTaskId (self-referencing subtasks)
                           |   \__ task_dependencies (requires/requires-by tasks)
                           |   \__ (0..1) task_recurrences
                           |
                           >--------< tasks_tags >-------- (1) tags
```

`tasks_tags` is the associative table for the tasks-to-tags many-to-many relationship. Its primary key is `(idTask, idTag)`. All lookup and task foreign keys use InnoDB constraints. `tasks.completedAt` records when completion occurred for accurate monthly reports. `tasks.difficulty` is an Easy/Medium/Hard enum with a stable Medium default; category and tag colors are validated six-digit hex values.
`task_dependencies` uses the pair `(idTask, dependsOnTask)` as its primary key and rejects cycles in application logic. `task_recurrences` stores schedule rules; each generated occurrence is linked back to its recurrence row. `deletedAt` implements recoverable Trash without erasing task history.

## Business Rules

Completed tasks always have progress `100%`. Setting progress to `100%` also selects Completed. Cancelled tasks are excluded from completion-rate denominators and overdue calculations. Overdue tasks require a deadline earlier than today and a status other than Completed or Cancelled.

## Security Measures

Database access uses PDO prepared statements. Output is escaped with UTF-8-safe HTML escaping, and Chart.js datasets use hexadecimal JSON encoding. All state-changing POST forms use a session CSRF token. Sessions use strict mode and HttpOnly/SameSite cookie settings, with Secure enabled over HTTPS. Server-side validation rejects invalid dates, identifiers, lengths, progress values, and tag selections.

## Tests

All project and contract tests run with PHP; Node.js is not required by the application or its test suite. Run markup/SQL contract checks with `php tests/contracts.php` and the database-independent unit suite with `php tests/run_tests.php --unit-only`.

The PHP integration suite requires an isolated MySQL database whose name ends in `_test`. Set `APP_ENV=test`, `TEST_DB_HOST`, `TEST_DB_NAME`, `TEST_DB_USER`, and `TEST_DB_PASS` explicitly before running `php tests/run_tests.php`. Credentials are mandatory so tests never fall back to `config/database.php`; the PHP suite also refuses web execution and database names without the `_test` suffix.

GitHub Actions runs PHP linting, PHP contract and unit tests, and the full integration suite against a disposable MySQL 8 service.

## SQL Bonus

`sql/bonus_queries.sql` includes JOIN, LEFT JOIN, RIGHT JOIN, WHERE, GROUP BY, HAVING, ORDER BY, and NULL/NOT NULL examples. `sql/migration_v3.sql` adds subtasks, cycle-checked dependencies, repeat schedules, and soft-delete support. `sql/migration_v4.sql` adds difficulty and category/tag colors.

## Submission Package

Run `powershell -ExecutionPolicy Bypass -File build_submission.ps1` to generate `TaskManager_PHP_MySQL_Ilyasli_Nilufar.zip` without Git metadata, IDE folders, or local database credentials.

## 10-20 Line Project Report

TaskManager is a responsive dark-theme PHP 8.3 application using PDO and the repository pattern.
The database is normalized into categories, priorities, statuses, tasks, tags, and an associative tasks_tags table.
Tasks support CRUD, archive, recoverable Trash, subtasks, and task dependencies.
The status and progress fields are synchronized server-side to preserve the Completed and 100 percent invariant.
Cancelled tasks are excluded from completion rates and overdue counts.
The Today page groups overdue, due-today, next-seven-day, and in-progress tasks using Asia/Baku dates. The monthly Calendar uses a Monday-first grid with per-day task creation links.
The dashboard supports due/created date, category, status, priority, tag, and difficulty filters.
It provides status, priority, difficulty, category, tag, and monthly charts plus early-completion and average-duration metrics.
Overdue and upcoming task tables highlight deadline risks.
The task list includes search, sorting, pagination, CSV export, ICS calendar export, and print support.
Category and tag maintenance supports create, update, delete, color selection, and active/archived usage counts; category deletion can reassign tasks transactionally.
The application uses parameterized PDO queries and InnoDB foreign keys.
The `Asia/Baku` timezone is applied consistently in PHP and MySQL session settings.
Alwaysdata-compatible configuration and database migration scripts are included.
Recurring schedules generate the next dated occurrence on completion, while dependency cycles are rejected.
