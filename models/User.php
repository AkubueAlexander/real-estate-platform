<?php
declare(strict_types=1);

final class User
{
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['role'])) { $where[] = 'role = ?'; $params[] = $filters['role']; }
        if (!empty($filters['status'])) { $where[] = 'status = ?'; $params[] = $filters['status']; }
        if (!empty($filters['keyword'])) {
            $where[] = '(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if (empty($filters['include_deleted'])) { $where[] = 'deleted_at IS NULL'; }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = 'SELECT * FROM users WHERE ' . implode(' AND ', $where) . '
                ORDER BY created_at DESC
                LIMIT ' . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = 'SELECT COUNT(*) FROM users WHERE ' . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function setStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare('UPDATE users SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
    }

    public static function softDelete(int $id): void
    {
        $stmt = Database::connection()->prepare('UPDATE users SET deleted_at = NOW(), status = "deactivated" WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function restore(int $id): void
    {
        $stmt = Database::connection()->prepare('UPDATE users SET deleted_at = NULL, status = "active" WHERE id = ?');
        $stmt->execute([$id]);
    }
}
