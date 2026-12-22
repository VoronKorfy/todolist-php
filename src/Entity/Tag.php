<?php
declare(strict_types=1);

class Tag
{
    public function __construct(
        private int $idTag,
        private string $tagName,
        private ?string $assignedAt = null,
        private string $color = '#64748b'
    ) {}

    public function getIdTag(): int { return $this->idTag; }
    public function getTagName(): string { return $this->tagName; }
    public function getAssignedAt(): ?string { return $this->assignedAt; }
    public function getColor(): string { return $this->color; }
}