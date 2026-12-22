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
        $stmt = $this->pdo->query("SELECT idCategory, categoryName, color FROM categories ORDER BY idCategory ASC");
        return array_map(
            static fn(array $r): Category => new Category((int) $r['idCategory'], $r['categoryName'], (string) $r['color']),
            $stmt->fetchAll()
        );
    }

    /** @return array<int, array{active:int,archived:int}> */
    public function getCategoryTaskCounts(): array
    {
        $stmt = $this->pdo->query("
            SELECT c.idCategory,
                   SUM(CASE WHEN t.isArchived=0 THEN 1 ELSE 0 END) AS activeCount,
                   SUM(CASE WHEN t.isArchived=1 THEN 1 ELSE 0 END) AS archivedCount
            FROM categories c
            LEFT JOIN tasks t ON t.idCategory=c.idCategory AND t.deletedAt IS NULL
            GROUP BY c.idCategory
        ");
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['idCategory']] = [
                'active' => (int) $row['activeCount'],
                'archived' => (int) $row['archivedCount'],
            ];
        }
        return $counts;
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
        $stmt = $this->pdo->query("SELECT idTag, tagName, color FROM tags ORDER BY tagName ASC");
        return array_map(
            static fn(array $r): Tag => new Tag((int) $r['idTag'], $r['tagName'], null, (string) $r['color']),
            $stmt->fetchAll()
        );
    }

    /** @return array<int, array{active:int,archived:int}> */
    public function getTagTaskCounts(): array
    {
        $stmt = $this->pdo->query("
            SELECT tg.idTag,
                   COUNT(DISTINCT CASE WHEN t.isArchived=0 THEN t.idTask END) AS activeCount,
                   COUNT(DISTINCT CASE WHEN t.isArchived=1 THEN t.idTask END) AS archivedCount
            FROM tags tg
            LEFT JOIN tasks_tags tt ON tt.idTag=tg.idTag
            LEFT JOIN tasks t ON t.idTask=tt.idTask AND t.deletedAt IS NULL
            GROUP BY tg.idTag
        ");
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['idTag']] = [
                'active' => (int) $row['activeCount'],
                'archived' => (int) $row['archivedCount'],
            ];
        }
        return $counts;
    }

    public function createCategory(string $name, string $color = '#64748b'): bool
    {
        $clean = trim($name);
        if ($clean === '' || mb_strlen($clean) > 50 || !self::isValidColor($color)) {
            return false;
        }

        $check = $this->pdo->prepare("SELECT 1 FROM categories WHERE LOWER(categoryName) = LOWER(:name) LIMIT 1");
        $check->execute([':name' => $clean]);
        if ($check->fetchColumn()) {
            return false;
        }

        $stmt = $this->pdo->prepare("INSERT INTO categories (categoryName, color) VALUES (:name, :color)");
        return $stmt->execute([':name' => $clean, ':color' => $color]);
    }

    public function createTag(string $name, string $color = '#64748b'): bool
    {
        $clean = ltrim(trim($name), '#');
        if ($clean === '' || mb_strlen($clean) > 50 || !self::isValidColor($color)) {
            return false;
        }

        $check = $this->pdo->prepare("SELECT 1 FROM tags WHERE LOWER(tagName) = LOWER(:name) LIMIT 1");
        $check->execute([':name' => $clean]);
        if ($check->fetchColumn()) {
            return false;
        }

        $stmt = $this->pdo->prepare("INSERT INTO tags (tagName, color) VALUES (:name, :color)");
        return $stmt->execute([':name' => $clean, ':color' => $color]);
    }

    public function updateCategory(int $id, string $name, ?string $color = null): bool
    {
        $clean = trim($name);
        if ($id < 1 || $clean === '' || mb_strlen($clean) > 50 || ($color !== null && !self::isValidColor($color))) return false;
        $check = $this->pdo->prepare("SELECT 1 FROM categories WHERE LOWER(categoryName)=LOWER(:name) AND idCategory<>:id LIMIT 1");
        $check->execute([':name' => $clean, ':id' => $id]);
        if ($check->fetchColumn()) return false;
        $stmt = $this->pdo->prepare("UPDATE categories SET categoryName=:name, color=COALESCE(:color,color) WHERE idCategory=:id");
        $stmt->execute([':name' => $clean, ':color' => $color, ':id' => $id]);
        if ($stmt->rowCount() > 0) return true;
        $exists = $this->pdo->prepare('SELECT 1 FROM categories WHERE idCategory=:id');
        $exists->execute([':id' => $id]);
        return $exists->fetchColumn() !== false;
    }

    public function deleteCategory(int $id, ?int $replacementCategoryId = null): bool
    {
        if ($id < 1) return false;
        if ($replacementCategoryId === null) {
            $inUse = $this->pdo->prepare("SELECT 1 FROM tasks WHERE idCategory=:id LIMIT 1");
            $inUse->execute([':id' => $id]);
            if ($inUse->fetchColumn()) return false;
            $stmt = $this->pdo->prepare("DELETE FROM categories WHERE idCategory=:id");
            $stmt->execute([':id' => $id]);
            return $stmt->rowCount() > 0;
        }
        if ($replacementCategoryId < 1 || $replacementCategoryId === $id) return false;
        $this->pdo->beginTransaction();
        try {
            $target = $this->pdo->prepare('SELECT 1 FROM categories WHERE idCategory=:id FOR UPDATE');
            $target->execute([':id' => $replacementCategoryId]);
            if (!$target->fetchColumn()) {
                $this->pdo->rollBack();
                return false;
            }
            $move = $this->pdo->prepare('UPDATE tasks SET idCategory=:replacement WHERE idCategory=:id');
            $move->execute([':replacement' => $replacementCategoryId, ':id' => $id]);
            $stmt = $this->pdo->prepare('DELETE FROM categories WHERE idCategory=:id');
            $stmt->execute([':id' => $id]);
            $deleted = $stmt->rowCount() > 0;
            if (!$deleted) {
                $this->pdo->rollBack();
                return false;
            }
            $this->pdo->commit();
            return true;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }

    public function updateTag(int $id, string $name, ?string $color = null): bool
    {
        $clean = ltrim(trim($name), '#');
        if ($id < 1 || $clean === '' || mb_strlen($clean) > 50 || ($color !== null && !self::isValidColor($color))) return false;
        $check = $this->pdo->prepare("SELECT 1 FROM tags WHERE LOWER(tagName)=LOWER(:name) AND idTag<>:id LIMIT 1");
        $check->execute([':name' => $clean, ':id' => $id]);
        if ($check->fetchColumn()) return false;
        $stmt = $this->pdo->prepare("UPDATE tags SET tagName=:name, color=COALESCE(:color,color) WHERE idTag=:id");
        $stmt->execute([':name' => $clean, ':color' => $color, ':id' => $id]);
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

    private static function isValidColor(string $color): bool
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1;
    }
}