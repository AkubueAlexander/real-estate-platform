<?php
declare(strict_types=1);

class PromotionAdmin
{
    public const TYPES = ['featured', 'homepage_featured', 'top_of_search', 'social_promotion', 'influencer_campaign'];
    public const STATUSES = ['active', 'expired', 'cancelled'];

    /** Promotion types that drive properties.is_featured / featured_until. */
    private const FEATURE_TYPES = ['featured', 'homepage_featured'];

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

    private const FROM = "FROM promotions pr
        JOIN properties p ON p.id = pr.property_id
        LEFT JOIN users u ON u.id = p.owner_user_id
        LEFT JOIN payments pay ON pay.id = pr.payment_id";

    /* effective_status: an 'active' row whose end date has passed is shown as expired,
       so the list is correct even if no cron has flipped the column yet. */
    private const COLUMNS = "pr.id, pr.property_id, pr.promotion_type, pr.starts_at, pr.ends_at,
                       pr.price_paid, pr.payment_id, pr.status, pr.created_at,
                       CASE WHEN pr.status = 'active' AND pr.ends_at < NOW() THEN 'expired' ELSE pr.status END AS effective_status,
                       p.title AS property_title, p.slug AS property_slug,
                       u.full_name AS owner_name, u.email AS owner_email,
                       pay.reference AS payment_reference, pay.status AS payment_status";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(p.title LIKE :k1 OR u.full_name LIKE :k2 OR u.email LIKE :k3 OR pay.reference LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
        }
        if (in_array($f['type'] ?? '', self::TYPES, true)) {
            $w[] = 'pr.promotion_type = :type';
            $p[':type'] = $f['type'];
        }
        switch ($f['status'] ?? '') {
            case 'active':
                $w[] = "pr.status = 'active' AND pr.ends_at >= NOW()";
                break;
            case 'expired':
                $w[] = "(pr.status = 'expired' OR (pr.status = 'active' AND pr.ends_at < NOW()))";
                break;
            case 'cancelled':
                $w[] = "pr.status = 'cancelled'";
                break;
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
                ORDER BY pr.created_at DESC, pr.id DESC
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
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE pr.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function setStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("UPDATE promotions SET status = ? WHERE id = ?");
            $st->execute([$status, $id]);

            $propertyId = (int)self::run("SELECT property_id FROM promotions WHERE id = :id", [':id' => $id])->fetchColumn();
            if ($propertyId > 0) {
                self::syncProperty($propertyId);
            }

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PromotionAdmin::setStatus failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function updatePromotion(int $id, array $d): bool
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "UPDATE promotions
                 SET promotion_type = ?, starts_at = ?, ends_at = ?, price_paid = ?, status = ?
                 WHERE id = ?"
            );
            $st->execute([
                $d['promotion_type'],
                $d['starts_at'],
                $d['ends_at'],
                $d['price_paid'],      // null or numeric string
                $d['status'],
                $id,
            ]);

            $propertyId = (int)self::run("SELECT property_id FROM promotions WHERE id = :id", [':id' => $id])->fetchColumn();
            if ($propertyId > 0) {
                self::syncProperty($propertyId);
            }

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('PromotionAdmin::updatePromotion failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Keeps properties.is_featured / featured_until in step with the property's
     * live featured-type promotions (active and not yet ended).
     * Runs inside the caller's transaction.
     */
    private static function syncProperty(int $propertyId): void
    {
        $in = "'" . implode("','", self::FEATURE_TYPES) . "'";
        $live = "FROM promotions
                 WHERE property_id = ? AND status = 'active' AND ends_at > NOW()
                   AND promotion_type IN ($in)";

        $st = self::pdo()->prepare(
            "UPDATE properties
             SET is_featured = IF(EXISTS (SELECT 1 $live), 1, 0),
                 featured_until = (SELECT MAX(ends_at) $live)
             WHERE id = ?"
        );
        $st->execute([$propertyId, $propertyId, $propertyId]);
    }
}