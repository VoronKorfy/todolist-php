-- Bonus SQL examples (MySQL / onecompiler.com/mysql).

SELECT t.idTask, t.titleTask, c.categoryName, s.statusName
FROM tasks t
JOIN categories c ON c.idCategory = t.idCategory
JOIN statuses s ON s.idStatus = t.idStatus
WHERE t.isArchived = 0
ORDER BY t.dueDate ASC;

SELECT t.idTask, t.titleTask, tg.tagName
FROM tasks t
LEFT JOIN tasks_tags tt ON tt.idTask = t.idTask
LEFT JOIN tags tg ON tg.idTag = tt.idTag;

SELECT c.categoryName, COUNT(t.idTask) AS taskCount
FROM categories c
LEFT JOIN tasks t ON t.idCategory = c.idCategory
GROUP BY c.idCategory, c.categoryName
HAVING COUNT(t.idTask) > 0
ORDER BY taskCount DESC;

SELECT c.categoryName, t.titleTask
FROM categories c
RIGHT JOIN tasks t ON t.idCategory = c.idCategory;

SELECT t.idTask, t.titleTask
FROM tasks t
WHERE t.description IS NULL;

SELECT t.idTask, t.titleTask
FROM tasks t
WHERE t.description IS NOT NULL;
