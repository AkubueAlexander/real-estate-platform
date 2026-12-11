<?php
declare(strict_types=1);

/** Admin queries for Catalogue > Property Types. */
class PropertyTypeAdmin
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
        $s = strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim((string)$s, '-');
    }

    /** All types with how many (non-trashed) listings use each. */
    public static function all(): array
    {
        return self::run("SELECT pt.id, pt.name, pt.slug,
                (SELECT COUNT(*) FROM properties p WHERE p.property_type_id = pt.id AND p.deleted_at IS NULL) AS listings
            FROM property_types pt ORDER BY pt.name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        $r = self::run("SELECT id, name, slug FROM property_types WHERE id = :id", [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    private static function slugTaken(string $slug, int $exceptId = 0): bool
    {
        return (bool)self::run(
            "SELECT 1 FROM property_types WHERE slug = :s AND id <> :id LIMIT 1",
            [':s' => $slug, ':id' => $exceptId]
        )->fetchColumn();
    }

    /** @return array<string,string> field => message; empty array when valid */
    public static function validate(string $name, string $slug, int $exceptId = 0): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > 50) {
            $errors['name'] = 'Name is required (max 50 characters).';
        }
        if ($slug === '') {
            $errors['slug'] = 'Enter a slug (letters, numbers and hyphens).';
        } elseif (mb_strlen($slug) > 50) {
            $errors['slug'] = 'Slug must be 50 characters or fewer.';
        } elseif (self::slugTaken($slug, $exceptId)) {
            $errors['slug'] = 'That slug is already used by another type.';
        }
        return $errors;
    }

    public static function create(string $name, string $slug): int
    {
        self::run("INSERT INTO property_types (name, slug) VALUES (:n, :s)", [':n' => $name, ':s' => $slug]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(int $id, string $name, string $slug): bool
    {
        self::run(
            "UPDATE property_types SET name = :n, slug = :s WHERE id = :id",
            [':n' => $name, ':s' => $slug, ':id' => $id]
        );
        return true;
    }

    /** Count of ALL properties (including trashed) using the type: FK blocks deletion. */
    public static function usage(int $id): int
    {
        return (int)self::run("SELECT COUNT(*) FROM properties WHERE property_type_id = :id", [':id' => $id])->fetchColumn();
    }

    public static function delete(int $id): bool
    {
        try {
            $st = self::run("DELETE FROM property_types WHERE id = :id", [':id' => $id]);
            return $st->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('PropertyTypeAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function audit(int $actorId, string $action, int $recordId, ?array $old = null, ?array $new = null): void
    {
        $st = self::pdo()->prepare(
            "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value, created_at)
             VALUES (?, ?, 'property_types', 'property_type', ?, ?, ?, ?, NOW())"
        );
        $st->execute([
            $actorId,
            $action,
            $recordId,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $old === null ? null : json_encode($old),
            $new === null ? null : json_encode($new),
        ]);
    }
}