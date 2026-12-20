CREATE DATABASE IF NOT EXISTS todolist_php
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

DROP TABLE IF EXISTS tasks_tags;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS tags;
DROP TABLE IF EXISTS statuses;
DROP TABLE IF EXISTS priorities;
DROP TABLE IF EXISTS categories;

CREATE TABLE categories (
  idCategory TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  categoryName VARCHAR(50) NOT NULL,
  PRIMARY KEY (idCategory),
  UNIQUE KEY uq_category_name (categoryName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE priorities (
  idPriority TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  priorityLevel VARCHAR(20) NOT NULL,
  PRIMARY KEY (idPriority),
  UNIQUE KEY uq_priority_level (priorityLevel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE statuses (
  idStatus TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  statusName VARCHAR(50) NOT NULL,
  PRIMARY KEY (idStatus),
  UNIQUE KEY uq_status_name (statusName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tags (
  idTag INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tagName VARCHAR(50) NOT NULL,
  PRIMARY KEY (idTag),
  UNIQUE KEY uq_tag_name (tagName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tasks (
  idTask INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titleTask VARCHAR(100) NOT NULL,
  description VARCHAR(500) DEFAULT NULL,
  dueDate DATE DEFAULT NULL,
  progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  isArchived TINYINT(1) NOT NULL DEFAULT 0,
  createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  completedAt TIMESTAMP NULL DEFAULT NULL,
  idCategory TINYINT UNSIGNED NOT NULL DEFAULT 1,
  idPriority TINYINT UNSIGNED NOT NULL DEFAULT 1,
  idStatus TINYINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (idTask),
  CONSTRAINT chk_task_progress CHECK (progress BETWEEN 0 AND 100),
  CONSTRAINT fk_tasks_category FOREIGN KEY (idCategory) REFERENCES categories (idCategory),
  CONSTRAINT fk_tasks_priority FOREIGN KEY (idPriority) REFERENCES priorities (idPriority),
  CONSTRAINT fk_tasks_status   FOREIGN KEY (idStatus)   REFERENCES statuses (idStatus),
  INDEX idx_tasks_status_due (idStatus, dueDate),
  INDEX idx_tasks_priority_due (idPriority, dueDate),
  INDEX idx_tasks_category_due (idCategory, dueDate),
  INDEX idx_tasks_completed (completedAt),
  INDEX idx_tasks_archived_due (isArchived, dueDate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tasks_tags (
  idTask INT UNSIGNED NOT NULL,
  idTag INT UNSIGNED NOT NULL,
  assignedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (idTask, idTag),
  CONSTRAINT fk_tasks_tags_task FOREIGN KEY (idTask) REFERENCES tasks (idTask) ON DELETE CASCADE,
  CONSTRAINT fk_tasks_tags_tag  FOREIGN KEY (idTag)  REFERENCES tags (idTag)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO categories (idCategory, categoryName) VALUES
(1, 'University'),
(2, 'Home'),
(3, 'Work'),
(4, 'Shopping');

INSERT INTO priorities (idPriority, priorityLevel) VALUES
(1, 'Low'),
(2, 'Medium'),
(3, 'High'),
(4, 'Urgent');

INSERT INTO statuses (idStatus, statusName) VALUES
(1, 'Pending'),
(2, 'In Progress'),
(3, 'Completed'),
(4, 'Cancelled');

INSERT INTO tags (idTag, tagName) VALUES
(1, 'Urgent'),
(2, 'UFAZ'),
(3, 'French'),
(4, 'Lab');

INSERT INTO tasks (idTask, titleTask, description, dueDate, progress, isArchived, idStatus, idPriority, idCategory) VALUES
(1, 'Physics Lab Report', 'Refraction and diopters', '2026-11-20', 100, 0, 3, 3, 1),
(2, 'Math Homework', 'Matrix RREF exercises', '2026-12-10', 60, 0, 2, 2, 1),
(3, 'SQL Project Phase 1', 'Write complex queries and ERD', '2026-12-04', 25, 0, 1, 4, 1),
(4, 'French Vocabulary', 'A1 level preparation', '2026-12-15', 0, 0, 1, 1, 1),
(5, 'Obsidian Setup', 'Configure Dataview for university notes', NULL, 45, 0, 2, 2, 2),
(6, 'Patrol', 'Game evening patrol', '2026-12-05', 10, 0, 1, 2, 2);

INSERT INTO tasks_tags (idTask, idTag) VALUES
(1, 2), (1, 4),
(3, 1), (3, 2),
(4, 3),
(5, 2);