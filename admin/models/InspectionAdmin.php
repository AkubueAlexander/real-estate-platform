<?php
declare(strict_types=1);

class InspectionAdmin
{
    public const STATUSES = ['requested', 'accepted', 'rejected', 'rescheduled', 'completed', 'cancelled'];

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

    private const FROM = "FROM inspections i
        LEFT JOIN users b ON b.id = i.buyer_user_id
        LEFT JOIN users a ON a.id = i.agent_user_id
        LEFT JOIN properties p ON p.id = i.property_id";

    private const COLUMNS = "i.id, i.property_id, i.lead_id, i.buyer_user_id, i.agent_user_id,
                       i.guest_name, i.guest_phone, i.scheduled_date, i.scheduled_time, i.attendee_count,
                       i.status, i.agent_notes, i.created_at, i.updated_at,
                       COALESCE(b.full_name, i.guest_name)  AS visitor_name,
                       COALESCE(i.guest_phone, b.phone)     AS visitor_phone,
                       b.email AS visitor_email,
                       p.title AS property_title,
                       a.full_name AS agent_name";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(COALESCE(b.full_name, i.guest_name) LIKE :k1
                  OR COALESCE(i.guest_phone, b.phone) LIKE :k2
                  OR p.title LIKE :k3
                  OR a.full_name LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'i.status = :status';
            $p[':status'] = $f['status'];
        }
        if (self::validDate($f['from'] ?? '')) {
            $w[] = 'i.scheduled_date >= :dfrom';
            $p[':dfrom'] = $f['from'];
        }
        if (self::validDate($f['to'] ?? '')) {
            $w[] = 'i.scheduled_date <= :dto';
            $p[':dto'] = $f['to'];
        }
        return [implode(' AND ', $w), $p];
    }

    public static function validDate(string $d): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }

    public static function validTime(string $t): bool
    {
        return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::COLUMNS . " " . self::FROM . "
                WHERE $where
                ORDER BY i.scheduled_date DESC, i.scheduled_time DESC, i.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    /** Inspection count per status (pipeline chips). Follows every filter except status itself. */
public static function statusCounts(array $filters = []): array
{
    $filters['status'] = '';
    [$where, $p] = self::where($filters);

    $out = array_fill_keys(self::STATUSES, 0);
    $rows = self::run(
        "SELECT i.status, COUNT(*) c " . self::FROM . " WHERE $where GROUP BY i.status",
        $p
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as $s => $c) {
        $out[$s] = (int)$c;
    }
    return $out;
}

/** Counts for the stat cards. Same filters (and joins) as the list, so numbers always match. */
public static function stats(array $filters): array
{
    [$where, $p] = self::where($filters);

    $row = self::run(
        "SELECT COUNT(*)                                          AS total,
                COALESCE(SUM(i.status = 'requested'), 0)          AS requested,
                COALESCE(SUM(i.status = 'accepted'), 0)           AS accepted,
                COALESCE(SUM(i.status = 'completed'), 0)          AS completed,
                COALESCE(SUM(i.status IN ('rejected','cancelled')), 0) AS declined,
                COALESCE(SUM(i.attendee_count), 0)                AS visitors
         " . self::FROM . "
         WHERE $where",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    $total     = (int)($row['total'] ?? 0);
    $completed = (int)($row['completed'] ?? 0);

    return [
        'total'      => $total,
        'requested'  => (int)($row['requested'] ?? 0),
        'accepted'   => (int)($row['accepted'] ?? 0),
        'completed'  => $completed,
        'declined'   => (int)($row['declined'] ?? 0),
        'visitors'   => (int)($row['visitors'] ?? 0),
        'completion' => $total > 0 ? round($completed / $total * 100, 1) : 0.0,
    ];
}

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE i.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        return self::run("UPDATE inspections SET status = :s WHERE id = :id", [':s' => $status, ':id' => $id])->rowCount() > 0;
    }

    /** Guest name/phone are only changed when there is no registered buyer on the booking. */
    public static function updateInspection(int $id, array $d): bool
    {
        try {
            self::pdo()->prepare(
                "UPDATE inspections
                 SET status = ?, scheduled_date = ?, scheduled_time = ?, attendee_count = ?, agent_notes = ?,
                     guest_name  = IF(buyer_user_id IS NULL, ?, guest_name),
                     guest_phone = IF(buyer_user_id IS NULL, ?, guest_phone),
                     updated_at = NOW()
                 WHERE id = ?"
            )->execute([
                $d['status'],
                $d['scheduled_date'],
                $d['scheduled_time'],
                $d['attendee_count'],
                $d['agent_notes'] !== '' ? $d['agent_notes'] : null,
                $d['guest_name'],
                $d['guest_phone'] !== '' ? $d['guest_phone'] : null,
                $id,
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('InspectionAdmin::updateInspection failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function delete(int $id): bool
    {
        try {
            return self::run("DELETE FROM inspections WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('InspectionAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }
}