<?php
declare(strict_types=1);


class Dashboard
{
    private static function db(): PDO
    {
        return Database::connection();
    }

    private static function scalar(string $sql, array $params = []): float|int
    {
        $st = self::db()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false || $v === null ? 0 : $v + 0;
    }

    private static function rows(string $sql, array $params = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Headline numbers for the KPI cards. */
    public static function kpis(): array
    {
        $monthStart = date('Y-m-01 00:00:00');

        return [
            'users_total' => (int)self::scalar("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL"),
            'users_new_7d' => (int)self::scalar(
                "SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND created_at >= (NOW() - INTERVAL 7 DAY)"
            ),
            'listings_active' => (int)self::scalar(
                "SELECT COUNT(*) FROM properties WHERE status = 'published' AND deleted_at IS NULL"
            ),
            'listings_pending' => (int)self::scalar(
                "SELECT COUNT(*) FROM properties WHERE status = 'pending_review' AND deleted_at IS NULL"
            ),
            'reports_open' => (int)self::scalar(
                "SELECT COUNT(*) FROM property_reports WHERE status IN ('open','reviewing')"
            ),
            'revenue_month' => (float)self::scalar(
                "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'successful' AND created_at >= ?",
                [$monthStart]
            ),
            'revenue_total' => (float)self::scalar(
                "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'successful'"
            ),
            'commissions_pending_count' => (int)self::scalar(
                "SELECT COUNT(*) FROM commissions WHERE status = 'pending'"
            ),
            'commissions_pending_amount' => (float)self::scalar(
                "SELECT COALESCE(SUM(amount),0) FROM commissions WHERE status = 'pending'"
            ),
            'ads_expiring' => self::expiringAdsCount(7),
        ];
    }

    /** Active homepage and listing-page ads that end within the next $days days. */
    public static function expiringAdsCount(int $days = 7): int
    {
        $sql = "SELECT COUNT(*) FROM %s
                WHERE status = 'active' AND ends_at IS NOT NULL
                  AND ends_at BETWEEN NOW() AND (NOW() + INTERVAL %d DAY)";
        $days = max(1, $days);

        return (int)self::scalar(sprintf($sql, 'home_page_ads', $days))
             + (int)self::scalar(sprintf($sql, 'listing_page_ads', $days));
    }

    /**
     * Successful payment totals per month for the last $months months,
     * with empty months filled in as 0.
     *
     * @return array{labels: string[], values: float[]}
     */
    public static function revenueByMonth(int $months = 6): array
    {
        $months = max(1, $months);
        $start = (new DateTimeImmutable('first day of this month'))
            ->modify('-' . ($months - 1) . ' months')
            ->format('Y-m-01 00:00:00');

        $found = [];
        $rows = self::rows(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total
             FROM payments
             WHERE status = 'successful' AND created_at >= ?
             GROUP BY ym",
            [$start]
        );
        foreach ($rows as $r) {
            $found[$r['ym']] = (float)$r['total'];
        }

        $labels = [];
        $values = [];
        $cursor = new DateTimeImmutable($start);
        for ($i = 0; $i < $months; $i++) {
            $key = $cursor->format('Y-m');
            $labels[] = $cursor->format('M Y');
            $values[] = $found[$key] ?? 0.0;
            $cursor = $cursor->modify('+1 month');
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Listing counts per status (excludes soft-deleted).
     *
     * @return array<string,int> status => count
     */
    public static function listingsByStatus(): array
    {
        $out = [];
        $rows = self::rows(
            "SELECT status, COUNT(*) AS c FROM properties WHERE deleted_at IS NULL GROUP BY status"
        );
        foreach ($rows as $r) {
            $out[$r['status']] = (int)$r['c'];
        }
        return $out;
    }

    /** Oldest listings waiting for review first, so nothing sits in the queue. */
    public static function pendingListings(int $limit = 5): array
    {
        $limit = max(1, $limit);
        return self::rows(
            "SELECT p.id, p.title, p.listing_purpose, p.price, p.created_at, u.full_name AS owner_name
             FROM properties p
             LEFT JOIN users u ON u.id = p.owner_user_id
             WHERE p.status = 'pending_review' AND p.deleted_at IS NULL
             ORDER BY p.created_at ASC
             LIMIT {$limit}"
        );
    }

    /** Open or in-progress reports, newest first. */
    public static function openReports(int $limit = 5): array
    {
        $limit = max(1, $limit);
        return self::rows(
            "SELECT r.id, r.property_id, r.reason, r.status, r.created_at, p.title AS property_title
             FROM property_reports r
             LEFT JOIN properties p ON p.id = r.property_id
             WHERE r.status IN ('open','reviewing')
             ORDER BY r.created_at DESC
             LIMIT {$limit}"
        );
    }
}