<?php
declare(strict_types=1);

/** Admin queries for Catalogue > States, LGAs and Areas. */
class LocationAdmin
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

    public static function audit(int $actorId, string $action, string $recordType, int $recordId, ?array $old = null, ?array $new = null): void
    {
        $st = self::pdo()->prepare(
            "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value, created_at)
             VALUES (?, ?, 'locations', ?, ?, ?, ?, ?, NOW())"
        );
        $st->execute([
            $actorId,
            $action,
            $recordType,
            $recordId,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $old === null ? null : json_encode($old),
            $new === null ? null : json_encode($new),
        ]);
    }

    /**
     * $table / $parentCol are internal constants only, never user input.
     * Slug is unique per parent (states have no parent, and the DB enforces it too).
     */
    private static function slugTaken(string $table, ?string $parentCol, int $parentId, string $slug, int $exceptId): bool
    {
        $sql = "SELECT 1 FROM {$table} WHERE slug = :s AND id <> :id";
        $p = [':s' => $slug, ':id' => $exceptId];
        if ($parentCol !== null) {
            $sql .= " AND {$parentCol} = :p";
            $p[':p'] = $parentId;
        }
        return (bool)self::run($sql . ' LIMIT 1', $p)->fetchColumn();
    }

    /**
     * Shared validation. $currentSlug is the stored slug when editing: an unchanged slug
     * skips the uniqueness check, so rows that already have a duplicate slug can still be edited.
     *
     * @return array<string,string> field => message
     */
    private static function validate(string $table, ?string $parentCol, int $parentId, string $label, int $maxName, int $maxSlug, string $name, string $slug, int $exceptId, ?string $currentSlug): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > $maxName) {
            $errors['name'] = "{$label} name is required (max {$maxName} characters).";
        }
        if ($slug === '') {
            $errors['slug'] = 'Enter a slug (letters, numbers and hyphens).';
        } elseif (mb_strlen($slug) > $maxSlug) {
            $errors['slug'] = "Slug must be {$maxSlug} characters or fewer.";
        } elseif ($slug !== $currentSlug && self::slugTaken($table, $parentCol, $parentId, $slug, $exceptId)) {
            $errors['slug'] = 'That slug is already in use here.';
        }
        return $errors;
    }

    // ================= States =================
    public static function states(): array
    {
        return self::run(
            "SELECT s.id, s.name, s.slug,
                    (SELECT COUNT(*) FROM lgas l WHERE l.state_id = s.id) AS lga_count,
                    (SELECT COUNT(*) FROM properties p WHERE p.state_id = s.id AND p.deleted_at IS NULL) AS listings
             FROM states s ORDER BY s.name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function state(int $id): ?array
    {
        $r = self::run("SELECT id, name, slug FROM states WHERE id = :id", [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function stateErrors(string $name, string $slug, int $exceptId = 0, ?string $currentSlug = null): array
    {
        return self::validate('states', null, 0, 'State', 100, 100, $name, $slug, $exceptId, $currentSlug);
    }

    /** Creates (id = 0) or updates a state. Returns the state id. */
    public static function saveState(int $id, string $name, string $slug): int
    {
        if ($id > 0) {
            self::run("UPDATE states SET name = :n, slug = :s WHERE id = :id", [':n' => $name, ':s' => $slug, ':id' => $id]);
            return $id;
        }
        self::run("INSERT INTO states (name, slug) VALUES (:n, :s)", [':n' => $name, ':s' => $slug]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Listings (including trashed) and estates tied to the state, its LGAs or its areas. */
    public static function stateUsage(int $id): int
    {
        $p = (int)self::run(
            "SELECT COUNT(*) FROM properties
             WHERE state_id = :a OR lga_id IN (SELECT id FROM lgas WHERE state_id = :b)",
            [':a' => $id, ':b' => $id]
        )->fetchColumn();
        $e = (int)self::run(
            "SELECT COUNT(*) FROM estates
             WHERE state_id = :a
                OR lga_id IN (SELECT id FROM lgas WHERE state_id = :b)
                OR area_id IN (SELECT a.id FROM areas a JOIN lgas l ON l.id = a.lga_id WHERE l.state_id = :c)",
            [':a' => $id, ':b' => $id, ':c' => $id]
        )->fetchColumn();
        return $p + $e;
    }

    /** Cascades to its LGAs and their areas (FK). Caller must check stateUsage() first. */
    public static function deleteState(int $id): bool
    {
        try {
            return self::run("DELETE FROM states WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('LocationAdmin::deleteState failed: ' . $e->getMessage());
            return false;
        }
    }

    // ================= LGAs =================
    public static function lgas(int $stateId): array
    {
        return self::run(
            "SELECT l.id, l.name, l.slug,
                    (SELECT COUNT(*) FROM areas a WHERE a.lga_id = l.id) AS area_count,
                    (SELECT COUNT(*) FROM properties p WHERE p.lga_id = l.id AND p.deleted_at IS NULL) AS listings
             FROM lgas l WHERE l.state_id = :s ORDER BY l.name",
            [':s' => $stateId]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** One LGA with its state name. */
    public static function lga(int $id): ?array
    {
        $r = self::run(
            "SELECT l.id, l.state_id, l.name, l.slug, s.name AS state_name
             FROM lgas l JOIN states s ON s.id = l.state_id WHERE l.id = :id",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function lgaErrors(int $stateId, string $name, string $slug, int $exceptId = 0, ?string $currentSlug = null): array
    {
        return self::validate('lgas', 'state_id', $stateId, 'LGA', 100, 100, $name, $slug, $exceptId, $currentSlug);
    }

    /** Creates (id = 0) or updates an LGA. Returns the LGA id. */
    public static function saveLga(int $id, int $stateId, string $name, string $slug): int
    {
        if ($id > 0) {
            self::run(
                "UPDATE lgas SET name = :n, slug = :s WHERE id = :id AND state_id = :st",
                [':n' => $name, ':s' => $slug, ':id' => $id, ':st' => $stateId]
            );
            return $id;
        }
        self::run("INSERT INTO lgas (state_id, name, slug) VALUES (:st, :n, :s)", [':st' => $stateId, ':n' => $name, ':s' => $slug]);
        return (int)self::pdo()->lastInsertId();
    }

    public static function lgaUsage(int $id): int
    {
        $p = (int)self::run(
            "SELECT COUNT(*) FROM properties
             WHERE lga_id = :a OR area_id IN (SELECT id FROM areas WHERE lga_id = :b)",
            [':a' => $id, ':b' => $id]
        )->fetchColumn();
        $e = (int)self::run(
            "SELECT COUNT(*) FROM estates
             WHERE lga_id = :a OR area_id IN (SELECT id FROM areas WHERE lga_id = :b)",
            [':a' => $id, ':b' => $id]
        )->fetchColumn();
        return $p + $e;
    }

    /** Cascades to its areas (FK). Caller must check lgaUsage() first. */
    public static function deleteLga(int $id): bool
    {
        try {
            return self::run("DELETE FROM lgas WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('LocationAdmin::deleteLga failed: ' . $e->getMessage());
            return false;
        }
    }

    // ================= Areas =================
    private static function areaWhere(int $lgaId, string $keyword): array
    {
        $w = 'a.lga_id = :l';
        $p = [':l' => $lgaId];
        if ($keyword !== '') {
            $w .= ' AND (a.name LIKE :k1 OR a.slug LIKE :k2)';
            $like = '%' . $keyword . '%';
            $p[':k1'] = $p[':k2'] = $like;
        }
        return [$w, $p];
    }

    public static function areas(int $lgaId, string $keyword, int $page, int $perPage): array
    {
        [$where, $p] = self::areaWhere($lgaId, $keyword);
        $p[':limit'] = max(1, $perPage);
        $p[':offset'] = max(0, ($page - 1) * $perPage);
        return self::run(
            "SELECT a.id, a.name, a.slug,
                    (SELECT COUNT(*) FROM properties pr WHERE pr.area_id = a.id AND pr.deleted_at IS NULL) AS listings
             FROM areas a WHERE {$where}
             ORDER BY a.name
             LIMIT :limit OFFSET :offset",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function areaCount(int $lgaId, string $keyword): int
    {
        [$where, $p] = self::areaWhere($lgaId, $keyword);
        return (int)self::run("SELECT COUNT(*) FROM areas a WHERE {$where}", $p)->fetchColumn();
    }

    public static function area(int $id): ?array
    {
        $r = self::run("SELECT id, lga_id, name, slug FROM areas WHERE id = :id", [':id' => $id])->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    public static function areaErrors(int $lgaId, string $name, string $slug, int $exceptId = 0, ?string $currentSlug = null): array
    {
        return self::validate('areas', 'lga_id', $lgaId, 'Area', 120, 120, $name, $slug, $exceptId, $currentSlug);
    }

    /** Creates (id = 0) or updates an area. Returns the area id. */
    public static function saveArea(int $id, int $lgaId, string $name, string $slug): int
    {
        if ($id > 0) {
            self::run(
                "UPDATE areas SET name = :n, slug = :s WHERE id = :id AND lga_id = :l",
                [':n' => $name, ':s' => $slug, ':id' => $id, ':l' => $lgaId]
            );
            return $id;
        }
        self::run("INSERT INTO areas (lga_id, name, slug) VALUES (:l, :n, :s)", [':l' => $lgaId, ':n' => $name, ':s' => $slug]);
        return (int)self::pdo()->lastInsertId();
    }

    /** Listings (including trashed) and estates that use the area. */
    public static function areaUsage(int $id): int
    {
        $p = (int)self::run("SELECT COUNT(*) FROM properties WHERE area_id = :id", [':id' => $id])->fetchColumn();
        $e = (int)self::run("SELECT COUNT(*) FROM estates WHERE area_id = :id", [':id' => $id])->fetchColumn();
        return $p + $e;
    }

    public static function deleteArea(int $id): bool
    {
        try {
            return self::run("DELETE FROM areas WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (PDOException $e) {
            error_log('LocationAdmin::deleteArea failed: ' . $e->getMessage());
            return false;
        }
    }
}