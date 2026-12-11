<?php
declare(strict_types=1);

final class PropertyReport
{
    public static function create(int $propertyId, ?int $reportedBy, string $reason, ?string $details): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO property_reports (property_id, reported_by, reason, details) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$propertyId, $reportedBy, $reason, $details]);
        return (int)Database::connection()->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT r.*, p.title AS property_title, p.slug AS property_slug, p.owner_user_id,
                    u.full_name AS reporter_name
             FROM property_reports r
             JOIN properties p ON p.id = r.property_id
             LEFT JOIN users u ON u.id = r.reported_by
             WHERE r.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) { $where[] = 'r.status = ?'; $params[] = $filters['status']; }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT r.*, p.title AS property_title, p.slug AS property_slug, p.owner_user_id,
                       u.full_name AS reporter_name
                FROM property_reports r
                JOIN properties p ON p.id = r.property_id
                LEFT JOIN users u ON u.id = r.reported_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY r.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM property_reports r WHERE " . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function updateStatus(int $id, string $status, ?int $resolvedBy = null): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE property_reports SET status = ?, resolved_by = ?, resolved_at = IF(? IN ('resolved','dismissed'), NOW(), resolved_at) WHERE id = ?"
        );
        $stmt->execute([$status, $resolvedBy, $status, $id]);
    }

    public static function countResolvedAgainstOwner(int $ownerUserId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM property_reports r JOIN properties p ON p.id = r.property_id
             WHERE p.owner_user_id = ? AND r.status = 'resolved'"
        );
        $stmt->execute([$ownerUserId]);
        return (int)$stmt->fetchColumn();
    }
}
