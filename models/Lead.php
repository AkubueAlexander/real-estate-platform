<?php

declare(strict_types=1);

final class Lead
{
    public static function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO leads (property_id, agent_user_id, buyer_user_id, guest_name, guest_phone, guest_email, message, source, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['property_id'],
            $data['agent_user_id'],
            $data['buyer_user_id'] ?? null,
            $data['guest_name'] ?? null,
            $data['guest_phone'] ?? null,
            $data['guest_email'] ?? null,
            $data['message'] ?? null,
            $data['source'] ?? 'direct',
            'new',
        ]);
        return (int)Database::connection()->lastInsertId();
    }

    public static function forAgent(int $agentUserId, int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, p.title AS property_title, p.slug AS property_slug
             FROM leads l JOIN properties p ON p.id = l.property_id
             WHERE l.agent_user_id = ? ORDER BY l.created_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $agentUserId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function searchForAgent(
        int $agentUserId,
        string $q = '',
        int $page = 1,
        int $perPage = 10
    ): array {
        $where  = ['l.agent_user_id = ?'];
        $params = [$agentUserId];

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.title LIKE ? OR l.guest_name LIKE ? OR l.guest_phone LIKE ? OR l.message LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $whereSql = implode(' AND ', $where);
        $pdo = Database::connection();

        // 1) Total matching rows
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
         FROM leads l JOIN properties p ON p.id = l.property_id
         WHERE $whereSql"
        );
        $stmt->execute($params);
        $total = (int)$stmt->fetchColumn();

        // 2) Clamp the page to a valid range
        $perPage = max(1, $perPage);
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = min(max(1, $page), $pages);
        $offset  = ($page - 1) * $perPage;

        // 3) Fetch just this page (ints are cast, so inlining LIMIT/OFFSET is safe)
        $stmt = $pdo->prepare(
            "SELECT l.*, p.title AS property_title, p.slug AS property_slug
         FROM leads l JOIN properties p ON p.id = l.property_id
         WHERE $whereSql
         ORDER BY l.created_at DESC
         LIMIT " . (int)$perPage . " OFFSET " . (int)$offset
        );
        $stmt->execute($params);

        return [
            'rows'  => $stmt->fetchAll(),
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    public static function forAgencyAgents(array $agentUserIds, int $limit = 100): array
    {
        if (empty($agentUserIds)) return [];
        $placeholders = implode(',', array_fill(0, count($agentUserIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT l.*, p.title AS property_title, p.slug AS property_slug
             FROM leads l JOIN properties p ON p.id = l.property_id
             WHERE l.agent_user_id IN ($placeholders) ORDER BY l.created_at DESC LIMIT $limit"
        );
        $stmt->execute($agentUserIds);
        return $stmt->fetchAll();
    }

    public static function forBuyer(int $buyerUserId, int $limit = 50): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, p.title AS property_title, p.slug AS property_slug
             FROM leads l JOIN properties p ON p.id = l.property_id
             WHERE l.buyer_user_id = ? ORDER BY l.created_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $buyerUserId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function countForAgent(int $agentUserId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM leads WHERE agent_user_id = ?');
        $stmt->execute([$agentUserId]);
        return (int)$stmt->fetchColumn();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT l.*, p.title AS property_title, p.slug AS property_slug
             FROM leads l JOIN properties p ON p.id = l.property_id WHERE l.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = 'l.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(p.title LIKE ? OR l.guest_name LIKE ? OR l.guest_email LIKE ?)';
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
        $sql = "SELECT l.*, p.title AS property_title, p.slug AS property_slug,
                       au.full_name AS agent_name, bu.full_name AS buyer_name
                FROM leads l
                JOIN properties p ON p.id = l.property_id
                LEFT JOIN users au ON au.id = l.agent_user_id
                LEFT JOIN users bu ON bu.id = l.buyer_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY l.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM leads l JOIN properties p ON p.id = l.property_id WHERE " . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function updateStatus(int $id, string $status): void
    {
        $stmt = Database::connection()->prepare('UPDATE leads SET status = ? WHERE id = ?');
        $stmt->execute([$status, $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM leads WHERE id = ?');
        $stmt->execute([$id]);
    }
}
