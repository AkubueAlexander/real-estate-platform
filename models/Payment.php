<?php
declare(strict_types=1);

final class Payment
{
    public static function create(int $userId, string $purpose, float $amount, string $gateway, ?string $relatedType = null, ?int $relatedId = null, array $metadata = []): array
    {
        $reference = 'EX-' . strtoupper(bin2hex(random_bytes(8)));
        $stmt = Database::connection()->prepare(
            'INSERT INTO payments (user_id, reference, purpose, related_type, related_id, amount, currency, gateway, status, metadata)
             VALUES (?, ?, ?, ?, ?, ?, "NGN", ?, "pending", ?)'
        );
        $stmt->execute([$userId, $reference, $purpose, $relatedType, $relatedId, $amount, $gateway, json_encode($metadata)]);
        $id = (int)Database::connection()->lastInsertId();
        return self::find($id);
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payments WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function findByReference(string $reference): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payments WHERE reference = ? LIMIT 1');
        $stmt->execute([$reference]);
        return $stmt->fetch() ?: null;
    }

    public static function markSuccessful(int $paymentId, string $gatewayReference, array $metadata = []): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE payments SET status = "successful", gateway_reference = ?, verified_at = NOW(),
                metadata = JSON_MERGE_PATCH(COALESCE(metadata, "{}"), ?)
             WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([$gatewayReference, json_encode($metadata), $paymentId]);
    }

    public static function markFailed(int $paymentId, array $metadata = []): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE payments SET status = "failed",
                metadata = JSON_MERGE_PATCH(COALESCE(metadata, "{}"), ?)
             WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([json_encode($metadata), $paymentId]);
    }

    public static function recentForUser(int $userId, int $limit = 10): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM payments WHERE user_id = ? ORDER BY created_at DESC LIMIT ?');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) { $where[] = 'py.status = ?'; $params[] = $filters['status']; }
        if (!empty($filters['purpose'])) { $where[] = 'py.purpose = ?'; $params[] = $filters['purpose']; }
        if (!empty($filters['keyword'])) {
            $where[] = '(py.reference LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT py.*, u.full_name AS user_name, u.email AS user_email
                FROM payments py JOIN users u ON u.id = py.user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY py.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM payments py JOIN users u ON u.id = py.user_id WHERE " . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
}
