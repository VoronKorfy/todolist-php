-- Repeatable MySQL 8 / MariaDB migration. Select the target database first.
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(32) NOT NULL PRIMARY KEY,
  appliedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO statuses (statusName) VALUES ('Cancelled');

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='isArchived') = 0,
  'ALTER TABLE tasks ADD COLUMN isArchived TINYINT(1) NOT NULL DEFAULT 0 AFTER progress',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='completedAt') = 0,
  'ALTER TABLE tasks ADD COLUMN completedAt TIMESTAMP NULL DEFAULT NULL AFTER updatedAt',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_status_due')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_status_due (idStatus, dueDate)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_priority_due')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_priority_due (idPriority, dueDate)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_category_due')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_category_due (idCategory, dueDate)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_completed')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_completed (completedAt)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_archived_due')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_archived_due (isArchived, dueDate)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks_tags' AND INDEX_NAME='uq_task_tag')>0,
  'ALTER TABLE tasks_tags DROP INDEX uq_task_tag', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @primary_columns = (
  SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks_tags' AND INDEX_NAME='PRIMARY'
);
SET @ddl = IF(@primary_columns IS NULL,
  'ALTER TABLE tasks_tags ADD PRIMARY KEY (idTask, idTag)',
  IF(@primary_columns <> 'idTask,idTag',
    'ALTER TABLE tasks_tags DROP PRIMARY KEY, ADD PRIMARY KEY (idTask, idTag)',
    'SELECT 1'
  )
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

UPDATE tasks t
JOIN statuses s ON s.idStatus=t.idStatus
SET t.completedAt=COALESCE(t.completedAt,t.updatedAt), t.progress=100
WHERE s.statusName='Completed' AND (t.completedAt IS NULL OR t.progress<>100);

INSERT IGNORE INTO schema_migrations (version) VALUES ('2');
