<?php
declare(strict_types=1);

/** Admin queries for Catalogue > Commercial Categories & Subcategories. */
class CommercialCatalogAdmin
{
    private static function pdo(): PDO
    {
        return Database::connection();
    }

    private static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $st->execute();
        return $st;
    }

    public static function slugify(string $s): string
    {
        return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(trim($s))), '-');
    }

    private static function writeAudit(string $module, string $recordType, int $actorId, string $action, int $recordId, ?array $old, ?array $new): void
    {
        $st = self::pdo()->prepare(
            "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        $st->execute([
            $actorId,
            $action,
            $module,
            $recordType,
            $recordId,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $old === null ? null : json_encode($old),
            $new === null ? null : json_encode($new),
        ]);
    }

    public static function audit(int $actorId, string $action, int $recordId, ?array $old = null, ?array $new = null): void
    {
        self::writeAudit('commercial_categories', 'commercial_category', $actorId, $action, $recordId, $old, $new);
    }

    public static function auditSub(int $actorId, string $action, int $recordId, ?array $old = null, ?array $new = null): void
    {
        self::writeAudit('commercial_categories', 'commercial_subcategory', $actorId, $action, $recordId, $old, $new);
    }

    // ---------- Categories ----------
    public static function categories(): array
    {
        return self::run("SELECT c.*,
              (SELECT COUNT(*) FROM commercial_subcategories s WHERE s.category_id = c.id) AS sub_count,
              (SELECT COUNT(*) FROM properties p JOIN commercial_subcategories s ON s.id = p.commercial_subcategory_id
                 WHERE s.category_id = c.id) AS listings
            FROM commercial_categories c ORDER BY c.sort_order, c.name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function category(int $id): ?array
    {
        $r = self::run("SELECT * FROM commercial_categories WHERE id = :id", [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Original single-message validator (kept for compatibility). */
    public static function validateCategory(string $name, string $slug, int $exceptId = 0): ?string
    {
        if ($name === '' || mb_strlen($name) > 120) return 'Name is required (max 120 characters).';
        if ($slug === '' || mb_strlen($slug) > 140) return 'Slug is required (max 140 characters).';
        if (self::run("SELECT 1 FROM commercial_categories WHERE slug = :s AND id <> :id LIMIT 1",
            [':s' => $slug, ':id' => $exceptId])->fetchColumn()) return 'That slug is already in use.';
        return null;
    }

    /** @return array<string,string> field => message; empty array when valid */
    public static function categoryErrors(string $name, string $slug, string $sortRaw, int $exceptId = 0): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Name is required (max 120 characters).';
        }
        if ($slug === '') {
            $errors['slug'] = 'Enter a slug (letters, numbers and hyphens).';
        } elseif (mb_strlen($slug) > 140) {
            $errors['slug'] = 'Slug must be 140 characters or fewer.';
        } elseif (self::run("SELECT 1 FROM commercial_categories WHERE slug = :s AND id <> :id LIMIT 1",
            [':s' => $slug, ':id' => $exceptId])->fetchColumn()) {
            $errors['slug'] = 'That slug is already in use.';
        }
        if ($sortRaw !== '' && filter_var($sortRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]) === false) {
            $errors['sort_order'] = 'Enter a whole number between 0 and 9999.';
        }
        return $errors;
    }

    /** Creates (id = 0) or updates a category. Returns the category id. */
    public static function saveCategory(int $id, string $name, string $slug, int $sort, int $active): int
    {
        $p = [':n' => $name, ':s' => $slug, ':o' => $sort, ':a' => $active];
        if ($id > 0) {
            self::run("UPDATE commercial_categories SET name=:n, slug=:s, sort_order=:o, is_active=:a WHERE id=:id", $p + [':id' => $id]);
            return $id;
        }
        self::run("INSERT INTO commercial_categories (name, slug, sort_order, is_active) VALUES (:n,:s,:o,:a)", $p);
        return (int)self::pdo()->lastInsertId();
    }

    public static function setActive(int $id, int $active): bool
    {
        self::run("UPDATE commercial_categories SET is_active = :a WHERE id = :id", [':a' => $active, ':id' => $id]);
        return true;
    }

    public static function categoryListings(int $id): int
    {
        return (int)self::run("SELECT COUNT(*) FROM properties p JOIN commercial_subcategories s ON s.id = p.commercial_subcategory_id
            WHERE s.category_id = :id", [':id' => $id])->fetchColumn();
    }

    /** Cascades to its subcategories (FK). Caller must check categoryListings() first. */
    public static function deleteCategory(int $id): bool
    {
        try {
            $st = self::run("DELETE FROM commercial_categories WHERE id = :id", [':id' => $id]);
            return $st->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('CommercialCatalogAdmin::deleteCategory failed: ' . $e->getMessage());
            return false;
        }
    }

    // ---------- Subcategories ----------
    public static function subcategories(int $categoryId): array
    {
        return self::run("SELECT s.*,
              (SELECT COUNT(*) FROM properties p WHERE p.commercial_subcategory_id = s.id) AS listings
            FROM commercial_subcategories s WHERE s.category_id = :c ORDER BY s.sort_order, s.name",
            [':c' => $categoryId])->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function subcategory(int $id): ?array
    {
        $r = self::run("SELECT * FROM commercial_subcategories WHERE id = :id", [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Original single-message validator (kept for compatibility). */
    public static function validateSub(int $categoryId, string $name, int $exceptId = 0): ?string
    {
        if ($name === '' || mb_strlen($name) > 150) return 'Name is required (max 150 characters).';
        if (self::run("SELECT 1 FROM commercial_subcategories WHERE category_id = :c AND name = :n AND id <> :id LIMIT 1",
            [':c' => $categoryId, ':n' => $name, ':id' => $exceptId])->fetchColumn()) return 'This category already has a subcategory with that name.';
        return null;
    }

    /** @return array<string,string> field => message; empty array when valid */
    public static function subErrors(int $categoryId, string $name, string $sortRaw, int $exceptId = 0): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Name is required (max 150 characters).';
        } elseif (self::run("SELECT 1 FROM commercial_subcategories WHERE category_id = :c AND name = :n AND id <> :id LIMIT 1",
            [':c' => $categoryId, ':n' => $name, ':id' => $exceptId])->fetchColumn()) {
            $errors['name'] = 'This category already has a subcategory with that name.';
        }
        if ($sortRaw !== '' && filter_var($sortRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 9999]]) === false) {
            $errors['sort_order'] = 'Enter a whole number between 0 and 9999.';
        }
        return $errors;
    }

    /** Creates (id = 0) or updates a subcategory. Returns the subcategory id. */
    public static function saveSub(int $id, int $categoryId, string $name, string $slug, int $sort, int $active): int
    {
        $p = [':n' => $name, ':s' => $slug, ':o' => $sort, ':a' => $active];
        if ($id > 0) {
            self::run("UPDATE commercial_subcategories SET name=:n, slug=:s, sort_order=:o, is_active=:a WHERE id=:id AND category_id=:c",
                $p + [':id' => $id, ':c' => $categoryId]);
            return $id;
        }
        self::run("INSERT INTO commercial_subcategories (category_id, name, slug, sort_order, is_active) VALUES (:c,:n,:s,:o,:a)",
            $p + [':c' => $categoryId]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function setSubActive(int $id, int $categoryId, int $active): bool
    {
        self::run("UPDATE commercial_subcategories SET is_active = :a WHERE id = :id AND category_id = :c",
            [':a' => $active, ':id' => $id, ':c' => $categoryId]);
        return true;
    }

    public static function subListings(int $id): int
    {
        return (int)self::run("SELECT COUNT(*) FROM properties WHERE commercial_subcategory_id = :id", [':id' => $id])->fetchColumn();
    }

    public static function deleteSub(int $id): bool
    {
        try {
            $st = self::run("DELETE FROM commercial_subcategories WHERE id = :id", [':id' => $id]);
            return $st->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('CommercialCatalogAdmin::deleteSub failed: ' . $e->getMessage());
            return false;
        }
    }
}