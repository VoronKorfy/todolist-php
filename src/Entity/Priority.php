<?php
declare(strict_types=1);

class Priority
{
    public function __construct(
        private int $idPriority,
        private string $priorityLevel
    ) {}

    public function getIdPriority(): int { return $this->idPriority; }
    public function getPriorityLevel(): string { return $this->priorityLevel; }
}