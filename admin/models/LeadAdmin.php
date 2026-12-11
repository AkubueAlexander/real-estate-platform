<?php
declare(strict_types=1);

class LeadAdmin
{
    public const STATUSES = ['new', 'contacted', 'inspection_scheduled', 'negotiating', 'closed', 'lost'];
    public const SOURCES  = ['direct', 'influencer', 'search', 'whatsapp', 'call'];
    public const STAFF_ROLES = ['super_admin', 'admin', 'operations_manager', 'verification_officer', 'finance_officer', 'support_staff'];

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

    private const FROM = "FROM leads l
        LEFT JOIN users b ON b.id = l.buyer_user_id
        LEFT JOIN users a ON a.id = l.agent_user_id
        LEFT JOIN users s ON s.id = l.assigned_to
        LEFT JOIN properties p ON p.id = l.property_id";

    private const COLUMNS = "l.id, l.property_id, l.agent_user_id, l.buyer_user_id, l.guest_name, l.guest_phone,
                       l.guest_email, l.message, l.source, l.status, l.assigned_to, l.created_at, l.updated_at,
                       COALESCE(b.full_name, l.guest_name) AS lead_name,
                       COALESCE(b.email, l.guest_email)    AS lead_email,
                       COALESCE(b.phone, l.guest_phone)    AS lead_phone,
                       p.title AS property_title,
                       a.full_name AS agent_name,
                       s.full_name AS assignee_name";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(COALESCE(b.full_name, l.guest_name) LIKE :k1
                  OR COALESCE(b.email, l.guest_email) LIKE :k2
                  OR COALESCE(b.phone, l.guest_phone) LIKE :k3
                  OR p.title LIKE :k4
                  OR a.full_name LIKE :k5)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4', 'k5'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'l.status = :status';
            $p[':status'] = $f['status'];
        }
        if (in_array($f['source'] ?? '', self::SOURCES, true)) {
            $w[] = 'l.source = :source';
            $p[':source'] = $f['source'];
        }
            if (($f['date_from'] ?? '') !== '') {
        $w[] = 'l.created_at >= :date_from';
        $p[':date_from'] = $f['date_from'] . ' 00:00:00';
    }
    if (($f['date_to'] ?? '') !== '') {
        $w[] = 'l.created_at < :date_to';
        $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
    }
    return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::COLUMNS . " " . self::FROM . "
                WHERE $where
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    /** Counts for the stat cards. Same filters (and joins) as the list, so numbers always match. */
public static function stats(array $filters): array
{
    [$where, $p] = self::where($filters);

    $row = self::run(
        "SELECT COUNT(*)                                            AS total,
                COALESCE(SUM(l.buyer_user_id IS NOT NULL), 0)       AS registered,
                COALESCE(SUM(l.buyer_user_id IS NULL), 0)           AS guests,
                COALESCE(SUM(l.status = 'closed'), 0)               AS closed,
                COALESCE(SUM(l.status = 'lost'), 0)                 AS lost
         " . self::FROM . "
         WHERE $where",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    $total  = (int)($row['total'] ?? 0);
    $closed = (int)($row['closed'] ?? 0);

    return [
        'total'      => $total,
        'registered' => (int)($row['registered'] ?? 0),
        'guests'     => (int)($row['guests'] ?? 0),
        'closed'     => $closed,
        'lost'       => (int)($row['lost'] ?? 0),
        'conversion' => $total > 0 ? round($closed / $total * 100, 1) : 0.0,
    ];
}

   /** Lead count per status (pipeline chips). Follows every filter except status itself. */
public static function statusCounts(array $filters = []): array
{
    $filters['status'] = '';
    [$where, $p] = self::where($filters);

    $out = array_fill_keys(self::STATUSES, 0);
    $rows = self::run(
        "SELECT l.status, COUNT(*) c " . self::FROM . " WHERE $where GROUP BY l.status",
        $p
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as $s => $c) {
        $out[$s] = (int)$c;
    }
    return $out;
}

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE l.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Internal staff a lead can be assigned to. */
    public static function staff(): array
    {
        $in = "'" . implode("','", self::STAFF_ROLES) . "'";
        return self::run(
            "SELECT id, full_name FROM users
             WHERE role IN ($in) AND status = 'active' AND deleted_at IS NULL
             ORDER BY full_name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        return self::run("UPDATE leads SET status = :s WHERE id = :id", [':s' => $status, ':id' => $id])->rowCount() > 0;
    }

    /** Guest contact fields are only changed on guest leads (no registered buyer). */
    public static function updateLead(int $id, array $d): bool
    {
        try {
            self::pdo()->prepare(
                "UPDATE leads
                 SET status = ?, assigned_to = ?,
                     guest_name  = IF(buyer_user_id IS NULL, ?, guest_name),
                     guest_phone = IF(buyer_user_id IS NULL, ?, guest_phone),
                     guest_email = IF(buyer_user_id IS NULL, ?, guest_email),
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([
                $d['status'],
                $d['assigned_to'],
                $d['guest_name'],
                $d['guest_phone'] !== '' ? $d['guest_phone'] : null,
                $d['guest_email'] !== '' ? $d['guest_email'] : null,
                $id,
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('LeadAdmin::updateLead failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Permanent. inspections.lead_id is ON DELETE SET NULL, so linked inspections survive. */
    public static function delete(int $id): bool
    {
        try {
            return self::run("DELETE FROM leads WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('LeadAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }
}