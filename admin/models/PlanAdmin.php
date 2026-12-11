<?php
declare(strict_types=1);

class PlanAdmin
{
    public const CYCLES = ['monthly', 'yearly'];
    public const RATING_VISIBILITY = ['Not rated', 'Private', 'Public'];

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

    /** All plans with live and lifetime subscriber counts. Few rows, so no pagination. */
    public static function adminList(): array
    {
        return self::run(
            "SELECT sp.*,
                    (SELECT COUNT(*) FROM subscriptions s
                      WHERE s.plan_id = sp.id AND s.status = 'active' AND s.ends_at > NOW()) AS active_subs,
                    (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id = sp.id) AS total_subs
             FROM subscription_plans sp
             ORDER BY sp.price ASC, sp.id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT sp.*, (SELECT COUNT(*) FROM subscriptions s WHERE s.plan_id = sp.id) AS total_subs
             FROM subscription_plans sp WHERE sp.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function totals(): array
    {
        $r = self::run(
            "SELECT (SELECT COUNT(*) FROM subscription_plans) AS plans,
                    (SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND ends_at > NOW()) AS active_subs"
        )->fetch(PDO::FETCH_ASSOC);
        return ['plans' => (int)$r['plans'], 'active_subs' => (int)$r['active_subs']];
    }

    public static function nameTaken(string $name, int $exceptId = 0): bool
    {
        return (int)self::run(
            "SELECT COUNT(*) FROM subscription_plans WHERE LOWER(TRIM(name)) = LOWER(:n) AND id <> :id",
            [':n' => $name, ':id' => $exceptId]
        )->fetchColumn() > 0;
    }

    /** @return int|null new plan id, or null on failure */
    public static function create(array $d): ?int
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO subscription_plans
                    (name, active_listings, price, points, photo_upload_limit, billing_cycle, boosts,
                     agent_ratings, submit_text, descriptions, why_upgrade)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute(self::values($d));
            return (int)self::pdo()->lastInsertId();
        } catch (Throwable $e) {
            error_log('PlanAdmin::create failed: ' . $e->getMessage());
            return null;
        }
    }

    public static function update(int $id, array $d): bool
    {
        try {
            self::pdo()->prepare(
                "UPDATE subscription_plans
                 SET name = ?, active_listings = ?, price = ?, points = ?, photo_upload_limit = ?, billing_cycle = ?,
                     boosts = ?, agent_ratings = ?, submit_text = ?, descriptions = ?, why_upgrade = ?
                 WHERE id = ?"
            )->execute([...self::values($d), $id]);
            return true;
        } catch (Throwable $e) {
            error_log('PlanAdmin::update failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Refuses plans that any subscription (even expired) points to: fk_sub_plan has no ON DELETE rule. */
    public static function delete(int $id): bool
    {
        try {
            return self::run(
                "DELETE FROM subscription_plans
                 WHERE id = :id AND NOT EXISTS (SELECT 1 FROM subscriptions WHERE plan_id = :id2)",
                [':id' => $id, ':id2' => $id]
            )->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('PlanAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function values(array $d): array
    {
        return [
            $d['name'], $d['active_listings'], $d['price'], $d['points'], $d['photo_upload_limit'],
            $d['billing_cycle'], $d['boosts'], $d['agent_ratings'], $d['submit_text'],
            $d['descriptions'], $d['why_upgrade'],
        ];
    }
}