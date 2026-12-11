<?php
declare(strict_types=1);

class AgentAdmin
{
    public const LEVELS = ['registered', 'verified', 'trusted'];
    public const STATUSES = ['active', 'suspended', 'deactivated', 'pending'];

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

    private const FROM = "FROM users u
        LEFT JOIN agent_profiles ap ON ap.user_id = u.id
        LEFT JOIN agencies ag ON ag.id = ap.agency_id";

    private const COLUMNS = "u.id, u.full_name, u.email, u.phone, u.role, u.status, u.email_verified,
                       u.is_demo, u.created_at, u.last_login_at, u.deleted_at,
                       COALESCE(ap.verification_level, 'registered') AS verification_level,
                       ap.years_experience, ap.rating_avg, ap.rating_count,
                       COALESCE(ag.name, ap.company_name) AS company";

   private static function where(array $f): array
{
    $w = ["u.role = 'agent'"];
    $p = [];

    $w[] = !empty($f['deleted']) ? 'u.deleted_at IS NOT NULL' : 'u.deleted_at IS NULL';

    if (($f['keyword'] ?? '') !== '') {
        $w[] = '(u.full_name LIKE :k1 OR u.email LIKE :k2 OR u.phone LIKE :k3)';
        $like = '%' . $f['keyword'] . '%';
        $p[':k1'] = $p[':k2'] = $p[':k3'] = $like;
    }
    if (in_array($f['status'] ?? '', self::STATUSES, true)) {
        $w[] = 'u.status = :status';
        $p[':status'] = $f['status'];
    }
    if (in_array($f['level'] ?? '', self::LEVELS, true)) {
        $w[] = "COALESCE(ap.verification_level, 'registered') = :level";
        $p[':level'] = $f['level'];
    }
    if (($f['date_from'] ?? '') !== '') {
        $w[] = 'u.created_at >= :date_from';
        $p[':date_from'] = $f['date_from'] . ' 00:00:00';
    }
    if (($f['date_to'] ?? '') !== '') {
        $w[] = 'u.created_at < :date_to';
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
                ORDER BY u.created_at DESC, u.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    /** Counts for the stat cards. Uses the exact same filters as the list. */
public static function stats(array $filters): array
{
    [$where, $p] = self::where($filters);

    $row = self::run(
        "SELECT
            COUNT(*)                                AS total,
            COALESCE(SUM(t.email_verified = 1), 0)  AS verified,
            COALESCE(SUM(t.email_verified = 0), 0)  AS unverified,
            COALESCE(SUM(t.plan = 'free'), 0)       AS plan_free,
            COALESCE(SUM(t.plan = 'regular'), 0)    AS plan_regular,
            COALESCE(SUM(t.plan = 'standard'), 0)   AS plan_standard,
            COALESCE(SUM(t.plan IS NULL), 0)        AS plan_none
         FROM (
            SELECT u.id, u.email_verified,
                   (SELECT LOWER(TRIM(sp.name))
                      FROM subscriptions s
                      JOIN subscription_plans sp ON sp.id = s.plan_id
                     WHERE s.user_id = u.id
                       AND s.status = 'active'
                       AND s.ends_at > NOW()
                     ORDER BY s.ends_at DESC, s.id DESC
                     LIMIT 1) AS plan
            " . self::FROM . "
             WHERE $where
         ) t",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return array_map('intval', $row + [
        'total' => 0, 'verified' => 0, 'unverified' => 0,
        'plan_free' => 0, 'plan_regular' => 0, 'plan_standard' => 0, 'plan_none' => 0,
    ]);
}

    /** One agent (role = 'agent' only), including trashed ones. */
    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE u.id = :id AND u.role = 'agent' LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Updates the users row and the agent_profiles row together. */
    public static function updateAgent(int $id, array $d): bool
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "UPDATE users
                 SET full_name = ?, email = ?, phone = ?, status = ?, updated_at = NOW()
                 WHERE id = ? AND role = 'agent' AND deleted_at IS NULL"
            );
            $st->execute([
                $d['full_name'],
                $d['email'],
                $d['phone'] !== '' ? $d['phone'] : null,
                $d['status'],
                $id,
            ]);

            $has = $pdo->prepare("SELECT 1 FROM agent_profiles WHERE user_id = ? LIMIT 1");
            $has->execute([$id]);

            if ($has->fetchColumn()) {
                $pdo->prepare("UPDATE agent_profiles SET verification_level = ?, years_experience = ? WHERE user_id = ?")
                    ->execute([$d['verification_level'], $d['years_experience'], $id]);
            } else {
                $pdo->prepare("INSERT INTO agent_profiles (user_id, verification_level, years_experience) VALUES (?, ?, ?)")
                    ->execute([$id, $d['verification_level'], $d['years_experience']]);
            }

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('AgentAdmin::updateAgent failed: ' . $e->getMessage());
            return false;
        }
    }
}