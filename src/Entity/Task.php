<?php
declare(strict_types=1);

class Task
{
    /** @param Tag[] $tags */
    public function __construct(
        private ?int $idTask,
        private string $titleTask,
        private ?string $description,
        private ?string $dueDate,
        private int $idCategory,
        private int $idPriority,
        private int $idStatus,
        private string $categoryName = '',
        private string $priorityLevel = '',
        private string $statusName = '',
        private array $tags = [],
        private bool $isArchived = false,
        private ?string $createdAt = null,
        private ?string $updatedAt = null,
        private int $progress = 0,
        private ?int $parentTaskId = null,
        private ?string $deletedAt = null,
        private ?int $recurrenceId = null,
        private string $difficulty = 'Medium',
        private string $categoryColor = '#64748b'
    ) {}

    public function getIdTask(): ?int { return $this->idTask; }
    public function getTitleTask(): string { return $this->titleTask; }
    public function getDescription(): ?string { return $this->description; }
    public function getDueDate(): ?string { return $this->dueDate; }
    public function getIdCategory(): int { return $this->idCategory; }
    public function getIdPriority(): int { return $this->idPriority; }
    public function getIdStatus(): int { return $this->idStatus; }
    public function getCategoryName(): string { return $this->categoryName; }
    public function getPriorityLevel(): string { return $this->priorityLevel; }
    public function getStatusName(): string { return $this->statusName; }
    /** @return Tag[] */
    public function getTags(): array { return $this->tags; }
    public function isArchived(): bool { return $this->isArchived; }
    public function getCreatedAt(): ?string { return $this->createdAt; }
    public function getUpdatedAt(): ?string { return $this->updatedAt; }
    public function getProgress(): int { return $this->progress; }
    public function getParentTaskId(): ?int { return $this->parentTaskId; }
    public function getDeletedAt(): ?string { return $this->deletedAt; }
    public function getRecurrenceId(): ?int { return $this->recurrenceId; }
    public function getDifficulty(): string { return $this->difficulty; }
    public function getCategoryColor(): string { return $this->categoryColor; }
    public function isDeleted(): bool { return $this->deletedAt !== null; }

    public function isOverdue(): bool
    {
        if ($this->dueDate === null || in_array($this->statusName, ['Completed', 'Cancelled'], true)) {
            return false;
        }
        $timezone = new DateTimeZone('Asia/Baku');
        $today = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
        return $this->dueDate < $today;
    }
}