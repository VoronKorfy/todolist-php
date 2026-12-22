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
        $stmt = $this->pdo->query('SELECT idCategory, categoryName, color FROM categories ORDER BY idCategory ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Category((int) $row['idCategory'], $row['categoryName'], (string) $row['color']);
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
        $stmt = $this->pdo->query('SELECT idTag, tagName, color FROM tags ORDER BY tagName ASC');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[] = new Tag((int) $row['idTag'], $row['tagName'], null, (string) $row['color']);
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
                t.deletedAt,
                t.parentTaskId,
                t.idRecurrence,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                t.difficulty,
                c.color AS categoryColor,
                GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', HEX(tg.tagName), ':', tg.color) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
            FROM tasks t
            JOIN categories c ON t.idCategory = c.idCategory
            JOIN priorities p ON t.idPriority = p.idPriority
            JOIN statuses s   ON t.idStatus   = s.idStatus
            LEFT JOIN tasks_tags tt ON t.idTask = tt.idTask
            LEFT JOIN tags tg       ON tt.idTag = tg.idTag
        ";

        [$conditions, $params] = $this->buildFilterConditions($filters);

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

    /** @return array{overdue:Task[],today:Task[],next7:Task[],in_progress:Task[]} */
    public function getTodayGroups(?string $today = null): array
    {
        $timezone = new DateTimeZone('Asia/Baku');
        $today ??= (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
        if (!self::isValidDate($today)) {
            throw new InvalidArgumentException('Invalid Today date.');
        }
        $nextWeek = (new DateTimeImmutable($today, $timezone))->modify('+7 days')->format('Y-m-d');
        $eligible = "t.isArchived=0 AND t.deletedAt IS NULL AND s.statusName NOT IN ('Completed','Cancelled')";
        $overdue = $this->fetchTasksWhere(
            "{$eligible} AND t.dueDate IS NOT NULL AND t.dueDate < :today",
            [':today' => $today]
        );
        $dueToday = $this->fetchTasksWhere(
            "{$eligible} AND t.dueDate = :today",
            [':today' => $today]
        );
        $next7 = $this->fetchTasksWhere(
            "{$eligible} AND t.dueDate > :today AND t.dueDate <= :nextWeek",
            [':today' => $today, ':nextWeek' => $nextWeek]
        );
        $inProgress = $this->fetchTasksWhere(
            "t.isArchived=0 AND t.deletedAt IS NULL AND s.statusName='In Progress'",
            []
        );
        $dueIds = [];
        foreach ([$overdue, $dueToday, $next7] as $group) {
            foreach ($group as $task) $dueIds[$task->getIdTask()] = true;
        }
        $inProgress = array_values(array_filter(
            $inProgress,
            static fn(Task $task): bool => !isset($dueIds[$task->getIdTask()])
        ));
        return ['overdue' => $overdue, 'today' => $dueToday, 'next7' => $next7, 'in_progress' => $inProgress];
    }

    /** @return Task[] */
    public function getCalendarTasks(string $dateFrom, string $dateTo): array
    {
        if (!self::isValidDate($dateFrom) || !self::isValidDate($dateTo) || $dateFrom > $dateTo) {
            throw new InvalidArgumentException('Invalid calendar date range.');
        }
        return $this->fetchTasksWhere(
            't.isArchived=0 AND t.deletedAt IS NULL AND t.dueDate >= :dateFrom AND t.dueDate <= :dateTo',
            [':dateFrom' => $dateFrom, ':dateTo' => $dateTo]
        );
    }

    /** @param array<string, mixed> $params
     *  @return Task[]
     */
    private function fetchTasksWhere(string $condition, array $params): array
    {
        $stmt = $this->pdo->prepare(
            $this->taskSelectSql() . " WHERE {$condition} GROUP BY t.idTask ORDER BY t.dueDate IS NULL, t.dueDate, p.idPriority DESC, t.idTask"
        );
        $stmt->execute($params);
        return array_map(fn(array $row): Task => $this->hydrateTask($row), $stmt->fetchAll());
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
                t.deletedAt,
                t.parentTaskId,
                t.idRecurrence,
                t.idCategory,
                c.categoryName,
                t.idPriority,
                p.priorityLevel,
                t.idStatus,
                s.statusName,
                t.difficulty,
                c.color AS categoryColor,
                GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', HEX(tg.tagName), ':', tg.color) ORDER BY tg.tagName SEPARATOR '||') AS rawTags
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
            isArchived: $task->isArchived(),
            parentTaskId: $task->getParentTaskId(),
            difficulty: $task->getDifficulty()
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
        bool $isArchived = false,
        ?int $parentTaskId = null,
        string $difficulty = 'Medium'
    ): int {
        if (!in_array($difficulty, ['Easy', 'Medium', 'Hard'], true)) {
            throw new InvalidArgumentException('Unsupported task difficulty.');
        }
        $this->pdo->beginTransaction();
        try {
            [$idStatus, $progress] = $this->syncStatusAndProgress($idStatus, $progress);
            $completedAt = $this->isCompletedStatus($idStatus) ? 'NOW()' : null;
            $stmt = $this->pdo->prepare("
                INSERT INTO tasks (titleTask, description, dueDate, progress, isArchived, idCategory, idPriority, idStatus, difficulty, completedAt, parentTaskId)
                VALUES (:titleTask, :description, :dueDate, :progress, :isArchived, :idCategory, :idPriority, :idStatus, :difficulty,
                        " . ($completedAt === null ? 'NULL' : 'CURRENT_TIMESTAMP') . ", :parentTaskId)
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
                ':difficulty'  => $difficulty,
                ':parentTaskId' => $parentTaskId,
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
        if (!in_array($task->getDifficulty(), ['Easy', 'Medium', 'Hard'], true)) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $priorStatusStmt = $this->pdo->prepare('SELECT idStatus FROM tasks WHERE idTask=:id FOR UPDATE');
            $priorStatusStmt->execute([':id' => $task->getIdTask()]);
            $priorStatus = $priorStatusStmt->fetchColumn();
            [$idStatus, $progress] = $this->syncStatusAndProgress($task->getIdStatus(), $task->getProgress());
            if ($priorStatus !== false
                && !$this->isCompletedStatus((int) $priorStatus)
                && $this->isCompletedStatus($idStatus)
                && $this->hasIncompleteDependencies((int) $task->getIdTask())) {
                $this->pdo->rollBack();
                return false;
            }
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
                    difficulty  = :difficulty,
                    parentTaskId = :parentTaskId,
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
                ':difficulty'  => $task->getDifficulty(),
                ':parentTaskId' => $task->getParentTaskId(),
            ]);

            $this->syncTags($task->getIdTask(), $tagIds);
            if ($priorStatus !== false
                && !$this->isCompletedStatus((int) $priorStatus)
                && $this->isCompletedStatus($idStatus)) {
                $this->generateNextRecurrence((int) $task->getIdTask());
            }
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
        $this->pdo->beginTransaction();
        try {
            $current = $this->pdo->prepare('SELECT idStatus FROM tasks WHERE idTask=:id AND deletedAt IS NULL FOR UPDATE');
            $current->execute([':id' => $idTask]);
            $currentStatus = $current->fetchColumn();
            if ($currentStatus === false) {
                $this->pdo->commit();
                return false;
            }
            if ($completed && !$this->isCompletedStatus((int) $currentStatus) && $this->hasIncompleteDependencies($idTask)) {
                $this->pdo->rollBack();
                return false;
            }
            $stmt = $this->pdo->prepare(
                'UPDATE tasks SET idStatus = :idStatus' . $progressSql .
                ', completedAt = ' . $completedSql . ' WHERE idTask = :idTask'
            );
            $stmt->execute([':idStatus' => $idStatus, ':idTask' => $idTask]);
            if (!$this->isCompletedStatus((int) $currentStatus) && $completed) {
                $this->generateNextRecurrence($idTask);
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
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
        return $this->softDelete($idTask);
    }

    public function softDelete(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tasks SET deletedAt=CURRENT_TIMESTAMP WHERE idTask=:idTask AND deletedAt IS NULL');
        $stmt->execute([':idTask' => $idTask]);
        return $stmt->rowCount() > 0;
    }

    public function restoreDeleted(int $idTask): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tasks SET deletedAt=NULL WHERE idTask=:idTask AND deletedAt IS NOT NULL');
        $stmt->execute([':idTask' => $idTask]);
        return $stmt->rowCount() > 0;
    }

    public function permanentlyDeleteTask(int $idTask): bool
    {
        $this->pdo->beginTransaction();
        try {
            $recurrence = $this->pdo->prepare('SELECT idRecurrence, deletedAt FROM tasks WHERE idTask=:id FOR UPDATE');
            $recurrence->execute([':id' => $idTask]);
            $row = $recurrence->fetch();
            if (!$row || $row['deletedAt'] === null) {
                $this->pdo->commit();
                return false;
            }
            $recurrenceId = $row['idRecurrence'];
            if ($recurrenceId !== null) {
                $disable = $this->pdo->prepare('UPDATE task_recurrences SET isEnabled=0 WHERE idTemplateTask=:id');
                $disable->execute([':id' => $idTask]);
            }
            $stmt = $this->pdo->prepare('DELETE FROM tasks WHERE idTask = :idTask');
            $stmt->execute([':idTask' => $idTask]);
            if ($recurrenceId !== null) {
                $remaining = $this->pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idRecurrence=:id');
                $remaining->execute([':id' => $recurrenceId]);
                if ((int) $remaining->fetchColumn() === 0) {
                    $this->pdo->prepare('DELETE FROM task_recurrences WHERE idRecurrence=:id')->execute([':id' => $recurrenceId]);
                }
            }
            $this->pdo->commit();
            return $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function createSubtask(int $parentTaskId, string $title): int
    {
        $parent = $this->findById($parentTaskId);
        $title = trim($title);
        if ($parent === null || $parent->isDeleted() || $title === '' || mb_strlen($title) > 100) {
            return 0;
        }
        $pending = $this->pdo->query("SELECT idStatus FROM statuses WHERE statusName='Pending' LIMIT 1")->fetchColumn();
        if (!is_numeric($pending)) {
            throw new RuntimeException('Pending status is not configured.');
        }
        return $this->createTask(
            titleTask: $title,
            description: null,
            dueDate: null,
            idCategory: $parent->getIdCategory(),
            idPriority: $parent->getIdPriority(),
            idStatus: (int) $pending,
            parentTaskId: $parentTaskId
        );
    }

    /** @return Task[] */
    public function getSubtasks(int $parentTaskId): array
    {
        return $this->findAll(['parent_task' => $parentTaskId]);
    }

    /** @return array<int, array{idTask:int,titleTask:string,statusName:string}> */
    public function getTaskDependencies(int $taskId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT d.dependsOnTask AS idTask, t.titleTask, s.statusName
            FROM task_dependencies d
            JOIN tasks t ON t.idTask=d.dependsOnTask
            JOIN statuses s ON s.idStatus=t.idStatus
            WHERE d.idTask=:taskId AND t.deletedAt IS NULL
            ORDER BY t.titleTask
        ");
        $stmt->execute([':taskId' => $taskId]);
        return $stmt->fetchAll();
    }

    public function addTaskDependency(int $taskId, int $dependsOnTaskId): bool
    {
        if ($taskId === $dependsOnTaskId) return false;
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM tasks WHERE idTask IN (:taskId,:dependency) AND deletedAt IS NULL');
        $check->execute([':taskId' => $taskId, ':dependency' => $dependsOnTaskId]);
        if ((int) $check->fetchColumn() !== 2) return false;

        $cycle = $this->pdo->prepare("
            WITH RECURSIVE requirements(idTask) AS (
                SELECT dependsOnTask FROM task_dependencies WHERE idTask=:dependency
                UNION DISTINCT
                SELECT d.dependsOnTask FROM task_dependencies d
                JOIN requirements r ON d.idTask=r.idTask
            )
            SELECT COUNT(*) FROM requirements WHERE idTask=:taskId
        ");
        $cycle->execute([':dependency' => $dependsOnTaskId, ':taskId' => $taskId]);
        if ((int) $cycle->fetchColumn() > 0) return false;

        $insert = $this->pdo->prepare('INSERT IGNORE INTO task_dependencies (idTask,dependsOnTask) VALUES (:taskId,:dependency)');
        $insert->execute([':taskId' => $taskId, ':dependency' => $dependsOnTaskId]);
        return $insert->rowCount() > 0;
    }

    public function removeTaskDependency(int $taskId, int $dependsOnTaskId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM task_dependencies WHERE idTask=:taskId AND dependsOnTask=:dependency');
        $stmt->execute([':taskId' => $taskId, ':dependency' => $dependsOnTaskId]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<string, mixed>|null */
    public function getRecurrence(int $taskId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT r.idRecurrence, r.frequency, r.intervalCount, r.endsOn, r.nextDueDate, r.isEnabled
            FROM tasks t JOIN task_recurrences r ON r.idRecurrence=t.idRecurrence
            WHERE t.idTask=:taskId
        ");
        $stmt->execute([':taskId' => $taskId]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    public function configureRecurrence(int $taskId, ?string $frequency, int $interval, ?string $endsOn): bool
    {
        $task = $this->findById($taskId);
        if ($task === null || $task->isDeleted()) return false;
        $allowed = ['daily', 'weekly', 'monthly', 'yearly'];
        if ($frequency === null || $frequency === '') {
            $stmt = $this->pdo->prepare('UPDATE task_recurrences r JOIN tasks t ON t.idRecurrence=r.idRecurrence SET r.isEnabled=0 WHERE t.idTask=:taskId');
            $stmt->execute([':taskId' => $taskId]);
            return $stmt->rowCount() > 0 || $task->getRecurrenceId() === null;
        }
        if (!in_array($frequency, $allowed, true) || $interval < 1 || $interval > 365 || $task->getDueDate() === null) {
            return false;
        }
        if ($endsOn !== null && $endsOn !== '' && !self::isValidDate($endsOn)) return false;
        $dueDate = $task->getDueDate();
        $anchorDay = (int) substr($dueDate, 8, 2);
        $anchorMonth = (int) substr($dueDate, 5, 2);
        $nextDue = $this->nextRecurrenceDate($dueDate, $frequency, $interval, $anchorDay, $anchorMonth);
        if ($endsOn !== null && $endsOn !== '' && $nextDue > $endsOn) return false;
        $this->pdo->beginTransaction();
        try {
            $existing = $task->getRecurrenceId();
            if ($existing !== null) {
                $stmt = $this->pdo->prepare('UPDATE task_recurrences SET frequency=:frequency, intervalCount=:interval, anchorDay=:anchorDay, anchorMonth=:anchorMonth, endsOn=:endsOn, isEnabled=1 WHERE idRecurrence=:id');
                $stmt->execute([
                    ':frequency' => $frequency, ':interval' => $interval,
                    ':anchorDay' => $anchorDay, ':anchorMonth' => $anchorMonth,
                    ':endsOn' => $endsOn ?: null, ':id' => $existing,
                ]);
            } else {
                $stmt = $this->pdo->prepare('INSERT INTO task_recurrences (idTemplateTask,frequency,intervalCount,anchorDay,anchorMonth,endsOn,nextDueDate) VALUES (:taskId,:frequency,:interval,:anchorDay,:anchorMonth,:endsOn,:nextDue)');
                $stmt->execute([
                    ':taskId' => $taskId, ':frequency' => $frequency,
                    ':interval' => $interval, ':anchorDay' => $anchorDay,
                    ':anchorMonth' => $anchorMonth, ':endsOn' => $endsOn ?: null, ':nextDue' => $nextDue,
                ]);
                $recurrenceId = (int) $this->pdo->lastInsertId();
                $this->pdo->prepare('UPDATE tasks SET idRecurrence=:recurrence WHERE idTask=:taskId')
                    ->execute([':recurrence' => $recurrenceId, ':taskId' => $taskId]);
                if ($task->getStatusName() === 'Completed') {
                    $this->generateNextRecurrence($taskId);
                }
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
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
                t.deletedAt,
                t.parentTaskId,
                t.idRecurrence,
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
              AND t.deletedAt IS NULL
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
        $dateConds = ['t.isArchived = 0', 't.deletedAt IS NULL'];
        $params = [];

        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $dateConds[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $params[':' . $key] = $date;
            }
        }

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
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $dateConds[] = 't.difficulty = :difficulty';
            $params[':difficulty'] = $filters['difficulty'];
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
            LEFT JOIN tasks t ON s.idStatus = t.idStatus AND t.isArchived = 0 AND t.deletedAt IS NULL AND " . implode(' AND ', $dateConds) . "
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

        $byDifficultyStmt = $this->pdo->prepare("
            SELECT d.difficulty AS label, COUNT(t.idTask) AS total
            FROM (SELECT 'Easy' AS difficulty UNION ALL SELECT 'Medium' UNION ALL SELECT 'Hard') d
            LEFT JOIN tasks t ON t.difficulty=d.difficulty AND " . implode(' AND ', $dateConds) . "
            GROUP BY d.difficulty
            ORDER BY FIELD(d.difficulty, 'Easy', 'Medium', 'Hard')
        ");
        $byDifficultyStmt->execute($params);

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
            't.deletedAt IS NULL',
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
        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $completedConds[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $completedParams[':' . $key] = $date;
            }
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
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $completedConds[] = 't.difficulty = :difficulty';
            $completedParams[':difficulty'] = $filters['difficulty'];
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

        $metricConds = [
            't.isArchived=0',
            't.deletedAt IS NULL',
            "s.statusName='Completed'",
            't.completedAt IS NOT NULL',
            't.createdAt IS NOT NULL',
        ];
        $metricParams = [];
        if ($dateFrom !== null && self::isValidDate($dateFrom)) {
            $metricConds[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) >= :metricDateFrom';
            $metricParams[':metricDateFrom'] = $dateFrom;
        }
        if ($dateTo !== null && self::isValidDate($dateTo)) {
            $metricConds[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) <= :metricDateTo';
            $metricParams[':metricDateTo'] = $dateTo;
        }
        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $metricConds[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $metricParams[':' . $key] = $date;
            }
        }
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key]) && (int) $filters[$key] > 0) {
                $metricConds[] = $column . ' = :' . $key;
                $metricParams[':' . $key] = (int) $filters[$key];
            }
        }
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $metricConds[] = 't.difficulty = :difficulty';
            $metricParams[':difficulty'] = $filters['difficulty'];
        }
        if (!empty($filters['tag']) && (int) $filters['tag'] > 0) {
            $metricConds[] = 'EXISTS (SELECT 1 FROM tasks_tags mt WHERE mt.idTask=t.idTask AND mt.idTag=:tag)';
            $metricParams[':tag'] = (int) $filters['tag'];
        }
        $metricsStmt = $this->pdo->prepare("
            SELECT COUNT(*) AS completedCount,
                   SUM(CASE WHEN t.dueDate IS NOT NULL AND DATE(t.completedAt) < t.dueDate THEN 1 ELSE 0 END) AS completedEarly,
                   AVG(TIMESTAMPDIFF(SECOND, t.createdAt, t.completedAt)) AS averageCompletionSeconds
            FROM tasks t JOIN statuses s ON s.idStatus=t.idStatus
            WHERE " . implode(' AND ', $metricConds) . "
        ");
        $metricsStmt->execute($metricParams);
        $completionMetrics = $metricsStmt->fetch() ?: [];

        return [
            'summary'    => $summary,
            'byStatus'   => $byStatusStmt->fetchAll(),
            'byPriority' => $byPriorityStmt->fetchAll(),
            'byDifficulty' => $byDifficultyStmt->fetchAll(),
            'byCategory' => $byCategoryStmt->fetchAll(),
            'byMonth'    => $monthly,
            'completionMetrics' => $completionMetrics,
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
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $placeholder = ':' . $key;
                $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) ' . $operator . ' ' . $placeholder;
                $params[$placeholder] = $date;
            }
        }
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $conditions[] = 't.difficulty=:difficulty';
            $params[':difficulty'] = $filters['difficulty'];
        }
        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $conditions[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $params[':' . $key] = $date;
            }
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $sql = $this->taskSelectSql() . "
            WHERE t.isArchived = 0 AND t.deletedAt IS NULL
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
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $placeholder = ':' . $key;
                $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) ' . $operator . ' ' . $placeholder;
                $params[$placeholder] = $date;
            }
        }
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $conditions[] = 't.difficulty=:difficulty';
            $params[':difficulty'] = $filters['difficulty'];
        }
        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $conditions[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $params[':' . $key] = $date;
            }
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $sql = $this->taskSelectSql() . "
            WHERE t.isArchived = 0 AND t.deletedAt IS NULL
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
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $placeholder = ':' . $key;
                $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) ' . $operator . ' ' . $placeholder;
                $params[$placeholder] = $date;
            }
        }
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $conditions[] = 't.difficulty=:difficulty';
            $params[':difficulty'] = $filters['difficulty'];
        }
        foreach (['created_from' => '>=', 'created_to' => '<='] as $key => $operator) {
            $date = (string) ($filters[$key] ?? '');
            if ($date !== '' && self::isValidDate($date)) {
                $conditions[] = 'DATE(t.createdAt) ' . $operator . ' :' . $key;
                $params[':' . $key] = $date;
            }
        }
        $extra = $conditions === [] ? '' : ' AND ' . implode(' AND ', $conditions);
        $stmt = $this->pdo->prepare("
            SELECT tg.tagName, COUNT(DISTINCT t.idTask) AS totalTasks
            FROM tags tg
            LEFT JOIN tasks_tags tt ON tt.idTag = tg.idTag
            LEFT JOIN tasks t ON t.idTask = tt.idTask AND t.isArchived = 0 AND t.deletedAt IS NULL" . $extra . "
            GROUP BY tg.idTag, tg.tagName
            HAVING COUNT(DISTINCT t.idTask) > 0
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
                   t.deletedAt, t.parentTaskId, t.idRecurrence,
                   t.idCategory, c.categoryName, c.color AS categoryColor, t.idPriority, p.priorityLevel,
                   t.idStatus, s.statusName,
                   t.difficulty,
                   GROUP_CONCAT(DISTINCT CONCAT(tg.idTag, ':', HEX(tg.tagName), ':', tg.color)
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
            LEFT JOIN tasks t ON s.idStatus = t.idStatus AND t.isArchived = 0 AND t.deletedAt IS NULL
            GROUP BY s.idStatus, s.statusName
            ORDER BY s.idStatus ASC
        ");
        return $stmt->fetchAll();
    }

    /** @param array<string, mixed> $filters */
    public function countAll(array $filters = []): int
    {
        unset($filters['limit'], $filters['offset']);
        [$conditions, $params] = $this->buildFilterConditions($filters);
        $sql = 'SELECT COUNT(*) FROM tasks t JOIN statuses s ON s.idStatus=t.idStatus';
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string[], 1: array<string, mixed>}
     */
    private function buildFilterConditions(array $filters): array
    {
        $conditions = [];
        $params = [];
        $view = (string) ($filters['view'] ?? '');
        if ($view === 'trash') {
            $conditions[] = 't.deletedAt IS NOT NULL';
        } else {
            $conditions[] = 't.deletedAt IS NULL';
            $conditions[] = !empty($filters['archived_only']) ? 't.isArchived = 1' : 't.isArchived = 0';
        }
        foreach (['status' => 't.idStatus', 'priority' => 't.idPriority', 'category' => 't.idCategory'] as $key => $column) {
            if (!empty($filters[$key])) {
                $conditions[] = $column . ' = :' . $key;
                $params[':' . $key] = (int) $filters[$key];
            }
        }
        if (in_array($filters['difficulty'] ?? null, ['Easy', 'Medium', 'Hard'], true)) {
            $conditions[] = 't.difficulty = :difficulty';
            $params[':difficulty'] = $filters['difficulty'];
        }
        if (!empty($filters['tag'])) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tasks_tags sub WHERE sub.idTask=t.idTask AND sub.idTag=:tag)';
            $params[':tag'] = (int) $filters['tag'];
        }
        if (!empty($filters['no_deadline'])) {
            $conditions[] = 't.dueDate IS NULL';
        }
        if (!empty($filters['overdue'])) {
            $conditions[] = "t.dueDate IS NOT NULL AND t.dueDate<CURDATE() AND s.statusName NOT IN ('Completed','Cancelled')";
        }
        if (!empty($filters['date_from']) && self::isValidDate((string) $filters['date_from'])) {
            $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) >= :dateFrom';
            $params[':dateFrom'] = $filters['date_from'];
        }
        if (!empty($filters['date_to']) && self::isValidDate((string) $filters['date_to'])) {
            $conditions[] = 'COALESCE(t.dueDate, DATE(t.createdAt)) <= :dateTo';
            $params[':dateTo'] = $filters['date_to'];
        }
        if (!empty($filters['parent_task'])) {
            $conditions[] = 't.parentTaskId = :parentTask';
            $params[':parentTask'] = (int) $filters['parent_task'];
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(t.titleTask LIKE :searchTitle OR t.description LIKE :searchDesc)';
            $like = '%' . trim((string) $filters['search']) . '%';
            $params[':searchTitle'] = $like;
            $params[':searchDesc'] = $like;
        }
        return [$conditions, $params];
    }

    private static function isValidDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function generateNextRecurrence(int $taskId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT r.idRecurrence, r.frequency, r.intervalCount, r.anchorDay, r.anchorMonth, r.endsOn, r.nextDueDate,
                   t.titleTask, t.description, t.idCategory, t.idPriority, t.difficulty
            FROM tasks t
            JOIN task_recurrences r ON r.idRecurrence=t.idRecurrence
            WHERE t.idTask=:taskId AND r.isEnabled=1
            FOR UPDATE
        ");
        $stmt->execute([':taskId' => $taskId]);
        $series = $stmt->fetch();
        if (!$series) return;

        $dueDate = (string) $series['nextDueDate'];
        if ($series['endsOn'] !== null && $dueDate > (string) $series['endsOn']) {
            $this->pdo->prepare('UPDATE task_recurrences SET isEnabled=0 WHERE idRecurrence=:id')
                ->execute([':id' => $series['idRecurrence']]);
            return;
        }

        $pending = $this->pdo->query("SELECT idStatus FROM statuses WHERE statusName='Pending' LIMIT 1")->fetchColumn();
        if (!is_numeric($pending)) {
            throw new RuntimeException('Pending status is not configured.');
        }
        $difficulty = (string) $series['difficulty'];
        if (!in_array($difficulty, ['Easy', 'Medium', 'Hard'], true)) {
            throw new RuntimeException('Recurring task has invalid difficulty.');
        }
        $insert = $this->pdo->prepare("
            INSERT IGNORE INTO tasks
                (titleTask, description, dueDate, progress, isArchived, idCategory, idPriority, idStatus, difficulty, idRecurrence)
            VALUES
                (:title, :description, :dueDate, 0, 0, :category, :priority, :status, :difficulty, :recurrence)
        ");
        $insert->execute([
            ':title' => $series['titleTask'],
            ':description' => $series['description'],
            ':dueDate' => $dueDate,
            ':category' => $series['idCategory'],
            ':priority' => $series['idPriority'],
            ':status' => (int) $pending,
            ':difficulty' => $difficulty,
            ':recurrence' => $series['idRecurrence'],
        ]);
        $nextDate = $this->nextRecurrenceDate(
            $dueDate,
            (string) $series['frequency'],
            (int) $series['intervalCount'],
            isset($series['anchorDay']) ? (int) $series['anchorDay'] : null,
            isset($series['anchorMonth']) ? (int) $series['anchorMonth'] : null
        );
        if ($insert->rowCount() > 0) {
            $newTaskId = (int) $this->pdo->lastInsertId();
            $copyTags = $this->pdo->prepare(
                'INSERT IGNORE INTO tasks_tags (idTask, idTag) SELECT :newTask, idTag FROM tasks_tags WHERE idTask=:template'
            );
            $copyTags->execute([':newTask' => $newTaskId, ':template' => $taskId]);
        }
        $enabled = $series['endsOn'] === null || $nextDate <= (string) $series['endsOn'];
        $this->pdo->prepare('UPDATE task_recurrences SET nextDueDate=:nextDate, isEnabled=:enabled WHERE idRecurrence=:id')
            ->execute([
                ':nextDate' => $nextDate,
                ':enabled' => $enabled ? 1 : 0,
                ':id' => $series['idRecurrence'],
            ]);
    }

    private function hasIncompleteDependencies(int $taskId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM task_dependencies d
            JOIN tasks dependency ON dependency.idTask=d.dependsOnTask
            JOIN statuses s ON s.idStatus=dependency.idStatus
            WHERE d.idTask=:taskId AND s.statusName<>'Completed'
        ");
        $stmt->execute([':taskId' => $taskId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function nextRecurrenceDate(string $date, string $frequency, int $interval, ?int $anchorDay = null, ?int $anchorMonth = null): string
    {
        $base = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Baku'));
        if ($base === false) {
            throw new InvalidArgumentException('Cannot calculate recurrence from an invalid date.');
        }
        if ($frequency === 'daily') return $base->modify("+{$interval} days")->format('Y-m-d');
        if ($frequency === 'weekly') return $base->modify("+{$interval} weeks")->format('Y-m-d');
        if ($frequency === 'monthly') {
            $day = $anchorDay ?? (int) $base->format('d');
            $target = $base->modify('first day of this month')->modify("+{$interval} months");
            return $target->setDate(
                (int) $target->format('Y'),
                (int) $target->format('m'),
                min($day, (int) $target->format('t'))
            )->format('Y-m-d');
        }
        if ($frequency === 'yearly') {
            $year = (int) $base->format('Y') + $interval;
            $month = $anchorMonth ?? (int) $base->format('m');
            $monthStart = $base->setDate($year, $month, 1);
            $day = min($anchorDay ?? (int) $base->format('d'), (int) $monthStart->format('t'));
            return $base->setDate($year, $month, $day)->format('Y-m-d');
        }
        throw new InvalidArgumentException('Unsupported recurrence frequency.');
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
                    [$tagId, $tagNameHex, $tagColor] = array_pad(explode(':', $pair, 3), 3, '#64748b');
                    $decodedName = hex2bin($tagNameHex);
                    $tags[] = new Tag((int) $tagId, $decodedName === false ? '' : $decodedName, null, $tagColor);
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
            progress: (int) ($row['progress'] ?? 0),
            parentTaskId: isset($row['parentTaskId']) ? (int) $row['parentTaskId'] : null,
            deletedAt: isset($row['deletedAt']) ? (string) $row['deletedAt'] : null,
            recurrenceId: isset($row['idRecurrence']) ? (int) $row['idRecurrence'] : null,
            difficulty: (string) ($row['difficulty'] ?? 'Medium'),
            categoryColor: (string) ($row['categoryColor'] ?? '#64748b')
        );
    }
}