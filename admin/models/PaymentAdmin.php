<?php
declare(strict_types=1);

class PaymentAdmin
{
    public const STATUSES = ['successful', 'pending', 'failed', 'refunded'];
    public const PURPOSES = ['subscription', 'listing_fee', 'featured_promotion', 'verification_fee', 'campaign_funding', 'other'];
    public const GATEWAYS = ['paystack', 'flutterwave', 'manual', 'wallet'];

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

    private const FROM = "FROM payments p LEFT JOIN users u ON u.id = p.user_id";

    private const COLUMNS = "p.id, p.user_id, p.reference, p.purpose, p.related_type, p.related_id, p.amount, p.currency,
                       p.gateway, p.gateway_reference, p.status, p.metadata, p.verified_at, p.created_at,
                       u.full_name AS user_name, u.email AS user_email, u.phone AS user_phone";

    private static function validDate(string $d): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(p.reference LIKE :k1 OR p.gateway_reference LIKE :k2 OR u.full_name LIKE :k3 OR u.email LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'p.status = :status';
            $p[':status'] = $f['status'];
        }
        if (in_array($f['purpose'] ?? '', self::PURPOSES, true)) {
            $w[] = 'p.purpose = :purpose';
            $p[':purpose'] = $f['purpose'];
        }
        if (in_array($f['gateway'] ?? '', self::GATEWAYS, true)) {
            $w[] = 'p.gateway = :gateway';
            $p[':gateway'] = $f['gateway'];
        }
        if (self::validDate($f['from'] ?? '')) {
            $w[] = 'DATE(p.created_at) >= :dfrom';
            $p[':dfrom'] = $f['from'];
        }
        if (self::validDate($f['to'] ?? '')) {
            $w[] = 'DATE(p.created_at) <= :dto';
            $p[':dto'] = $f['to'];
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        return self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT :limit OFFSET :offset",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Same filters, no paging, capped. Used by the CSV export. */
    public static function exportRows(array $filters, int $cap = 10000): array
    {
        [$where, $p] = self::where($filters);
        $p[':cap'] = $cap;
        return self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT :cap",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

   /**
 * Count and NGN-only amount per status. Follows every filter except status itself,
 * so each card shows what you'd get by clicking it. Other currencies are counted, not summed.
 */
public static function statusStats(array $filters = []): array
{
    $filters['status'] = '';
    [$where, $p] = self::where($filters);

    $out = [];
    foreach (self::STATUSES as $s) {
        $out[$s] = ['count' => 0, 'amount' => 0.0, 'ngn_count' => 0];
    }

    $rows = self::run(
        "SELECT p.status,
                COUNT(*) AS c,
                COALESCE(SUM(CASE WHEN p.currency = 'NGN' THEN p.amount ELSE 0 END), 0) AS a,
                COALESCE(SUM(p.currency = 'NGN'), 0) AS n
         " . self::FROM . "
         WHERE $where
         GROUP BY p.status",
        $p
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        if (!isset($out[$r['status']])) {
            continue;
        }
        $out[$r['status']] = [
            'count'     => (int)$r['c'],
            'amount'    => (float)$r['a'],
            'ngn_count' => (int)$r['n'],
        ];
    }
    return $out;
}

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE p.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}