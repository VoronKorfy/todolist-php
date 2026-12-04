<?php
declare(strict_types=1);

require_once __DIR__ . '/../Entity/Category.php';
require_once __DIR__ . '/../Entity/Priority.php';
require_once __DIR__ . '/../Entity/Status.php';
require_once __DIR__ . '/../Entity/Tag.php';

class LookupRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return Category[] */
    public function getAllCategories(): array
    {
        $stmt = $this->pdo->query("SELECT idCategory, categoryName FROM categories ORDER BY idCategory ASC");
        return array_map(
            static fn(array $r): Category => new Category((int) $r['idCategory'], $r['categoryName']),
            $stmt->fetchAll()
        );
    }

    /** @return Priority[] */
    public function getAllPriorities(): array
    {
        $stmt = $this->pdo->query("SELECT idPriority, priorityLevel FROM priorities ORDER BY idPriority ASC");
        return array_map(
            static fn(array $r): Priority => new Priority((int) $r['idPriority'], $r['priorityLevel']),
            $stmt->fetchAll()
        );
    }

    /** @return Status[] */
    public function getAllStatuses(): array
    {
        $stmt = $this->pdo->query("SELECT idStatus, statusName FROM statuses ORDER BY idStatus ASC");
        return array_map(
            static fn(array $r): Status => new Status((int) $r['idStatus'], $r['statusName']),
            $stmt->fetchAll()
        );
    }

    /** @return Tag[] */
    public function getAllTags(): array
    {
        $stmt = $this->pdo->query("SELECT idTag, tagName FROM tags ORDER BY tagName ASC");
        return array_map(
            static fn(array $r): Tag => new Tag((int) $r['idTag'], $r['tagName']),
            $stmt->fetchAll()
        );
    }
}