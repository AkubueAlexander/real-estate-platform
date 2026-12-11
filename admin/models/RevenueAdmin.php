<?php
declare(strict_types=1);

/**
 * Revenue across subscriptions (payments.purpose = 'subscription'),
 * home page ads and listing page ads, read through one unified derived table `r`.
 *
 * Unified status:  paid | pending | failed | refund
 *   subscriptions : successful->paid, pending->pending, failed->failed, refunded->refund
 *   ads           : refund_due->refund, failed->failed, paid_at set->paid, otherwise pending
 */
final class RevenueAdmin
{
    public const SOURCES = [
        'subscription' => 'Subscriptions',
        'home_ads'     => 'Home ads',
        'listing_ads'  => 'Listing ads',
    ];
    public const PLANS = ['regular' => 'Regular', 'standard' => 'Standard'];
    public const STATUSES = ['paid' => 'Paid', 'pending' => 'Pending', 'failed' => 'Failed', 'refund' => 'Refund'];

    private const FROM = <<<'SQL'
FROM (
    SELECT 'subscription' AS source, p.id AS rec_id, p.reference AS ref, p.user_id,
           TRIM(sp.name) AS detail, LOWER(TRIM(sp.name)) AS plan_key,
           p.amount AS amount, p.currency AS currency,
           CASE p.status WHEN 'successful' THEN 'paid' WHEN 'pending' THEN 'pending'
                         WHEN 'failed' THEN 'failed' ELSE 'refund' END AS status,
           p.created_at AS dt
      FROM payments p
      LEFT JOIN (SELECT payment_id, MAX(plan_id) AS plan_id FROM subscriptions
                  WHERE payment_id IS NOT NULL GROUP BY payment_id) s ON s.payment_id = p.id
      LEFT JOIN subscription_plans sp ON sp.id = COALESCE(
                s.plan_id,
                CASE WHEN p.related_type IN ('subscription_plan', 'subscription') THEN p.related_id END,
                CASE WHEN JSON_VALID(p.metadata) THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.plan_id')) AS UNSIGNED) END)
     WHERE p.purpose = 'subscription'
        OR p.related_type IN ('subscription_plan', 'subscription')
        OR s.payment_id IS NOT NULL
    UNION ALL
    SELECT 'home_ads', h.id, h.tx_ref, h.user_id,
           CONCAT('Spot ', UPPER(h.spot)), NULL,
           h.amount, 'NGN',
           CASE WHEN h.status = 'refund_due' THEN 'refund' WHEN h.status = 'failed' THEN 'failed'
                WHEN h.paid_at IS NOT NULL THEN 'paid' ELSE 'pending' END,
           COALESCE(h.paid_at, h.created_at)
      FROM home_page_ads h
    UNION ALL
    SELECT 'listing_ads', l.id, l.tx_ref, l.user_id,
           'Listing page', NULL,
           l.amount, 'NGN',
           CASE WHEN l.status = 'refund_due' THEN 'refund' WHEN l.status = 'failed' THEN 'failed'
                WHEN l.paid_at IS NOT NULL THEN 'paid' ELSE 'pending' END,
           COALESCE(l.paid_at, l.created_at)
      FROM listing_page_ads l
) r
LEFT JOIN users u ON u.id = r.user_id
SQL;

    private const COLUMNS = 'r.source, r.rec_id, r.ref, r.user_id, r.detail, r.plan_key, r.amount, r.currency, r.status, r.dt,
        u.full_name AS user_name, u.email AS user_email';

    /** Revenue = paid and NGN. Other currencies are counted but never summed. */
    private const PAID_NGN = "(r.status = 'paid' AND r.currency = 'NGN')";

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

    /** @return array{0:string,1:array} */
    private static function where(array $f): array
    {
        $w = [];
        $p = [];

        $kw = trim((string)($f['keyword'] ?? ''));
        if ($kw !== '') {
            $w[] = '(r.ref LIKE :k1 OR u.full_name LIKE :k2 OR u.email LIKE :k3)';
            $like = '%' . $kw . '%';
            $p[':k1'] = $like;
            $p[':k2'] = $like;
            $p[':k3'] = $like;
        }
        $source = (string)($f['source'] ?? '');
        if (isset(self::SOURCES[$source])) {
            $w[] = 'r.source = :source';
            $p[':source'] = $source;
        }
        $plan = (string)($f['plan'] ?? '');
        if (isset(self::PLANS[$plan])) {
            $w[] = "r.source = 'subscription' AND r.plan_key = :plan";
            $p[':plan'] = $plan;
        }
        $status = (string)($f['status'] ?? '');
        if (isset(self::STATUSES[$status])) {
            $w[] = 'r.status = :status';
            $p[':status'] = $status;
        }

        if (($f['date_from'] ?? '') !== '') { $w[] = 'r.dt >= :date_from'; $p[':date_from'] = $f['date_from'] . ' 00:00:00'; }
        if (($f['date_to'] ?? '') !== '')   { $w[] = 'r.dt < :date_to';  $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00'; }

        return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':lim'] = $perPage;
        $p[':off'] = max(0, ($page - 1) * $perPage);
        return self::run(
            'SELECT ' . self::COLUMNS . ' ' . self::FROM . " $where ORDER BY r.dt DESC, r.rec_id DESC LIMIT :lim OFFSET :off",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Same filters, no paging (CSV export), capped for safety. */
    public static function adminAll(array $filters, int $cap = 50000): array
    {
        [$where, $p] = self::where($filters);
        $p[':lim'] = $cap;
        return self::run(
            'SELECT ' . self::COLUMNS . ' ' . self::FROM . " $where ORDER BY r.dt DESC, r.rec_id DESC LIMIT :lim",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run('SELECT COUNT(*) ' . self::FROM . " $where", $p)->fetchColumn();
    }

    /**
     * Cards follow every filter EXCEPT status, so each revenue figure keeps its own number
     * while the status chips choose which rows the table lists.
     */
    public static function stats(array $filters): array
    {
        $filters['status'] = '';
        [$where, $p] = self::where($filters);
        $paid = self::PAID_NGN;

        $row = self::run(
            "SELECT
                COUNT(*) AS attempts,
                SUM(CASE WHEN r.status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
                SUM(CASE WHEN $paid THEN 1 ELSE 0 END) AS paid_ngn_count,
                SUM(CASE WHEN r.status = 'paid' AND r.currency <> 'NGN' THEN 1 ELSE 0 END) AS other_currency,
                COALESCE(SUM(CASE WHEN $paid THEN r.amount END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN $paid AND r.source = 'subscription' THEN r.amount END), 0) AS subscription,
                COALESCE(SUM(CASE WHEN $paid AND r.source = 'home_ads' THEN r.amount END), 0) AS home_ads,
                COALESCE(SUM(CASE WHEN $paid AND r.source = 'listing_ads' THEN r.amount END), 0) AS listing_ads,
                COALESCE(SUM(CASE WHEN $paid AND r.source = 'subscription' AND r.plan_key = 'regular' THEN r.amount END), 0) AS regular,
                COALESCE(SUM(CASE WHEN $paid AND r.source = 'subscription' AND r.plan_key = 'standard' THEN r.amount END), 0) AS standard
             " . self::FROM . " $where",
            $p
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $attempts = (int)($row['attempts'] ?? 0);
        $paidCnt  = (int)($row['paid_count'] ?? 0);
        $ngnCnt   = (int)($row['paid_ngn_count'] ?? 0);
        $revenue  = (float)($row['revenue'] ?? 0);

        return [
            'attempts'       => $attempts,
            'paid_count'     => $paidCnt,
            'other_currency' => (int)($row['other_currency'] ?? 0),
            'revenue'        => $revenue,
            'subscription'   => (float)($row['subscription'] ?? 0),
            'home_ads'       => (float)($row['home_ads'] ?? 0),
            'listing_ads'    => (float)($row['listing_ads'] ?? 0),
            'regular'        => (float)($row['regular'] ?? 0),
            'standard'       => (float)($row['standard'] ?? 0),
            'average'        => $ngnCnt > 0 ? round($revenue / $ngnCnt, 2) : 0.0,
            'success_rate'   => $attempts > 0 ? round($paidCnt / $attempts * 100, 1) : 0.0,
        ];
    }

    /** Chip counts follow every filter except status. */
    public static function statusCounts(array $filters = []): array
    {
        $filters['status'] = '';
        [$where, $p] = self::where($filters);
        $rows = self::run('SELECT r.status, COUNT(*) AS c ' . self::FROM . " $where GROUP BY r.status", $p)
            ->fetchAll(PDO::FETCH_KEY_PAIR);

        $out = ['all' => 0];
        foreach (array_keys(self::STATUSES) as $s) {
            $out[$s] = (int)($rows[$s] ?? 0);
            $out['all'] += $out[$s];
        }
        return $out;
    }
}