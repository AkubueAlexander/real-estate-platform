<?php

declare(strict_types=1);

final class Agent
{
    public static function search(array $filters, int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        $where = ["u.role IN ('agent','agency_owner')", "u.status = 'active'", 'u.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['keyword'])) {
            $where[] = '(u.full_name LIKE ? OR ap.company_name LIKE ? OR ap.areas_covered LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['verification_level'])) {
            $where[] = 'ap.verification_level = ?';
            $params[] = $filters['verification_level'];
        }

        // listings_count includes closed properties (published + closed + sold + rented)
        $sql = "SELECT u.id, u.full_name, u.profile_photo, u.phone, u.whatsapp,
                   ap.company_name, ap.areas_covered, ap.verification_level, ap.rating_avg, ap.rating_count, ap.years_experience,
                   (SELECT COUNT(*) FROM properties p
                     WHERE p.owner_user_id = u.id
                       AND p.status IN ('published','closed','sold','rented')
                       AND p.deleted_at IS NULL) AS listings_count
            FROM users u
            LEFT JOIN agent_profiles ap ON ap.user_id = u.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY ap.verification_level = 'trusted' DESC, ap.rating_avg DESC
            LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function searchCount(array $filters): int
    {
        $pdo = Database::connection();
        $where = ["u.role IN ('agent','agency_owner')", "u.status = 'active'", 'u.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['keyword'])) {
            $where[] = '(u.full_name LIKE ? OR ap.company_name LIKE ? OR ap.areas_covered LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($filters['verification_level'])) {
            $where[] = 'ap.verification_level = ?';
            $params[] = $filters['verification_level'];
        }

        $sql = 'SELECT COUNT(*) FROM users u LEFT JOIN agent_profiles ap ON ap.user_id = u.id WHERE ' . implode(' AND ', $where);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function findByIdWithProfile(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT u.*, ap.company_name, ap.office_address, ap.years_experience, ap.areas_covered, ap.specializations,
                ap.bio, ap.social_links, ap.verification_level, ap.verified_at,
                ap.avg_response_minutes, ag.name AS agency_name, ag.slug AS agency_slug,
                (SELECT COALESCE(ROUND(AVG(rating), 2), 0) FROM reviews WHERE agent_user_id = u.id AND status = 'visible') AS rating_avg,
                (SELECT COUNT(*) FROM reviews WHERE agent_user_id = u.id AND status = 'visible') AS rating_count
         FROM users u
         LEFT JOIN agent_profiles ap ON ap.user_id = u.id
         LEFT JOIN agencies ag ON ag.id = ap.agency_id
         WHERE u.id = ? AND u.role IN ('agent','agency_owner') AND u.status = 'active' AND u.deleted_at IS NULL
         LIMIT 1"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ["u.role IN ('agent','agency_owner','agency_manager')", 'u.deleted_at IS NULL'];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = 'u.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['verification_level'])) {
            $where[] = 'ap.verification_level = ?';
            $params[] = $filters['verification_level'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR ap.company_name LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT u.id, u.full_name, u.email, u.phone, u.profile_photo, u.status, u.created_at,
                       ap.company_name, ap.verification_level, ap.rating_avg, ap.rating_count,
                       (SELECT COUNT(*) FROM properties p WHERE p.owner_user_id = u.id AND p.deleted_at IS NULL) AS listings_count
                FROM users u
                LEFT JOIN agent_profiles ap ON ap.user_id = u.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY u.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = 'SELECT COUNT(*) FROM users u LEFT JOIN agent_profiles ap ON ap.user_id = u.id WHERE ' . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function setVerificationLevel(int $userId, string $level): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO agent_profiles (user_id, verification_level, verified_at) VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE verification_level = VALUES(verification_level), verified_at = VALUES(verified_at)'
        );
        $stmt->execute([$userId, $level]);
    }

    public static function reviews(int $agentUserId, int $limit = 10): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT r.*, u.full_name AS reviewer_name, u.profile_photo AS reviewer_photo
             FROM reviews r
             JOIN users u ON u.id = r.reviewer_user_id
             WHERE r.agent_user_id = ? AND r.status = 'visible'
             ORDER BY r.created_at DESC LIMIT ?"
        );
        $stmt->bindValue(1, $agentUserId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
