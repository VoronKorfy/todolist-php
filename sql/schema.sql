CREATE TABLE IF NOT EXISTS categories (
  idCategory TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  categoryName VARCHAR(50) NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#64748b',
  PRIMARY KEY (idCategory),
  UNIQUE KEY uq_category_name (categoryName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS priorities (
  idPriority TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  priorityLevel VARCHAR(20) NOT NULL,
  PRIMARY KEY (idPriority),
  UNIQUE KEY uq_priority_level (priorityLevel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS statuses (
  idStatus TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  statusName VARCHAR(50) NOT NULL,
  PRIMARY KEY (idStatus),
  UNIQUE KEY uq_status_name (statusName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tags (
  idTag INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tagName VARCHAR(50) NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#64748b',
  PRIMARY KEY (idTag),
  UNIQUE KEY uq_tag_name (tagName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tasks (
  idTask INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titleTask VARCHAR(100) NOT NULL,
  description VARCHAR(500) DEFAULT NULL,
  dueDate DATE DEFAULT NULL,
  progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  isArchived TINYINT(1) NOT NULL DEFAULT 0,
  createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  completedAt TIMESTAMP NULL DEFAULT NULL,
  deletedAt TIMESTAMP NULL DEFAULT NULL,
  parentTaskId INT UNSIGNED DEFAULT NULL,
  idRecurrence INT UNSIGNED DEFAULT NULL,
  idCategory TINYINT UNSIGNED NOT NULL DEFAULT 1,
  idPriority TINYINT UNSIGNED NOT NULL DEFAULT 1,
  idStatus TINYINT UNSIGNED NOT NULL DEFAULT 1,
  difficulty ENUM('Easy', 'Medium', 'Hard') NOT NULL DEFAULT 'Medium',
  PRIMARY KEY (idTask),
  CONSTRAINT chk_task_progress CHECK (progress BETWEEN 0 AND 100),
  CONSTRAINT fk_tasks_category FOREIGN KEY (idCategory) REFERENCES categories (idCategory),
  CONSTRAINT fk_tasks_priority FOREIGN KEY (idPriority) REFERENCES priorities (idPriority),
  CONSTRAINT fk_tasks_status   FOREIGN KEY (idStatus)   REFERENCES statuses (idStatus),
  CONSTRAINT fk_tasks_parent FOREIGN KEY (parentTaskId) REFERENCES tasks (idTask) ON DELETE SET NULL,
  INDEX idx_tasks_status_due (idStatus, dueDate),
  INDEX idx_tasks_priority_due (idPriority, dueDate),
  INDEX idx_tasks_category_due (idCategory, dueDate),
  INDEX idx_tasks_completed (completedAt),
  INDEX idx_tasks_archived_due (isArchived, dueDate),
  INDEX idx_tasks_deleted (deletedAt),
  INDEX idx_tasks_parent (parentTaskId),
  INDEX idx_tasks_recurrence (idRecurrence),
  UNIQUE KEY uq_recurrence_occurrence (idRecurrence, dueDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tasks_tags (
  idTask INT UNSIGNED NOT NULL,
  idTag INT UNSIGNED NOT NULL,
  assignedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idTask, idTag),
  CONSTRAINT fk_tasks_tags_task FOREIGN KEY (idTask) REFERENCES tasks (idTask) ON DELETE CASCADE,
  CONSTRAINT fk_tasks_tags_tag  FOREIGN KEY (idTag)  REFERENCES tags (idTag)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
  intervalCount SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  anchorDay TINYINT UNSIGNED DEFAULT NULL,
  anchorMonth TINYINT UNSIGNED DEFAULT NULL,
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

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
   WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND CONSTRAINT_NAME='fk_tasks_recurrence')=0,
  'ALTER TABLE tasks ADD CONSTRAINT fk_tasks_recurrence FOREIGN KEY (idRecurrence) REFERENCES task_recurrences (idRecurrence) ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE schema_stmt FROM @ddl; EXECUTE schema_stmt; DEALLOCATE PREPARE schema_stmt;

INSERT IGNORE INTO categories (idCategory, categoryName) VALUES
(1, 'University'),
(2, 'Home'),
(3, 'Work'),
(4, 'Shopping');

INSERT IGNORE INTO priorities (idPriority, priorityLevel) VALUES
(1, 'Low'),
(2, 'Medium'),
(3, 'High'),
(4, 'Urgent');

INSERT IGNORE INTO statuses (idStatus, statusName) VALUES
(1, 'Pending'),
(2, 'In Progress'),
(3, 'Completed'),
(4, 'Cancelled');

INSERT IGNORE INTO tags (idTag, tagName) VALUES
(1, 'Urgent'),
(2, 'UFAZ'),
(3, 'French'),
(4, 'Lab');
