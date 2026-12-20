-- Safe import: select/import into the target database in phpMyAdmin or Alwaysdata.
-- Run once against an existing todolist_php database.

INSERT IGNORE INTO statuses (statusName) VALUES ('Cancelled');

ALTER TABLE tasks
  ADD COLUMN IF NOT EXISTS isArchived TINYINT(1) NOT NULL DEFAULT 0 AFTER progress,
  ADD COLUMN IF NOT EXISTS completedAt TIMESTAMP NULL DEFAULT NULL AFTER updatedAt,
  ADD INDEX IF NOT EXISTS idx_tasks_status_due (idStatus, dueDate),
  ADD INDEX IF NOT EXISTS idx_tasks_priority_due (idPriority, dueDate),
  ADD INDEX IF NOT EXISTS idx_tasks_category_due (idCategory, dueDate),
  ADD INDEX IF NOT EXISTS idx_tasks_completed (completedAt),
  ADD INDEX IF NOT EXISTS idx_tasks_archived_due (isArchived, dueDate);

UPDATE tasks t
JOIN statuses s ON s.idStatus = t.idStatus
SET t.completedAt = COALESCE(t.completedAt, t.updatedAt)
WHERE s.statusName = 'Completed';

UPDATE tasks t
JOIN statuses s ON s.idStatus = t.idStatus
SET t.progress = 100
WHERE s.statusName = 'Completed';

ALTER TABLE tasks_tags DROP INDEX uq_task_tag;
ALTER TABLE tasks_tags ADD PRIMARY KEY (idTask, idTag);
