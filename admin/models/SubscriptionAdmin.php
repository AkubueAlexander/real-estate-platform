<?php

declare(strict_types=1);

class SubscriptionAdmin
{
    /** Stored values. The list filters on the *effective* status (see EFFECTIVE). */
    public const STATUSES = ['active', 'expired', 'cancelled'];

    /**
     * 'active' rows whose end date has passed are really expired, even if nothing has flipped the column yet.
     * This is the same rule PlanAdmin uses when counting active subscribers.
     */
    private const EFFECTIVE = "CASE WHEN s.status = 'active' AND s.ends_at > NOW() THEN 'active'
                                    WHEN s.status = 'cancelled' THEN 'cancelled'
                                    ELSE 'expired' END";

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

    private const FROM = "FROM subscriptions s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
        LEFT JOIN payments pay ON pay.id = s.payment_id";

    private static function columns(): string
    {
        return "s.id, s.user_id, s.plan_id, s.starts_at, s.ends_at, s.status, s.payment_id, s.created_at,
                s.boostable, s.boost_remaining,
                " . self::EFFECTIVE . " AS effective_status,
                (s.ends_at > NOW()) AS is_future,
                u.full_name AS user_name, u.email AS user_email, u.phone AS user_phone,
                sp.name AS plan_name, sp.billing_cycle, sp.price AS plan_price,
                pay.reference AS pay_reference, pay.amount AS pay_amount, pay.status AS pay_status, pay.gateway AS pay_gateway";
    }

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(u.full_name LIKE :k1 OR u.email LIKE :k2 OR u.phone LIKE :k3 OR sp.name LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = self::EFFECTIVE . ' = :status';
            $p[':status'] = $f['status'];
        }
        $plan = (int)($f['plan'] ?? 0);
        if ($plan > 0) {
            $w[] = 's.plan_id = :plan';
            $p[':plan'] = $plan;
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 's.starts_at >= :date_from';
            $p[':date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 's.starts_at < :date_to';
            $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::columns() . " " . self::FROM . "
                WHERE $where
                ORDER BY s.created_at DESC, s.id DESC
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
    $eff = self::EFFECTIVE;

    $row = self::run(
        "SELECT COUNT(*)                                                      AS total,
                COALESCE(SUM(($eff) = 'active'), 0)                           AS active,
                COALESCE(SUM(($eff) = 'expired'), 0)                          AS expired,
                COALESCE(SUM(($eff) = 'cancelled'), 0)                        AS cancelled,
                COALESCE(SUM(LOWER(TRIM(sp.name)) = 'free'), 0)               AS plan_free,
                COALESCE(SUM(LOWER(TRIM(sp.name)) = 'regular'), 0)            AS plan_regular,
                COALESCE(SUM(LOWER(TRIM(sp.name)) = 'standard'), 0)           AS plan_standard
         " . self::FROM . "
         WHERE $where",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    $total  = (int)($row['total'] ?? 0);
    $active = (int)($row['active'] ?? 0);

    return [
        'total'         => $total,
        'active'        => $active,
        'expired'       => (int)($row['expired'] ?? 0),
        'cancelled'     => (int)($row['cancelled'] ?? 0),
        'plan_free'     => (int)($row['plan_free'] ?? 0),
        'plan_regular'  => (int)($row['plan_regular'] ?? 0),
        'plan_standard' => (int)($row['plan_standard'] ?? 0),
        'active_rate'   => $total > 0 ? round($active / $total * 100, 1) : 0.0,
    ];
}

    /** Subscription count per effective status (chips). Follows every filter except status itself. */
public static function statusCounts(array $filters = []): array
{
    $filters['status'] = '';
    [$where, $p] = self::where($filters);

    $out = array_fill_keys(self::STATUSES, 0);
    $rows = self::run(
        "SELECT " . self::EFFECTIVE . " AS st, COUNT(*) c " . self::FROM . " WHERE $where GROUP BY st",
        $p
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as $s => $c) {
        $out[$s] = (int)$c;
    }
    return $out;
}

    public static function plans(): array
    {
        return self::run("SELECT id, TRIM(name) AS name FROM subscription_plans ORDER BY price ASC, id ASC")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::columns() . " " . self::FROM . " WHERE s.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function cancel(int $id): bool
    {
        return self::run("UPDATE subscriptions SET status = 'cancelled' WHERE id = :id", [':id' => $id])->rowCount() > 0;
    }

    /** Only succeeds while the end date is still in the future; otherwise the end date must be extended first. */
    public static function activate(int $id): bool
    {
        return self::run(
            "UPDATE subscriptions SET status = 'active' WHERE id = :id AND ends_at > NOW()",
            [':id' => $id]
        )->rowCount() > 0;
    }

    public static function updateSubscription(int $id, array $d): bool
    {
        try {
            self::pdo()->prepare(
                "UPDATE subscriptions
                 SET plan_id = ?, status = ?, starts_at = ?, ends_at = ?, boost_remaining = ?
                 WHERE id = ?"
            )->execute([$d['plan_id'], $d['status'], $d['starts_at'], $d['ends_at'], $d['boost_remaining'], $id]);
            return true;
        } catch (Throwable $e) {
            error_log('SubscriptionAdmin::updateSubscription failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Permanent. payments.id is only referenced from here, so the payment record is kept. */
    public static function delete(int $id): bool
    {
        try {
            return self::run("DELETE FROM subscriptions WHERE id = :id", [':id' => $id])->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('SubscriptionAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }
}
