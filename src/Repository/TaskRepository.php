<?php
declare(strict_types=1);

require_once __DIR__ . '/../Entity/Task.php';
require_once __DIR__ . '/../Entity/Category.php';
require_once __DIR__ . '/../Entity/Priority.php';
require_once __DIR__ . '/../Entity/Status.php';
require_once __DIR__ . '/../Entity/Tag.php';

class TaskRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return Category[] */
    public function getAllCategories(): array
    {
        $stmt = $this->pdo->query('SELECT idCategory, categoryName FROM categories ORDER BY idCategory ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Category((int)$row['idCategory'], $row['categoryName']);
        }
        return $result;
    }

    /** @return Priority[] */
    public function getAllPriorities(): array
    {
        $stmt = $this->pdo->query('SELECT idPriority, priorityLevel FROM priorities ORDER BY idPriority ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Priority((int)$row['idPriority'], $row['priorityLevel']);
        }
        return $result;
    }

    /** @return Status[] */
    public function getAllStatuses(): array
    {
        $stmt = $this->pdo->query('SELECT idStatus, statusName FROM statuses ORDER BY idStatus ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Status((int)$row['idStatus'], $row['statusName']);
        }
        return $result;
    }

    /** @return Tag[] */
    public function getAllTags(): array
    {
        $stmt = $this->pdo->query('SELECT idTag, tagName FROM tags ORDER BY tagName ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Tag((int)$row['idTag'], $row['tagName']);
        }
        return $result;
    }

    /**
     * Получает задачи с серверной фильтрацией (исключительно через SQL).
     *
     * @param array{
     *   showCompleted?: bool,
     *   idCategory?: ?int,
     *   idPriority?: ?int,
     *   idStatus?: ?int,
     *   idTag?: ?int,
     *   search?: ?string
     * } $filters
     * @return Task[]
     */
    public function findFilteredTasks(array $filters = []): array
    {
        $sql = "
            SELECT
                t.idTask,
                t.titleTask,
                t.description,
                t.dueDate,
                t.createdAt,
                t.updatedAt,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                GROUP_CONCAT(CONCAT(tg.idTag, ':', tg.tagName) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s   ON t.idStatus   = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg       ON tt.idTag = tg.idTag
        ";

        $conditions = [];
        $params = [];

        // По умолчанию скрываем Completed, если не включён чекбокс Show completed и не выбран конкретный статус
        $showCompleted = $filters['showCompleted'] ?? false;
        if (!empty($filters['idStatus'])) {
            $conditions[] = 't.idStatus = :idStatus';
            $params[':idStatus'] = (int)$filters['idStatus'];
        } elseif (!$showCompleted) {
            $conditions[] = "s.statusName != 'Completed'";
        }

        if (!empty($filters['idCategory'])) {
            $conditions[] = 't.idCategory = :idCategory';
            $params[':idCategory'] = (int)$filters['idCategory'];
        }

        if (!empty($filters['idPriority'])) {
            $conditions[] = 't.idPriority = :idPriority';
            $params[':idPriority'] = (int)$filters['idPriority'];
        }

        if (!empty($filters['idTag'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags sub WHERE sub.idTask = t.idTask AND sub.idTag = :idTag)';
            $params[':idTag'] = (int)$filters['idTag'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(t.titleTask LIKE :searchTitle OR t.description LIKE :searchDesc)';
            $like = '%' . trim((string)$filters['search']) . '%';
            $params[':searchTitle'] = $like;
            $params[':searchDesc'] = $like;
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' GROUP BY t.idTask ORDER BY p.idPriority DESC, t.dueDate ASC, t.idTask DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $tasks = [];
        foreach ($stmt->fetchAll() as $row) {
            $tags = [];
            if (!empty($row['rawTags'])) {
                foreach (explode('||', $row['rawTags']) as $pair) {
                    [$tagId, $tagName] = explode(':', $pair, 2);
                    $tags[] = new Tag((int)$tagId, $tagName);
                }
            }

            $tasks[] = new Task(
                idTask: (int)$row['idTask'],
                titleTask: $row['titleTask'],
                description: $row['description'],
                dueDate: $row['dueDate'],
                idCategory: (int)$row['idCategory'],
                idPriority: (int)$row['idPriority'],
                idStatus: (int)$row['idStatus'],
                categoryName: $row['categoryName'],
                priorityLevel: $row['priorityLevel'],
                statusName: $row['statusName'],
                tags: $tags,
                createdAt: $row['createdAt'],
                updatedAt: $row['updatedAt']
            );
        }

        return $tasks;
    }

    /**
     * Создаёт задачу и привязывает теги в транзакции.
     *
     * @param int[] $tagIds
     */
    public function createTask(
        string $titleTask,
        ?string $description,
        ?string $dueDate,
        int $idCategory,
        int $idPriority,
        int $idStatus,
        array $tagIds = []
    ): int {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO tasks (titleTask, description, dueDate, idCategory, idPriority, idStatus)
                VALUES (:titleTask, :description, :dueDate, :idCategory, :idPriority, :idStatus)
            ");
            $stmt->execute([
                ':titleTask'   => $titleTask,
                ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
                ':dueDate'     => ($dueDate !== null && trim($dueDate) !== '') ? trim($dueDate) : null,
                ':idCategory'  => $idCategory,
                ':idPriority'  => $idPriority,
                ':idStatus'    => $idStatus,
            ]);

            $taskId = (int)$this->pdo->lastInsertId();

            if ($tagIds !== []) {
                $tagStmt = $this->pdo->prepare('INSERT IGNORE INTO tasks_tags (idTask, idTag) VALUES (:idTask, :idTag)');
                foreach ($tagIds as $tagId) {
                    $tagStmt->execute([
                        ':idTask' => $taskId,
                        ':idTag'  => (int)$tagId,
                    ]);
                }
            }

            $this->pdo->commit();
            return $taskId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateStatus(int $idTask, int $idStatus): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tasks SET idStatus = :idStatus WHERE idTask = :idTask');
        $stmt->execute([
            ':idStatus' => $idStatus,
            ':idTask'   => $idTask,
        ]);
        return $stmt->rowCount() > 0;
    }

    public function deleteTask(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM tasks WHERE idTask = :idTask');
        $stmt->execute([':idTask' => $idTask]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Агрегация количества задач по статусам (из твоего SQL-отчёта).
     * @return array<int, array{idStatus: int, statusName: string, totalTasks: int}>
     */
    public function getStatusCounts(): array
    {
        $stmt = $this->pdo->query("
            SELECT s.idStatus, s.statusName, COUNT(t.idTask) AS totalTasks
            FROM statuses s
            LEFT JOIN tasks t ON s.idStatus = t.idStatus
            GROUP BY s.idStatus, s.statusName
            ORDER BY s.idStatus ASC
        ");
        return $stmt->fetchAll();
    }
}