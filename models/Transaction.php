<?php
declare(strict_types=1);

final class Transaction
{
    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) { $where[] = 't.status = ?'; $params[] = $filters['status']; }
        if (!empty($filters['type'])) { $where[] = 't.transaction_type = ?'; $params[] = $filters['type']; }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT t.*, p.title AS property_title, p.slug AS property_slug,
                       au.full_name AS agent_name, bu.full_name AS buyer_name
                FROM transactions t
                JOIN properties p ON p.id = t.property_id
                JOIN users au ON au.id = t.agent_user_id
                LEFT JOIN users bu ON bu.id = t.buyer_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM transactions t WHERE " . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM transactions WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function updateStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE transactions SET status = ?, completed_at = IF(? = 'completed', NOW(), completed_at) WHERE id = ?"
        );
        $stmt->execute([$status, $status, $id]);
    }

    public static function totalValue(): float
    {
        $stmt = Database::connection()->query("SELECT COALESCE(SUM(value),0) FROM transactions WHERE status = 'completed'");
        return (float)$stmt->fetchColumn();
    }
}
