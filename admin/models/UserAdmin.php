<?php
declare(strict_types=1);


class UserAdmin
{
    public const ROLES = [
        'super_admin', 'admin','agency_owner','agent', 'buyer',
    ];

    public const STATUSES = ['active', 'suspended', 'deactivated', 'pending'];

    private static function db(): PDO
    {
        return Database::connection();
    }

    /** @return array{0:string,1:array} WHERE clause and positional params */
  private static function where(array $f): array
{
    $w = [];
    $p = [];

    $w[] = !empty($f['deleted']) ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL';

    // Optional role scope (used by the staff page); the Users page doesn't pass it.
    $scope = array_values(array_filter((array)($f['roles'] ?? []), 'is_string'));
    if ($scope) {
        $w[] = 'role IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($p, ...$scope);
    }

    if (!empty($f['role']) && (in_array($f['role'], self::ROLES, true) || in_array($f['role'], $scope, true))) {
        $w[] = 'role = ?';
        $p[] = $f['role'];
    }
    if (!empty($f['status']) && in_array($f['status'], self::STATUSES, true)) {
        $w[] = 'status = ?';
        $p[] = $f['status'];
    }
    if (!empty($f['keyword'])) {
        $like = '%' . $f['keyword'] . '%';
        $w[] = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
        array_push($p, $like, $like, $like);
    }
    if (!empty($f['date_from'])) {
        $w[] = 'created_at >= ?';
        $p[] = $f['date_from'] . ' 00:00:00';
    }
    if (!empty($f['date_to'])) {
        $w[] = 'created_at < ?';
        $p[] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
    }

    return [implode(' AND ', $w), $p];
}

/** Counts for the stat cards. Uses the exact same filters as the list. */
public static function stats(array $filters): array
{
    [$where, $params] = self::where($filters);

    $st = self::db()->prepare(
        "SELECT
            COUNT(*)                                   AS total,
            COALESCE(SUM(t.email_verified = 1), 0)     AS verified,
            COALESCE(SUM(t.email_verified = 0), 0)     AS unverified,
            COALESCE(SUM(t.plan = 'free'), 0)          AS plan_free,
            COALESCE(SUM(t.plan = 'regular'), 0)       AS plan_regular,
            COALESCE(SUM(t.plan = 'standard'), 0)      AS plan_standard,
            COALESCE(SUM(t.plan IS NULL), 0)           AS plan_none
         FROM (
            SELECT u.email_verified,
                   (SELECT LOWER(TRIM(sp.name))
                      FROM subscriptions s
                      JOIN subscription_plans sp ON sp.id = s.plan_id
                     WHERE s.user_id = u.id
                       AND s.status = 'active'
                       AND s.ends_at > NOW()
                     ORDER BY s.ends_at DESC, s.id DESC
                     LIMIT 1) AS plan
              FROM users u
             WHERE {$where}
         ) t"
    );
    $st->execute($params);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];

    return array_map('intval', $row + [
        'total' => 0, 'verified' => 0, 'unverified' => 0,
        'plan_free' => 0, 'plan_regular' => 0, 'plan_standard' => 0, 'plan_none' => 0,
    ]);
}

   
   
    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $params] = self::where($filters);
        $perPage = max(1, $perPage);
        $offset = (max(1, $page) - 1) * $perPage;

        $st = self::db()->prepare(
            "SELECT id, full_name, email, phone, role, status, email_verified,
                    last_login_at, created_at, deleted_at, is_demo
             FROM users
             WHERE {$where}
             ORDER BY created_at DESC, id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::where($filters);
        $st = self::db()->prepare("SELECT COUNT(*) FROM users WHERE {$where}");
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    public static function find(int $id): ?array
{
    $st = self::db()->prepare(
        "SELECT id, full_name, email, phone, role, status, email_verified,
                last_login_at, created_at, deleted_at, is_demo
         FROM users WHERE id = ? LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

    public static function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $st = self::db()->prepare("UPDATE users SET status = ?, updated_at = NOW() WHERE id = ? AND deleted_at IS NULL");
        $st->execute([$status, $id]);
        return $st->rowCount() > 0;
    }

    /** Soft delete: keeps the row, hides it from the platform. */
    public static function softDelete(int $id): bool
    {
        $st = self::db()->prepare(
            "UPDATE users SET deleted_at = NOW(), status = 'deactivated', updated_at = NOW()
             WHERE id = ? AND deleted_at IS NULL"
        );
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    /** Restores a soft-deleted user as active. */
    public static function restore(int $id): bool
    {
        $st = self::db()->prepare(
            "UPDATE users SET deleted_at = NULL, status = 'active', updated_at = NOW()
             WHERE id = ? AND deleted_at IS NOT NULL"
        );
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }

    public static function audit(int $actorId, string $action, int $recordId, ?array $old = null, ?array $new = null): void
    {
        $st = self::db()->prepare(
            "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value, created_at)
             VALUES (?, ?, 'users', 'user', ?, ?, ?, ?, NOW())"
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

    public static function emailTaken(string $email, int $exceptId): bool
{
    $st = self::db()->prepare("SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?");
    $st->execute([$email, $exceptId]);
    return (int)$st->fetchColumn() > 0;
}

public static function updateProfile(int $id, array $d): bool
{
    $st = self::db()->prepare(
        "UPDATE users
         SET full_name = ?, email = ?, phone = ?, role = ?, status = ?, updated_at = NOW()
         WHERE id = ? AND deleted_at IS NULL"
    );
    return $st->execute([
        $d['full_name'],
        $d['email'],
        $d['phone'] !== '' ? $d['phone'] : null,
        $d['role'],
        $d['status'],
        $id,
    ]);
}

}