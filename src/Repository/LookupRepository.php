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

    public function createCategory(string $name): bool
    {
        $clean = trim($name);
        if ($clean === '' || mb_strlen($clean) > 50) {
            return false;
        }

        $check = $this->pdo->prepare("SELECT 1 FROM categories WHERE LOWER(categoryName) = LOWER(:name) LIMIT 1");
        $check->execute([':name' => $clean]);
        if ($check->fetchColumn()) {
            return false;
        }

        $stmt = $this->pdo->prepare("INSERT INTO categories (categoryName) VALUES (:name)");
        return $stmt->execute([':name' => $clean]);
    }

    public function createTag(string $name): bool
    {
        $clean = ltrim(trim($name), '#');
        if ($clean === '' || mb_strlen($clean) > 50) {
            return false;
        }

        $check = $this->pdo->prepare("SELECT 1 FROM tags WHERE LOWER(tagName) = LOWER(:name) LIMIT 1");
        $check->execute([':name' => $clean]);
        if ($check->fetchColumn()) {
            return false;
        }

        $stmt = $this->pdo->prepare("INSERT INTO tags (tagName) VALUES (:name)");
        return $stmt->execute([':name' => $clean]);
    }

    public function updateCategory(int $id, string $name): bool
    {
        $clean = trim($name);
        if ($id < 1 || $clean === '' || mb_strlen($clean) > 50) return false;
        $check = $this->pdo->prepare("SELECT 1 FROM categories WHERE LOWER(categoryName)=LOWER(:name) AND idCategory<>:id LIMIT 1");
        $check->execute([':name' => $clean, ':id' => $id]);
        if ($check->fetchColumn()) return false;
        $stmt = $this->pdo->prepare("UPDATE categories SET categoryName=:name WHERE idCategory=:id");
        $stmt->execute([':name' => $clean, ':id' => $id]);
        if ($stmt->rowCount() > 0) return true;
        $exists = $this->pdo->prepare('SELECT 1 FROM categories WHERE idCategory=:id');
        $exists->execute([':id' => $id]);
        return $exists->fetchColumn() !== false;
    }

    public function deleteCategory(int $id): bool
    {
        if ($id < 1) return false;
        $inUse = $this->pdo->prepare("SELECT 1 FROM tasks WHERE idCategory=:id LIMIT 1");
        $inUse->execute([':id' => $id]);
        if ($inUse->fetchColumn()) return false;
        $stmt = $this->pdo->prepare("DELETE FROM categories WHERE idCategory=:id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function updateTag(int $id, string $name): bool
    {
        $clean = ltrim(trim($name), '#');
        if ($id < 1 || $clean === '' || mb_strlen($clean) > 50) return false;
        $check = $this->pdo->prepare("SELECT 1 FROM tags WHERE LOWER(tagName)=LOWER(:name) AND idTag<>:id LIMIT 1");
        $check->execute([':name' => $clean, ':id' => $id]);
        if ($check->fetchColumn()) return false;
        $stmt = $this->pdo->prepare("UPDATE tags SET tagName=:name WHERE idTag=:id");
        $stmt->execute([':name' => $clean, ':id' => $id]);
        if ($stmt->rowCount() > 0) return true;
        $exists = $this->pdo->prepare('SELECT 1 FROM tags WHERE idTag=:id');
        $exists->execute([':id' => $id]);
        return $exists->fetchColumn() !== false;
    }

    public function deleteTag(int $id): bool
    {
        if ($id < 1) return false;
        $stmt = $this->pdo->prepare("DELETE FROM tags WHERE idTag=:id");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}