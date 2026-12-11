<?php

declare(strict_types=1);

class ReviewAdmin
{
    public const STATUSES = ['visible', 'hidden'];
    public const RATINGS = [5, 4, 3, 2, 1];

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

    private const FROM = "FROM reviews r
        LEFT JOIN users rv ON rv.id = r.reviewer_user_id
        LEFT JOIN users a ON a.id = r.agent_user_id
        LEFT JOIN properties p ON p.id = r.property_id";

    private const COLUMNS = "r.id, r.agent_user_id, r.reviewer_user_id, r.property_id, r.inspection_id,
                       r.rating, r.rating_communication, r.rating_professionalism, r.rating_accuracy, r.rating_response_time,
                       r.comment, r.status, r.created_at,
                       rv.full_name AS reviewer_name, rv.email AS reviewer_email,
                       a.full_name AS agent_name,
                       p.title AS property_title";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(rv.full_name LIKE :k1 OR a.full_name LIKE :k2 OR p.title LIKE :k3 OR r.comment LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            foreach (['k1', 'k2', 'k3', 'k4'] as $k) {
                $p[':' . $k] = $like;
            }
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'r.status = :status';
            $p[':status'] = $f['status'];
        }
        $rating = (int)($f['rating'] ?? 0);
        if (in_array($rating, self::RATINGS, true)) {
            $w[] = 'r.rating = :rating';
            $p[':rating'] = $rating;
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'r.created_at >= :date_from';
            $p[':date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'r.created_at < :date_to';
            $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT " . self::COLUMNS . " " . self::FROM . "
                WHERE $where
                ORDER BY r.created_at DESC, r.id DESC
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

    $row = self::run(
        "SELECT COUNT(*)                                                AS total,
                COALESCE(SUM(r.status = 'visible'), 0)                  AS visible,
                COALESCE(SUM(r.status = 'hidden'), 0)                   AS hidden,
                COALESCE(SUM(r.rating = 5), 0)                          AS five_star,
                COALESCE(SUM(r.rating <= 2), 0)                         AS low_star,
                AVG(CASE WHEN r.status = 'visible' THEN r.rating END)   AS avg_rating
         " . self::FROM . "
         WHERE $where",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'total'      => (int)($row['total'] ?? 0),
        'visible'    => (int)($row['visible'] ?? 0),
        'hidden'     => (int)($row['hidden'] ?? 0),
        'five_star'  => (int)($row['five_star'] ?? 0),
        'low_star'   => (int)($row['low_star'] ?? 0),
        'avg_rating' => $row['avg_rating'] !== null ? round((float)$row['avg_rating'], 1) : null,
    ];
}

    /** Review count per status (chips). Follows every filter except status itself. */
    public static function statusCounts(array $filters = []): array
    {
        $filters['status'] = '';
        [$where, $p] = self::where($filters);

        $out = array_fill_keys(self::STATUSES, 0);
        $rows = self::run(
            "SELECT r.status, COUNT(*) c " . self::FROM . " WHERE $where GROUP BY r.status",
            $p
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($rows as $s => $c) {
            $out[$s] = (int)$c;
        }
        return $out;
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE r.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Re-derives agent_profiles.rating_avg / rating_count from VISIBLE reviews only,
     * so hiding or deleting a review immediately changes the agent's public score.
     */
    private static function recalcAgent(PDO $pdo, int $agentId): void
    {
        $pdo->prepare(
            "UPDATE agent_profiles
             SET rating_avg   = COALESCE((SELECT ROUND(AVG(rating), 2) FROM reviews WHERE agent_user_id = ? AND status = 'visible'), 0),
                 rating_count = (SELECT COUNT(*) FROM reviews WHERE agent_user_id = ? AND status = 'visible')
             WHERE user_id = ?"
        )->execute([$agentId, $agentId, $agentId]);
    }

    public static function setStatus(int $id, int $agentId, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE reviews SET status = ? WHERE id = ?")->execute([$status, $id]);
            self::recalcAgent($pdo, $agentId);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ReviewAdmin::setStatus failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function delete(int $id, int $agentId): bool
    {
        $pdo = self::pdo();
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM reviews WHERE id = ?")->execute([$id]);
            self::recalcAgent($pdo, $agentId);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ReviewAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }
}
