<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/home-ads-config.php';   // HOME_AD_SPOTS (slot counts)

class HomeAdAdmin
{
    public const SPOTS = ['a', 'b', 'c'];
    public const STATUSES = ['pending', 'queued', 'active', 'expired', 'failed', 'refund_due'];
    /** Statuses an admin may (re)activate from. 'failed' is excluded on purpose: payment never went through. */
    public const ACTIVATABLE = ['pending', 'expired', 'refund_due'];
    public const MIN_DAYS = 1;
    public const MAX_DAYS = 365;
    /** SQL for "running right now" (started, not ended), using the h alias. */
    private const LIVE = "h.status IN ('active','queued') AND h.starts_at IS NOT NULL AND h.starts_at <= NOW() AND h.ends_at > NOW()";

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

    private const FROM = "FROM home_page_ads h
        JOIN users u ON u.id = h.user_id
        LEFT JOIN properties p ON p.id = h.property_id";

    private const COLUMNS = "h.id, h.user_id, h.property_id, h.spot, h.amount, h.duration_days, h.status,
                       h.tx_ref, h.flw_transaction_id, h.paid_at, h.starts_at, h.ends_at, h.created_at,
                       u.full_name AS advertiser_name, u.email AS advertiser_email,
                       p.title AS property_title, p.status AS property_status,
                       (h.status IN ('active','queued') AND h.starts_at IS NOT NULL AND h.starts_at <= NOW() AND h.ends_at > NOW()) AS is_live";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(p.title LIKE :k1 OR u.full_name LIKE :k2 OR u.email LIKE :k3 OR h.tx_ref LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
        }
        if (in_array($f['spot'] ?? '', self::SPOTS, true)) {
            $w[] = 'h.spot = :spot';
            $p[':spot'] = $f['spot'];
        }
        $status = $f['status'] ?? '';
        if ($status === 'live') {
            $w[] = '(' . self::LIVE . ')';
        } elseif (in_array($status, self::STATUSES, true)) {
            $w[] = 'h.status = :status';
            $p[':status'] = $status;
        }
        if (($f['date_from'] ?? '') !== '') { $w[] = 'h.created_at >= :date_from'; $p[':date_from'] = $f['date_from'] . ' 00:00:00'; }
        if (($f['date_to'] ?? '') !== '')   { $w[] = 'h.created_at < :date_to';  $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00'; }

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
                ORDER BY h.created_at DESC, h.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE h.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** The soonest-ending ad currently running on each spot, keyed by spot letter. */
    public static function liveBySpot(): array
    {
        $rows = self::run(
            "SELECT h.id, h.spot, h.ends_at, p.title AS property_title, u.full_name AS advertiser_name
             " . self::FROM . "
             WHERE " . self::LIVE . "
             ORDER BY h.ends_at ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[$r['spot']] ??= $r;
        }
        return $out;
    }

    /** Paid ads still waiting to start, per spot: ['a' => ['n' => 2, 'next_start' => '...']]. */
    public static function queuedBySpot(): array
    {
        $rows = self::run(
            "SELECT h.spot, COUNT(*) AS n, MIN(h.starts_at) AS next_start
             FROM home_page_ads h
             WHERE h.status = 'queued' AND h.starts_at > NOW()
             GROUP BY h.spot"
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[$r['spot']] = $r;
        }
        return $out;
    }

    public static function stats(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COALESCE(SUM(" . self::LIVE . "), 0) AS live,
                    COALESCE(SUM(CASE WHEN h.paid_at IS NOT NULL THEN h.amount END), 0) AS revenue,
                    COALESCE(SUM(h.status = 'pending'), 0) AS pending,
                    COALESCE(SUM(h.status = 'queued' AND h.starts_at > NOW()), 0) AS queued,
                    COALESCE(SUM(h.status = 'refund_due'), 0) AS refunds
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);
        return [
            'live' => (int)($r['live'] ?? 0),
            'revenue' => (float)($r['revenue'] ?? 0),
            'pending' => (int)($r['pending'] ?? 0),
            'queued' => (int)($r['queued'] ?? 0),
            'refunds' => (int)($r['refunds'] ?? 0),
        ];
    }

    /**
     * Would an ad running from $start to $end push this spot over its slot count at any moment?
     * Counts the other active/queued ads that overlap the window (locks those rows).
     */
    private static function overCapacity(PDO $pdo, string $spot, string $start, string $end, int $exceptId): bool
    {
        $st = $pdo->prepare(
            "SELECT starts_at, ends_at FROM home_page_ads
             WHERE spot = ? AND status IN ('active','queued') AND id <> ?
               AND ends_at > ? AND starts_at < ? FOR UPDATE"
        );
        $st->execute([$spot, $exceptId, $start, $end]);

        $lo = strtotime($start);
        $hi = strtotime($end);
        $events = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $events[] = [max($lo, strtotime((string)$r['starts_at'])), 1];
            $events[] = [min($hi, strtotime((string)$r['ends_at'])), -1];
        }
        usort($events, static fn(array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $cur = 0;
        $max = 0;
        foreach ($events as [, $delta]) {
            $cur += $delta;
            $max = max($max, $cur);
        }
        return $max + 1 > (int)(HOME_AD_SPOTS[$spot]['slots'] ?? 1);
    }

    /** Returns 'ok' | 'notfound' | 'state' | 'spot_taken' | 'failed'. */
    public static function activate(int $id): string
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("SELECT spot, status, duration_days FROM home_page_ads WHERE id = ? FOR UPDATE");
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $pdo->rollBack();
                return 'notfound';
            }
            if (!in_array($row['status'], self::ACTIVATABLE, true)) {
                $pdo->rollBack();
                return 'state';
            }

            $win = $pdo->prepare("SELECT NOW() AS s, DATE_ADD(NOW(), INTERVAL ? DAY) AS e");
            $win->execute([(int)$row['duration_days']]);
            $w = $win->fetch(PDO::FETCH_ASSOC);

            if (self::overCapacity($pdo, (string)$row['spot'], (string)$w['s'], (string)$w['e'], $id)) {
                $pdo->rollBack();
                return 'spot_taken';
            }

            $pdo->prepare(
                "UPDATE home_page_ads
                 SET status = 'active', starts_at = ?, ends_at = ?, live_notified_at = NOW()
                 WHERE id = ?"
            )->execute([$w['s'], $w['e'], $id]);

            $pdo->commit();
            return 'ok';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('HomeAdAdmin::activate failed: ' . $e->getMessage());
            return 'failed';
        }
    }

    /** Ends a running ad right now, freeing its slot. Queued ads keep their booked dates. */
    public static function expire(int $id): bool
    {
        try {
            $st = self::pdo()->prepare(
                "UPDATE home_page_ads SET status = 'expired', ends_at = NOW() WHERE id = ? AND status = 'active'"
            );
            $st->execute([$id]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('HomeAdAdmin::expire failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Edits scheduling fields only. Amount, payment refs, advertiser and property are never editable.
     * @return array{ok:bool, field?:string, message?:string}
     */
    public static function updateAd(int $id, array $d): array
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare("SELECT id FROM home_page_ads WHERE id = ? FOR UPDATE");
            $lock->execute([$id]);
            if (!$lock->fetchColumn()) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Ad not found.'];
            }

            if (in_array($d['status'], ['active', 'queued'], true)
                && $d['starts_at'] && $d['ends_at']
                && self::overCapacity($pdo, $d['spot'], $d['starts_at'], $d['ends_at'], $id)) {
                $pdo->rollBack();
                return ['ok' => false, 'field' => 'spot', 'message' => 'That spot has no free slot for the whole period. Check its queue first.'];
            }

            $pdo->prepare(
                "UPDATE home_page_ads
                 SET spot = ?, status = ?, duration_days = ?, starts_at = ?, ends_at = ?
                 WHERE id = ?"
            )->execute([$d['spot'], $d['status'], $d['duration_days'], $d['starts_at'], $d['ends_at'], $id]);

            $pdo->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('HomeAdAdmin::updateAd failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Nothing was changed.'];
        }
    }

    public static function audit(int $adminId, string $action, int $id, ?array $old, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'home_ads', 'home_page_ad', ?, ?, ?, ?)"
            )->execute([
                $adminId,
                $action,
                $id,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('HomeAdAdmin::audit failed: ' . $e->getMessage());
        }
    }
}