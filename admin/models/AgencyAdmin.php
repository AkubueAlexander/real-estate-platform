<?php
declare(strict_types=1);

class AgencyAdmin
{
    public const STATUSES = ['active', 'suspended'];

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

    private const FROM = "FROM agencies ag JOIN users o ON o.id = ag.owner_user_id";

    private const COLUMNS = "ag.id, ag.name, o.phone, ag.slug, ag.office_address, ag.cac_number, ag.status, ag.created_at,
                       o.id AS owner_id, o.full_name AS owner_name, o.email AS owner_email,
                       (SELECT COUNT(*) FROM agency_members m WHERE m.agency_id = ag.id) AS member_count,
                       (SELECT COUNT(*) FROM properties p WHERE p.agency_id = ag.id AND p.deleted_at IS NULL) AS listing_count";

    
   private static function where(array $f): array
{
    $w = ['1=1'];
    $p = [];

    if (($f['keyword'] ?? '') !== '') {
        $w[] = '(ag.name LIKE :k1 OR ag.cac_number LIKE :k2 OR o.full_name LIKE :k3 OR o.email LIKE :k4)';
        $like = '%' . $f['keyword'] . '%';
        $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
    }
    if (in_array($f['status'] ?? '', self::STATUSES, true)) {
        $w[] = 'ag.status = :status';
        $p[':status'] = $f['status'];
    }
    if (($f['date_from'] ?? '') !== '') {
        $w[] = 'ag.created_at >= :date_from';
        $p[':date_from'] = $f['date_from'] . ' 00:00:00';
    }
    if (($f['date_to'] ?? '') !== '') {
        $w[] = 'ag.created_at < :date_to';
        $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
    }
    return [implode(' AND ', $w), $p];
}

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::COLUMNS . "
                " . self::FROM . "
                WHERE $where
                ORDER BY ag.created_at DESC, ag.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    /** Counts for the stat cards. Same filters as the list; verification and plan come from the owner. */
public static function stats(array $filters): array
{
    [$where, $p] = self::where($filters);

    $row = self::run(
        "SELECT
            COUNT(*)                                AS total,
            COALESCE(SUM(t.email_verified = 1), 0)  AS verified,
            COALESCE(SUM(t.email_verified = 0), 0)  AS unverified,
            COALESCE(SUM(t.plan = 'free'), 0)       AS plan_free,
            COALESCE(SUM(t.plan = 'regular'), 0)    AS plan_regular,
            COALESCE(SUM(t.plan = 'standard'), 0)   AS plan_standard,
            COALESCE(SUM(t.plan IS NULL), 0)        AS plan_none
         FROM (
            SELECT ag.id, o.email_verified,
                   (SELECT LOWER(TRIM(sp.name))
                      FROM subscriptions s
                      JOIN subscription_plans sp ON sp.id = s.plan_id
                     WHERE s.user_id = o.id
                       AND s.status = 'active'
                       AND s.ends_at > NOW()
                     ORDER BY s.ends_at DESC, s.id DESC
                     LIMIT 1) AS plan
            " . self::FROM . "
             WHERE $where
         ) t",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return array_map('intval', $row + [
        'total' => 0, 'verified' => 0, 'unverified' => 0,
        'plan_free' => 0, 'plan_regular' => 0, 'plan_standard' => 0, 'plan_none' => 0,
    ]);
}

    /** One agency with owner and counts. */
    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE ag.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function nameTaken(string $name, int $exceptId): bool
    {
        $st = self::run(
            "SELECT COUNT(*) FROM agencies WHERE name = :name AND id <> :id",
            [':name' => $name, ':id' => $exceptId]
        );
        return (int)$st->fetchColumn() > 0;
    }

    public static function updateAgency(int $id, array $d): bool
    {
        $st = self::pdo()->prepare(
            "UPDATE agencies SET name = ?, office_address = ?, cac_number = ?, status = ? WHERE id = ?"
        );
        return $st->execute([
            $d['name'],
            $d['office_address'] !== '' ? $d['office_address'] : null,
            $d['cac_number'] !== '' ? $d['cac_number'] : null,
            $d['status'],
            $id,
        ]);
    }

    public static function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $st = self::pdo()->prepare("UPDATE agencies SET status = ? WHERE id = ?");
        $st->execute([$status, $id]);
        return true;
    }

    public static function audit(int $actorId, string $action, int $recordId, ?array $old = null, ?array $new = null): void
    {
        $st = self::pdo()->prepare(
            "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value, created_at)
             VALUES (?, ?, 'agencies', 'agency', ?, ?, ?, ?, NOW())"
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