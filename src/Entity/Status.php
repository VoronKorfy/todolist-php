<?php
declare(strict_types=1);

class Status
{
    public function __construct(
        private int $idStatus,
        private string $statusName
    ) {}

    public function getIdStatus(): int { return $this->idStatus; }
    public function getStatusName(): string { return $this->statusName; }
}