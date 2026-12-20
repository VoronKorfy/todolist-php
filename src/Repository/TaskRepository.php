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
            $result[] = new Category((int) $row['idCategory'], $row['categoryName']);
        }
        return $result;
    }

    /** @return Priority[] */
    public function getAllPriorities(): array
    {
        $stmt = $this->pdo->query('SELECT idPriority, priorityLevel FROM priorities ORDER BY idPriority ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Priority((int) $row['idPriority'], $row['priorityLevel']);
        }
        return $result;
    }

    /** @return Status[] */
    public function getAllStatuses(): array
    {
        $stmt = $this->pdo->query('SELECT idStatus, statusName FROM statuses ORDER BY idStatus ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Status((int) $row['idStatus'], $row['statusName']);
        }
        return $result;
    }

    /** @return Tag[] */
    public function getAllTags(): array
    {
        $stmt = $this->pdo->query('SELECT idTag, tagName FROM tags ORDER BY tagName ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Tag((int) $row['idTag'], $row['tagName']);
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $filters
     * @return Task[]
     */
    public function findAll(array $filters = []): array
    {
        $sql = "
            SELECT
                t.idTask,
                t.titleTask,
                t.description,
                t.dueDate,
                t.progress,
                t.isArchived,
                t.createdAt,
                t.updatedAt,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', tg.tagName) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s   ON t.idStatus   = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg       ON tt.idTag = tg.idTag
        ";

        $conditions = [];
        $params = [];

        $archivedOnly = !empty($filters['archived_only']);
        $conditions[] = $archivedOnly ? 't.isArchived = 1' : 't.isArchived = 0';

        if (!empty($filters['status'])) {
            $conditions[] = 't.idStatus = :status';
            $params[':status'] = (int) $filters['status'];
        }

        if (!empty($filters['priority'])) {
            $conditions[] = 't.idPriority = :priority';
            $params[':priority'] = (int) $filters['priority'];
        }

        if (!empty($filters['category'])) {
            $conditions[] = 't.idCategory = :category';
            $params[':category'] = (int) $filters['category'];
        }

        if (!empty($filters['tag'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags sub WHERE sub.idTask = t.idTask AND sub.idTag = :tag)';
            $params[':tag'] = (int) $filters['tag'];
        }

        if (!empty($filters['no_deadline'])) {
            $conditions[] = 't.dueDate IS NULL';
        }

        if (!empty($filters['overdue'])) {
            $conditions[] = "t.dueDate IS NOT NULL AND t.dueDate < CURDATE() AND s.statusName NOT IN ('Completed', 'Cancelled')";
        }

        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'])) {
            $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) >= :dateFrom';
            $params[':dateFrom'] = $filters['date_from'];
        }

        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'])) {
            $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) <= :dateTo';
            $params[':dateTo'] = $filters['date_to'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(t.titleTask LIKE :searchTitle OR t.description LIKE :searchDesc)';
            $like = '%' . trim((string) $filters['search']) . '%';
            $params[':searchTitle'] = $like;
            $params[':searchDesc'] = $like;
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $orderBy = match ((string) ($filters['sort'] ?? 'priority_desc')) {
            'due_asc'       => 't.dueDate IS NULL, t.dueDate ASC, p.idPriority DESC, t.idTask DESC',
            'due_desc'      => 't.dueDate IS NULL, t.dueDate DESC, p.idPriority DESC, t.idTask DESC',
            'progress_desc' => 't.progress DESC, p.idPriority DESC, t.idTask DESC',
            'created_desc'  => 't.createdAt DESC, t.idTask DESC',
            'title_asc'     => 't.titleTask ASC, t.idTask ASC',
            default         => 'p.idPriority DESC, t.dueDate IS NULL, t.dueDate ASC, t.idTask DESC',
        };

        $sql .= ' GROUP BY t.idTask ORDER BY ' . $orderBy;

        if (isset($filters['limit'])) {
            $limit = max(1, min(100, (int) $filters['limit']));
            $offset = max(0, (int) ($filters['offset'] ?? 0));
            $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $tasks = [];
        foreach ($stmt->fetchAll() as $row) {
            $tasks[] = $this->hydrateTask($row);
        }
        return $tasks;
    }

    /**
     * @param array<string, mixed> $filters
     * @return Task[]
     */
    public function findFilteredTasks(array $filters = []): array
    {
        $mapped = [
            'status'   => $filters['idStatus'] ?? null,
            'category' => $filters['idCategory'] ?? null,
            'priority' => $filters['idPriority'] ?? null,
            'tag'      => $filters['idTag'] ?? null,
            'search'   => $filters['search'] ?? null,
        ];

        $tasks = $this->findAll($mapped);
        $showCompleted = (bool) ($filters['showCompleted'] ?? false);

        if (empty($filters['idStatus']) && !$showCompleted) {
            $tasks = array_values(array_filter(
                $tasks,
                static fn(Task $t): bool => $t->getStatusName() !== 'Completed'
            ));
        }

        return $tasks;
    }

    public function findById(int $idTask): ?Task
    {
        $sql = "
            SELECT
                t.idTask,
                t.titleTask,
                t.description,
                t.dueDate,
                t.progress,
                t.isArchived,
                t.createdAt,
                t.updatedAt,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', tg.tagName) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s   ON t.idStatus   = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg       ON tt.idTag = tg.idTag
            WHERE t.idTask = :idTask
            GROUP BY t.idTask
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':idTask' => $idTask]);
        $row = $stmt->fetch();

        return $row ? $this->hydrateTask($row) : null;
    }

    /** @param int[] $tagIds */
    public function create(Task $task, array $tagIds = []): int
    {
        return $this->createTask(
            titleTask: $task->getTitleTask(),
            description: $task->getDescription(),
            dueDate: $task->getDueDate(),
            idCategory: $task->getIdCategory(),
            idPriority: $task->getIdPriority(),
            idStatus: $task->getIdStatus(),
            tagIds: $tagIds,
            progress: $task->getProgress(),
            isArchived: $task->isArchived()
        );
    }

    /** @param int[] $tagIds */
    public function createTask(
        string $titleTask,
        ?string $description,
        ?string $dueDate,
        int $idCategory,
        int $idPriority,
        int $idStatus,
        array $tagIds = [],
        int $progress = 0,
        bool $isArchived = false
    ): int {
        $this->pdo->beginTransaction();
        try {
            [$idStatus, $progress] = $this->syncStatusAndProgress($idStatus, $progress);
            $completedAt = $this->isCompletedStatus($idStatus) ? 'NOW()' : null;
            $stmt = $this->pdo->prepare("
                INSERT INTO tasks (titleTask, description, dueDate, progress, isArchived, idCategory, idPriority, idStatus, completedAt)
                VALUES (:titleTask, :description, :dueDate, :progress, :isArchived, :idCategory, :idPriority, :idStatus,
                        " . ($completedAt === null ? 'NULL' : 'CURRENT_TIMESTAMP') . ")
            ");
            $stmt->execute([
                ':titleTask'   => $titleTask,
                ':description' => ($description !== null && trim($description) !== '') ? trim($description) : null,
                ':dueDate'     => ($dueDate !== null && trim($dueDate) !== '') ? trim($dueDate) : null,
                ':progress'    => max(0, min(100, $progress)),
                ':isArchived'  => $isArchived ? 1 : 0,
                ':idCategory'  => $idCategory,
                ':idPriority'  => $idPriority,
                ':idStatus'    => $idStatus,
            ]);

            $taskId = (int) $this->pdo->lastInsertId();
            $this->syncTags($taskId, $tagIds);

            $this->pdo->commit();
            return $taskId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @param int[] $tagIds */
    public function update(Task $task, array $tagIds = []): bool
    {
        if ($task->getIdTask() === null) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            [$idStatus, $progress] = $this->syncStatusAndProgress($task->getIdStatus(), $task->getProgress());
            $completedAtSql = $this->isCompletedStatus($idStatus)
                ? 'completedAt = COALESCE(completedAt, CURRENT_TIMESTAMP)'
                : 'completedAt = NULL';
            $stmt = $this->pdo->prepare("
                UPDATE tasks
                SET
                    titleTask   = :titleTask,
                    description = :description,
                    dueDate     = :dueDate,
                    progress    = :progress,
                    isArchived  = :isArchived,
                    idCategory  = :idCategory,
                    idPriority  = :idPriority,
                    idStatus    = :idStatus,
                    {$completedAtSql}
                WHERE idTask = :idTask
            ");
            $stmt->execute([
                ':idTask'      => $task->getIdTask(),
                ':titleTask'   => $task->getTitleTask(),
                ':description' => ($task->getDescription() !== null && trim($task->getDescription()) !== '')
                    ? trim($task->getDescription())
                    : null,
                ':dueDate'     => ($task->getDueDate() !== null && trim($task->getDueDate()) !== '')
                    ? trim($task->getDueDate())
                    : null,
                ':progress'    => $progress,
                ':isArchived'  => $task->isArchived() ? 1 : 0,
                ':idCategory'  => $task->getIdCategory(),
                ':idPriority'  => $task->getIdPriority(),
                ':idStatus'    => $idStatus,
            ]);

            $this->syncTags($task->getIdTask(), $tagIds);
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateStatus(int $idTask, int $idStatus): bool
    {
        $statusName = $this->getStatusName($idStatus);
        if ($statusName === '') {
            return false;
        }
        $completed = strcasecmp($statusName, 'Completed') === 0;
        $cancelled = strcasecmp($statusName, 'Cancelled') === 0;
        $progressSql = $completed
            ? ', progress = 100'
            : ($cancelled ? ', progress = 0' : ', progress = CASE WHEN progress >= 100 THEN 99 ELSE progress END');
        $completedSql = $completed
            ? 'COALESCE(completedAt, CURRENT_TIMESTAMP)'
            : 'NULL';
        $stmt = $this->pdo->prepare(
            'UPDATE tasks SET idStatus = :idStatus' . $progressSql .
            ', completedAt = ' . $completedSql . ' WHERE idTask = :idTask'
        );
        $stmt->execute([':idStatus' => $idStatus, ':idTask' => $idTask]);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        $check = $this->pdo->prepare('SELECT 1 FROM tasks WHERE idTask = :id LIMIT 1');
        $check->execute([':id' => $idTask]);
        return $check->fetchColumn() !== false;
    }

    public function archive(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tasks SET isArchived = 1 WHERE idTask = :idTask');
        $stmt->execute([':idTask' => $idTask]);
        if ($stmt->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT 1 FROM tasks WHERE idTask = :id AND isArchived = 1');
        $check->execute([':id' => $idTask]);
        return $check->fetchColumn() !== false;
    }

    public function restore(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tasks SET isArchived = 0 WHERE idTask = :idTask');
        $stmt->execute([':idTask' => $idTask]);
        if ($stmt->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT 1 FROM tasks WHERE idTask = :id AND isArchived = 0');
        $check->execute([':id' => $idTask]);
        return $check->fetchColumn() !== false;
    }

    public function delete(int $idTask): bool
    {
        return $this->deleteTask($idTask);
    }

    public function deleteTask(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM tasks WHERE idTask = :idTask');
        $stmt->execute([':idTask' => $idTask]);
        return $stmt->rowCount() > 0;
    }

    /** @return Task[] */
    public function getDueNotifications(int $daysAhead = 3): array
    {
        $sql = "
            SELECT
                t.idTask,
                t.titleTask,
                t.description,
                t.dueDate,
                t.progress,
                t.isArchived,
                t.createdAt,
                t.updatedAt,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', tg.tagName) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s   ON t.idStatus   = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg       ON tt.idTag = tg.idTag
            WHERE t.isArchived = 0
              AND t.dueDate IS NOT NULL
              AND s.statusName NOT IN ('Completed', 'Cancelled')
              AND t.dueDate <= DATE_ADD(CURDATE(), INTERVAL :daysAhead DAY)
            GROUP BY t.idTask
            ORDER BY t.dueDate ASC, p.idPriority DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':daysAhead', max(0, $daysAhead), PDO::PARAM_INT);
        $stmt->execute();

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = $this->hydrateTask($row);
        }
        return $result;
    }

    /** @return array<string, mixed> */
    public function getDashboardStats(?string $dateFrom = null, ?string $dateTo = null, array $filters = []): array
    {
        $dateConds = ['t.isArchived = 0'];
        $params = [];

        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateConds[] = '(t.dueDate >= :dateFromFrom OR (t.dueDate IS NULL AND DATE(t.createdAt) >= :dateFromCreated))';
            $params[':dateFromFrom'] = $dateFrom;
            $params[':dateFromCreated'] = $dateFrom;
        }

        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateConds[] = '(t.dueDate <= :dateToTo OR (t.dueDate IS NULL AND DATE(t.createdAt) <= :dateToCreated))';
            $params[':dateToTo'] = $dateTo;
            $params[':dateToCreated'] = $dateTo;
        }
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $dateConds[] = $column . ' = :' . $key;
                $params[':' . $key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $dateConds[] = 'EXISTS (SELECT 1 FROM tasks_tags ft WHERE ft.idTask = t.idTask AND ft.idTag = :tag)';
            $params[':tag'] = (int) $filters['tag'];
        }

        $whereSql = 'WHERE ' . implode(' AND ', $dateConds);

        $summarySql = "
            SELECT
                COUNT(*) AS totalTasks,
                SUM(CASE WHEN s.statusName = 'Completed' THEN 1 ELSE 0 END) AS completedTasks,
                SUM(CASE WHEN s.statusName = 'Cancelled' THEN 1 ELSE 0 END) AS cancelledTasks,
                SUM(CASE WHEN t.dueDate IS NOT NULL AND t.dueDate < CURDATE() AND s.statusName NOT IN ('Completed', 'Cancelled') THEN 1 ELSE 0 END) AS overdueTasks,
                ROUND(AVG(t.progress)) AS avgProgress
            FROM tasks t
            JOIN statuses s ON t.idStatus = s.idStatus
            {$whereSql}
        ";
        $stmtSummary = $this->pdo->prepare($summarySql);
        $stmtSummary->execute($params);
        $summary = $stmtSummary->fetch() ?: [
            'totalTasks'     => 0,
            'completedTasks' => 0,
            'cancelledTasks' => 0,
            'overdueTasks'   => 0,
            'avgProgress'    => 0,
        ];

        $byStatusStmt = $this->pdo->prepare("
            SELECT s.statusName AS label, COUNT(t.idTask) AS total
            FROM statuses s
            LEFT JOIN tasks t ON s.idStatus = t.idStatus AND " . implode(' AND ', $dateConds) . "
            GROUP BY s.idStatus, s.statusName
            ORDER BY s.idStatus ASC
        ");
        $byStatusStmt->execute($params);

        $byPriorityStmt = $this->pdo->prepare("
            SELECT p.priorityLevel AS label, COUNT(t.idTask) AS total
            FROM priorities p
            LEFT JOIN tasks t ON p.idPriority = t.idPriority AND " . implode(' AND ', $dateConds) . "
            GROUP BY p.idPriority, p.priorityLevel
            ORDER BY p.idPriority ASC
        ");
        $byPriorityStmt->execute($params);

        $byCategoryStmt = $this->pdo->prepare("
            SELECT c.categoryName AS label, COUNT(t.idTask) AS total
            FROM categories c
            LEFT JOIN tasks t ON c.idCategory = t.idCategory AND " . implode(' AND ', $dateConds) . "
            GROUP BY c.idCategory, c.categoryName
            ORDER BY c.idCategory ASC
        ");
        $byCategoryStmt->execute($params);

        $byMonthStmt = $this->pdo->prepare("
            SELECT
                DATE_FORMAT(COALESCE(t.dueDate, DATE(t.createdAt)), '%Y-%m') AS monthLabel,
                COUNT(*) AS totalCount
            FROM tasks t
            JOIN statuses s ON t.idStatus = s.idStatus
            {$whereSql}
            GROUP BY DATE_FORMAT(COALESCE(t.dueDate, DATE(t.createdAt)), '%Y-%m')
            ORDER BY monthLabel ASC
        ");
        $byMonthStmt->execute($params);
        $monthly = $byMonthStmt->fetchAll();

        $completedConds = [
            't.isArchived = 0',
            "s.statusName = 'Completed'",
            't.completedAt IS NOT NULL',
        ];
        $completedParams = [];
        if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $completedConds[] = 'DATE(t.completedAt) >= :completedFrom';
            $completedParams[':completedFrom'] = $dateFrom;
        }
        if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $completedConds[] = 'DATE(t.completedAt) <= :completedTo';
            $completedParams[':completedTo'] = $dateTo;
        }
        foreach (['priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $completedConds[] = $column . ' = :' . $key;
                $completedParams[':' . $key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['status']) && (int) $filters['status'] > 0) {
            $completedConds[] = 't.idStatus = :status';
            $completedParams[':status'] = (int) $filters['status'];
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $completedConds[] = 'EXISTS (SELECT 1 FROM tasks_tags ct WHERE ct.idTask=t.idTask AND ct.idTag=:tag)';
            $completedParams[':tag'] = (int) $filters['tag'];
        }

        $completedMonthlyStmt = $this->pdo->prepare("
            SELECT DATE_FORMAT(t.completedAt, '%Y-%m') AS monthLabel, COUNT(*) AS completedCount
            FROM tasks t
            JOIN statuses s ON t.idStatus = s.idStatus
            WHERE " . implode(' AND ', $completedConds) . "
            GROUP BY DATE_FORMAT(t.completedAt, '%Y-%m')
            ORDER BY monthLabel ASC
        ");
        $completedMonthlyStmt->execute($completedParams);
        $completedByMonth = [];
        foreach ($completedMonthlyStmt->fetchAll() as $row) {
            $completedByMonth[(string) $row['monthLabel']] = (int) $row['completedCount'];
        }
        foreach ($monthly as &$month) {
            $monthLabel = (string) $month['monthLabel'];
            $month['completedCount'] = $completedByMonth[$monthLabel] ?? 0;
        }
        unset($month);

        return [
            'summary'    => $summary,
            'byStatus'   => $byStatusStmt->fetchAll(),
            'byPriority' => $byPriorityStmt->fetchAll(),
            'byCategory' => $byCategoryStmt->fetchAll(),
            'byMonth'    => $monthly,
        ];
    }

    /** @return Task[] */
    public function getOverdueTasks(int $limit = 10, array $filters = []): array
    {
        $conditions = [];
        $params = [];
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $conditions[] = $column . ' = :' . $key;
                $params[':' . $key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags ft WHERE ft.idTask=t.idTask AND ft.idTag=:tag)';
            $params[':tag'] = (int) $filters['tag'];
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $sql = $this->taskSelectSql() . "
            WHERE t.isArchived = 0
              AND t.dueDate IS NOT NULL
              AND t.dueDate < CURDATE()
              AND s.statusName NOT IN ('Completed', 'Cancelled')
              " . $extra . "
            GROUP BY t.idTask
            ORDER BY t.dueDate ASC, p.idPriority DESC
            LIMIT " . max(1, min(100, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tasks = [];
        foreach ($stmt->fetchAll() as $row) $tasks[] = $this->hydrateTask($row);
        return $tasks;
    }

    /** @return Task[] */
    public function getUpcomingTasks(int $limit = 10, array $filters = []): array
    {
        $conditions = [];
        $params = [];
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $conditions[] = $column . ' = :' . $key;
                $params[':' . $key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags ft WHERE ft.idTask=t.idTask AND ft.idTag=:tag)';
            $params[':tag'] = (int) $filters['tag'];
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $sql = $this->taskSelectSql() . "
            WHERE t.isArchived = 0
              AND t.dueDate IS NOT NULL
              AND t.dueDate >= CURDATE()
              AND t.dueDate <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)
              AND s.statusName NOT IN ('Completed', 'Cancelled')
              " . $extra . "
            GROUP BY t.idTask
            ORDER BY t.dueDate ASC, p.idPriority DESC
            LIMIT " . max(1, min(100, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $tasks = [];
        foreach ($stmt->fetchAll() as $row) $tasks[] = $this->hydrateTask($row);
        return $tasks;
    }

    /** @return array<int, array{tagName:string,totalTasks:int}> */
    public function getTagDistribution(array $filters = []): array
    {
        $conditions = [];
        $params = [];
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $conditions[] = $column . ' = :' . $key;
                $params[':' . $key] = (int) $filters[$key];
            }
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags ft WHERE ft.idTask=t.idTask AND ft.idTag=:tag)';
            $params[':tag'] = (int) $filters['tag'];
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $stmt = $this->pdo->prepare("
            SELECT tg.tagName, COUNT(DISTINCT tt.idTask) AS totalTasks
            FROM tags tg
            LEFT JOIN tasks_tags tt ON tt.idTag = tg.idTag
            LEFT JOIN tasks t ON t.idTask = tt.idTask AND t.isArchived = 0" . $extra . "
            GROUP BY tg.idTag, tg.tagName
            HAVING COUNT(DISTINCT tt.idTask) > 0
            ORDER BY totalTasks DESC, tg.tagName ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function taskSelectSql(): string
    {
        return "
            SELECT t.idTask, t.titleTask, t.description, t.dueDate, t.progress,
                   t.isArchived, t.createdAt, t.updatedAt, t.completedAt,
                   t.idCategory, c.categoryName, t.idPriority, p.priorityLevel,
                   t.idStatus, s.statusName,
                   GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', tg.tagName)
                                ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s ON t.idStatus = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg ON tt.idTag = tg.idTag
        ";
    }

    /** @return array<int, array{idStatus: int, statusName: string, totalTasks: int}> */
    public function getStatusCounts(): array
    {
        $stmt = $this->pdo->query("
            SELECT s.idStatus, s.statusName, COUNT(t.idTask) AS totalTasks
            FROM statuses s
            LEFT JOIN tasks t ON s.idStatus = t.idStatus AND t.isArchived = 0
            GROUP BY s.idStatus, s.statusName
            ORDER BY s.idStatus ASC
        ");
        return $stmt->fetchAll();
    }

    /** @param array<string, mixed> $filters */
    public function countAll(array $filters = []): int
    {
        unset($filters['limit'], $filters['offset']);
        return count($this->findAll($filters));
    }

    private function isCompletedStatus(int $idStatus): bool
    {
        $stmt = $this->pdo->prepare('SELECT statusName FROM statuses WHERE idStatus = :id LIMIT 1');
        $stmt->execute([':id' => $idStatus]);
        $name = $stmt->fetchColumn();
        return is_string($name) && strcasecmp(trim($name), 'Completed') === 0;
    }

    private function normalizeProgress(int $idStatus, int $progress): int
    {
        return $this->isCompletedStatus($idStatus) ? 100 : max(0, min(100, $progress));
    }

    private function getStatusName(int $idStatus): string
    {
        $stmt = $this->pdo->prepare('SELECT statusName FROM statuses WHERE idStatus = :id LIMIT 1');
        $stmt->execute([':id' => $idStatus]);
        $name = $stmt->fetchColumn();
        return is_string($name) ? $name : '';
    }

    /** @return array{0:int,1:int} */
    private function syncStatusAndProgress(int $idStatus, int $progress): array
    {
        $progress = max(0, min(100, $progress));
        $statusName = $this->getStatusName($idStatus);
        if (strcasecmp($statusName, 'Completed') === 0) return [$idStatus, 100];
        if (strcasecmp($statusName, 'Cancelled') === 0) return [$idStatus, 0];
        if ($progress >= 100) {
            $stmt = $this->pdo->prepare("SELECT idStatus FROM statuses WHERE statusName='Completed' LIMIT 1");
            $stmt->execute();
            $completedId = $stmt->fetchColumn();
            if (is_numeric($completedId)) return [(int) $completedId, 100];
        }
        return [$idStatus, $progress];
    }

    /** @param int[] $tagIds */
    private function syncTags(int $idTask, array $tagIds): void
    {
        $del = $this->pdo->prepare('DELETE FROM tasks_tags WHERE idTask = :idTask');
        $del->execute([':idTask' => $idTask]);

        if ($tagIds === []) {
            return;
        }

        $ins = $this->pdo->prepare('INSERT IGNORE INTO tasks_tags (idTask, idTag) VALUES (:idTask, :idTag)');
        foreach (array_unique(array_map('intval', $tagIds)) as $tagId) {
            if ($tagId > 0) {
                $ins->execute([
                    ':idTask' => $idTask,
                    ':idTag'  => $tagId,
                ]);
            }
        }
    }

    /** @param array<string, mixed> $row */
    private function hydrateTask(array $row): Task
    {
        $tags = [];
        if (!empty($row['rawTags'])) {
            foreach (explode('||', (string) $row['rawTags']) as $pair) {
                if (str_contains($pair, ':')) {
                    [$tagId, $tagName] = explode(':', $pair, 2);
                    $tags[] = new Tag((int) $tagId, $tagName);
                }
            }
        }

        return new Task(
            idTask: (int) $row['idTask'],
            titleTask: (string) $row['titleTask'],
            description: $row['description'] !== null ? (string) $row['description'] : null,
            dueDate: $row['dueDate'] !== null ? (string) $row['dueDate'] : null,
            idCategory: (int) $row['idCategory'],
            idPriority: (int) $row['idPriority'],
            idStatus: (int) $row['idStatus'],
            categoryName: (string) $row['categoryName'],
            priorityLevel: (string) $row['priorityLevel'],
            statusName: (string) $row['statusName'],
            tags: $tags,
            isArchived: !empty($row['isArchived']),
            createdAt: $row['createdAt'] !== null ? (string) $row['createdAt'] : null,
            updatedAt: $row['updatedAt'] !== null ? (string) $row['updatedAt'] : null,
            progress: (int) ($row['progress'] ?? 0)
        );
    }
}