-- Subtasks, dependencies, soft deletion, and recurring task occurrences.
-- Select the target database first; this migration is safe to rerun.
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(32) NOT NULL PRIMARY KEY,
  appliedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='deletedAt')=0,
  'ALTER TABLE tasks ADD COLUMN deletedAt TIMESTAMP NULL DEFAULT NULL', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='parentTaskId')=0,
  'ALTER TABLE tasks ADD COLUMN parentTaskId INT UNSIGNED NULL', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='idRecurrence')=0,
  'ALTER TABLE tasks ADD COLUMN idRecurrence INT UNSIGNED NULL', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

CREATE TABLE IF NOT EXISTS task_dependencies (
  idTask INT UNSIGNED NOT NULL,
  dependsOnTask INT UNSIGNED NOT NULL,
  createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idTask, dependsOnTask),
  INDEX idx_dependency_target (dependsOnTask),
  CONSTRAINT chk_task_dependency_not_self CHECK (idTask <> dependsOnTask),
  CONSTRAINT fk_dependency_task FOREIGN KEY (idTask) REFERENCES tasks (idTask) ON DELETE CASCADE,
  CONSTRAINT fk_dependency_target FOREIGN KEY (dependsOnTask) REFERENCES tasks (idTask) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS task_recurrences (
  idRecurrence INT UNSIGNED NOT NULL AUTO_INCREMENT,
  idTemplateTask INT UNSIGNED DEFAULT NULL,
  frequency ENUM('daily', 'weekly', 'monthly', 'yearly') NOT NULL,
  intervalCount TINYINT UNSIGNED NOT NULL DEFAULT 1,
  endsOn DATE DEFAULT NULL,
  nextDueDate DATE NOT NULL,
  isEnabled TINYINT(1) NOT NULL DEFAULT 1,
  createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idRecurrence),
  UNIQUE KEY uq_recurrence_template (idTemplateTask),
  INDEX idx_recurrence_next (isEnabled, nextDueDate),
  CONSTRAINT chk_recurrence_interval CHECK (intervalCount BETWEEN 1 AND 365),
  CONSTRAINT fk_recurrence_template FOREIGN KEY (idTemplateTask) REFERENCES tasks (idTask) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE task_recurrences
  MODIFY COLUMN intervalCount SMALLINT UNSIGNED NOT NULL DEFAULT 1;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='task_recurrences' AND COLUMN_NAME='anchorDay')=0,
  'ALTER TABLE task_recurrences ADD COLUMN anchorDay TINYINT UNSIGNED NULL AFTER intervalCount', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='task_recurrences' AND COLUMN_NAME='anchorMonth')=0,
  'ALTER TABLE task_recurrences ADD COLUMN anchorMonth TINYINT UNSIGNED NULL AFTER anchorDay', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
UPDATE task_recurrences r
JOIN tasks t ON t.idTask=r.idTemplateTask
SET r.anchorDay=DAY(t.dueDate), r.anchorMonth=MONTH(t.dueDate)
WHERE r.anchorDay IS NULL OR r.anchorMonth IS NULL;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_deleted')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_deleted (deletedAt)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_parent')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_parent (parentTaskId)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='idx_tasks_recurrence')=0,
  'ALTER TABLE tasks ADD INDEX idx_tasks_recurrence (idRecurrence)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND INDEX_NAME='uq_recurrence_occurrence')=0,
  'ALTER TABLE tasks ADD UNIQUE KEY uq_recurrence_occurrence (idRecurrence,dueDate)', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND CONSTRAINT_NAME='fk_tasks_parent')=0,
  'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_parent FOREIGN KEY (parentTaskId) REFERENCES tasks (idTask) ON DELETE SET NULL', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND CONSTRAINT_NAME='fk_tasks_recurrence')=0,
  'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_recurrence FOREIGN KEY (idRecurrence) REFERENCES task_recurrences (idRecurrence) ON DELETE SET NULL', 'SELECT 1');
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

INSERT IGNORE INTO schema_migrations (version) VALUES ('3');
