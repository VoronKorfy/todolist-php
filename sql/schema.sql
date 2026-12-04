CREATE DATABASE IF NOT EXISTS todolist_php
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE todolist_php;

DROP TABLE IF EXISTS tasks_tags;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS tags;
DROP TABLE IF EXISTS statuses;
DROP TABLE IF EXISTS priorities;
DROP TABLE IF EXISTS categories;

-- 1. Справочник категорий (1:N с tasks)
CREATE TABLE categories (
                            idCategory TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
                            categoryName VARCHAR(50) NOT NULL,
                            PRIMARY KEY (idCategory),
                            UNIQUE KEY uq_category_name (categoryName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Справочник приоритетов (1:N с tasks)
CREATE TABLE priorities (
                            idPriority TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
                            priorityLevel VARCHAR(20) NOT NULL,
                            PRIMARY KEY (idPriority),
                            UNIQUE KEY uq_priority_level (priorityLevel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Справочник статусов (1:N с tasks)
CREATE TABLE statuses (
                          idStatus TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
                          statusName VARCHAR(50) NOT NULL,
                          PRIMARY KEY (idStatus),
                          UNIQUE KEY uq_status_name (statusName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Справочник тегов (M:N с tasks)
CREATE TABLE tags (
                      idTag INT UNSIGNED NOT NULL AUTO_INCREMENT,
                      tagName VARCHAR(50) NOT NULL,
                      PRIMARY KEY (idTag),
                      UNIQUE KEY uq_tag_name (tagName)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Основная сущность задач
CREATE TABLE tasks (
                       idTask INT UNSIGNED NOT NULL AUTO_INCREMENT,
                       titleTask VARCHAR(100) NOT NULL,
                       description VARCHAR(500) DEFAULT NULL,
                       dueDate DATE DEFAULT NULL,
                       isArchived TINYINT(1) NOT NULL DEFAULT 0,
                       createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                       updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                       idCategory TINYINT UNSIGNED NOT NULL DEFAULT 1,
                       idPriority TINYINT UNSIGNED NOT NULL DEFAULT 1,
                       idStatus TINYINT UNSIGNED NOT NULL DEFAULT 1,
                       PRIMARY KEY (idTask),
                       CONSTRAINT fk_tasks_category FOREIGN KEY (idCategory) REFERENCES categories (idCategory),
                       CONSTRAINT fk_tasks_priority FOREIGN KEY (idPriority) REFERENCES priorities (idPriority),
                       CONSTRAINT fk_tasks_status   FOREIGN KEY (idStatus)   REFERENCES statuses (idStatus)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Ассоциативная таблица M:N с группой уникальности Ugroup1 и доп. атрибутом assignedAt
CREATE TABLE tasks_tags (
                            idTask INT UNSIGNED NOT NULL,
                            idTag INT UNSIGNED NOT NULL,
                            assignedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                            UNIQUE KEY uq_task_tag (idTask, idTag),
                            CONSTRAINT fk_tasks_tags_task FOREIGN KEY (idTask) REFERENCES tasks (idTask) ON DELETE CASCADE,
                            CONSTRAINT fk_tasks_tags_tag  FOREIGN KEY (idTag)  REFERENCES tags (idTag)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Наполнение справочников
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

-- Наполнение тестовыми задачами (включая задачу без дедлайна для проверки IS NULL / IS NOT NULL)
INSERT INTO tasks (idTask, titleTask, description, dueDate, isArchived, idStatus, idPriority, idCategory) VALUES
                                                                                                              (1, 'Physics Lab Report', 'Refraction and diopters', '2026-04-20', 0, 3, 3, 1),
                                                                                                              (2, 'Math Homework', 'Matrix RREF exercises', '2026-12-10', 0, 2, 2, 1),
                                                                                                              (3, 'SQL Project Phase 1', 'Write complex queries and ERD', '2026-12-04', 0, 1, 4, 1),
                                                                                                              (4, 'French Vocabulary', 'A1 level preparation', '2026-12-15', 0, 1, 1, 1),
                                                                                                              (5, 'Obsidian Setup', 'Configure Dataview for university notes', NULL, 0, 2, 2, 2),
                                                                                                              (6, 'Patrol', 'Game evening patrol', '2026-12-05', 0, 1, 2, 2);

INSERT INTO tasks_tags (idTask, idTag) VALUES
                                           (1, 2), (1, 4),
                                           (3, 1), (3, 2),
                                           (4, 3),
                                           (5, 2);