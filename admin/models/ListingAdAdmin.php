<?php

declare(strict_types=1);

class ListingAdAdmin
{
    public const STATUSES = ['pending', 'queued', 'active', 'failed', 'refund_due'];
    /** Statuses an admin may (re)activate from. 'failed' is excluded: payment never went through. */
    public const ACTIVATABLE = ['pending', 'queued', 'refund_due'];
    public const MIN_DAYS = 1;
    public const MAX_DAYS = 365;

    /** "Running now": started, not ended. A paid queued ad counts once its start time passes. */
    private const LIVE_SQL = "(l.status IN ('active','queued') AND l.starts_at IS NOT NULL AND l.starts_at <= NOW() AND l.ends_at IS NOT NULL AND l.ends_at > NOW())";
    /** Paid and waiting for its start date. */
    private const WAITING_SQL = "(l.status = 'queued' AND l.starts_at > NOW())";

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

    private const FROM = "FROM listing_page_ads l
        JOIN users u ON u.id = l.user_id
        LEFT JOIN properties p ON p.id = l.property_id";

    private const COLUMNS = "l.id, l.user_id, l.property_id, l.amount, l.duration_days, l.status,
                       l.tx_ref, l.flw_transaction_id, l.paid_at, l.starts_at, l.ends_at, l.created_at,
                       u.full_name AS advertiser_name, u.email AS advertiser_email,
                       p.title AS property_title, p.status AS property_status, p.listing_purpose,
                       (" . self::LIVE_SQL . ") AS is_live,
                       (" . self::WAITING_SQL . ") AS is_queued";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(p.title LIKE :k1 OR u.full_name LIKE :k2 OR u.email LIKE :k3 OR l.tx_ref LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
        }
        $status = $f['status'] ?? '';
        if ($status === 'live') {
            $w[] = self::LIVE_SQL;
        } elseif ($status === 'ended') {
            $w[] = "(l.status = 'active' AND (l.ends_at IS NULL OR l.ends_at <= NOW()))";
        } elseif ($status === 'queued') {
            $w[] = self::WAITING_SQL;
        } elseif (in_array($status, self::STATUSES, true)) {
            $w[] = 'l.status = :status';
            $p[':status'] = $status;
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

        $sql = "SELECT " . self::COLUMNS . "
                " . self::FROM . "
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

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE l.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function stats(array $filters): array
    {
        [$where, $p] = self::where($filters);
        $r = self::run(
            "SELECT COALESCE(SUM(CASE WHEN l.paid_at IS NOT NULL THEN l.amount END), 0) AS revenue,
                    COALESCE(SUM" . self::LIVE_SQL . ", 0) AS live,
                    COALESCE(SUM" . self::WAITING_SQL . ", 0) AS queued,
                    COALESCE(SUM(l.status = 'refund_due'), 0) AS refunds,
                    COALESCE(SUM(l.status = 'pending'), 0) AS pending
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);
        return [
            'revenue' => (float)($r['revenue'] ?? 0),
            'live' => (int)($r['live'] ?? 0),
            'queued' => (int)($r['queued'] ?? 0),
            'refunds' => (int)($r['refunds'] ?? 0),
            'pending' => (int)($r['pending'] ?? 0),
        ];
    }

    /** Does this property already have another running or queued ad? Call inside a transaction to lock rows. */
    private static function propertyHasLive(PDO $pdo, int $propertyId, int $exceptId): bool
    {
        $st = $pdo->prepare(
            "SELECT id FROM listing_page_ads
             WHERE property_id = ? AND status IN ('active','queued') AND ends_at > NOW() AND id <> ?
             LIMIT 1 FOR UPDATE"
        );
        $st->execute([$propertyId, $exceptId]);
        return (bool)$st->fetchColumn();
    }

    /**
     * Starts an ad right now ("Go live now" for a queued ad).
     * Admin override: the slot-capacity check is skipped on purpose.
     * Returns 'ok' | 'notfound' | 'state' | 'property_live' | 'failed'.
     */
    public static function activate(int $id): string
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "SELECT property_id, status, (ends_at IS NOT NULL AND ends_at > NOW()) AS live
                 FROM listing_page_ads WHERE id = ? FOR UPDATE"
            );
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $pdo->rollBack();
                return 'notfound';
            }
            // Allowed: pending / queued / refund_due, or an active ad whose run has ended (re-run it).
            $reRun = $row['status'] === 'active' && !(int)$row['live'];
            if (!$reRun && !in_array($row['status'], self::ACTIVATABLE, true)) {
                $pdo->rollBack();
                return 'state';
            }
            if (self::propertyHasLive($pdo, (int)$row['property_id'], $id)) {
                $pdo->rollBack();
                return 'property_live';
            }

            // live_notified_at is set so the "now live" email never fires for an admin-started ad
            $pdo->prepare(
                "UPDATE listing_page_ads
                 SET status = 'active', starts_at = NOW(),
                     ends_at = DATE_ADD(NOW(), INTERVAL duration_days DAY),
                     live_notified_at = COALESCE(live_notified_at, NOW())
                 WHERE id = ?"
            )->execute([$id]);

            $pdo->commit();
            return 'ok';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ListingAdAdmin::activate failed: ' . $e->getMessage());
            return 'failed';
        }
    }

    /** Ends a running ad right now. There is no 'expired' status, so the ad stays 'active' with a past end date. */
    public static function endNow(int $id): bool
    {
        try {
            $st = self::pdo()->prepare(
                "UPDATE listing_page_ads
                    SET status = 'active', ends_at = NOW(), live_notified_at = COALESCE(live_notified_at, NOW())
                  WHERE id = ? AND status IN ('active','queued') AND starts_at <= NOW() AND ends_at > NOW()"
            );
            $st->execute([$id]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('ListingAdAdmin::endNow failed: ' . $e->getMessage());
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

            $lock = $pdo->prepare("SELECT property_id FROM listing_page_ads WHERE id = ? FOR UPDATE");
            $lock->execute([$id]);
            $propertyId = $lock->fetchColumn();
            if ($propertyId === false) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Ad not found.'];
            }

            $willOccupy = in_array($d['status'], ['active', 'queued'], true)
                && $d['ends_at'] !== null && strtotime($d['ends_at']) > time();
            if ($willOccupy && self::propertyHasLive($pdo, (int)$propertyId, $id)) {
                $pdo->rollBack();
                return ['ok' => false, 'field' => 'status', 'message' => 'This listing already has another running or queued ad.'];
            }

            $pdo->prepare(
                "UPDATE listing_page_ads
                 SET status = ?, duration_days = ?, starts_at = ?, ends_at = ?
                 WHERE id = ?"
            )->execute([$d['status'], $d['duration_days'], $d['starts_at'], $d['ends_at'], $id]);

            $pdo->commit();
            return ['ok' => true];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ListingAdAdmin::updateAd failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Nothing was changed.'];
        }
    }

    public static function audit(int $adminId, string $action, int $id, ?array $old, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'listing_ads', 'listing_page_ad', ?, ?, ?, ?)"
            )->execute([
                $adminId,
                $action,
                $id,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('ListingAdAdmin::audit failed: ' . $e->getMessage());
        }
    }
}