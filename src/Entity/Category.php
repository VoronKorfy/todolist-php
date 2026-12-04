<?php
declare(strict_types=1);

class Category
{
    public function __construct(
        private int $idCategory,
        private string $categoryName
    ) {}

    public function getIdCategory(): int { return $this->idCategory; }
    public function getCategoryName(): string { return $this->categoryName; }
}