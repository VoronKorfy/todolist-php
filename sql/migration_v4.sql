-- Add task difficulty and optional lookup colors. Select the target schema in
-- the hosting SQL tool; this script does not issue USE and is safe to rerun.
CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(32) NOT NULL PRIMARY KEY,
  appliedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tasks' AND COLUMN_NAME='difficulty')=0,
  'ALTER TABLE tasks ADD COLUMN difficulty ENUM(''Easy'', ''Medium'', ''Hard'') NOT NULL DEFAULT ''Medium''',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='categories' AND COLUMN_NAME='color')=0,
  'ALTER TABLE categories ADD COLUMN color CHAR(7) NOT NULL DEFAULT ''#64748b''',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @ddl = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tags' AND COLUMN_NAME='color')=0,
  'ALTER TABLE tags ADD COLUMN color CHAR(7) NOT NULL DEFAULT ''#64748b''',
  'SELECT 1'
);
PREPARE migration_stmt FROM @ddl; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

INSERT IGNORE INTO schema_migrations (version) VALUES ('4');
