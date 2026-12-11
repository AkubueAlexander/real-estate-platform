<?php

declare(strict_types=1);

final class Inspection
{
    public static function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO inspections (property_id, lead_id, buyer_user_id, guest_name, guest_phone, agent_user_id, scheduled_date, scheduled_time, attendee_count)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['property_id'],
            $data['lead_id'] ?? null,
            $data['buyer_user_id'] ?? null,
            $data['guest_name'] ?? null,
            $data['guest_phone'] ?? null,
            $data['agent_user_id'],
            $data['scheduled_date'],
            $data['scheduled_time'],
            $data['attendee_count'] ?? 1,
        ]);
        return (int)Database::connection()->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT i.*, p.title AS property_title, p.slug AS property_slug
             FROM inspections i JOIN properties p ON p.id = i.property_id
             WHERE i.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // Latest 5 inspections for an agent
    public static function forAgent(int $agentUserId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT i.*, p.title AS property_title, p.slug AS property_slug
         FROM inspections i JOIN properties p ON p.id = i.property_id
         WHERE i.agent_user_id = ?
         ORDER BY i.scheduled_date DESC, i.scheduled_time DESC
         LIMIT 5"
        );
        $stmt->execute([$agentUserId]);
        return $stmt->fetchAll();
    }

    // All inspections for an agent
    public static function allForAgent(int $agentUserId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT i.*, p.title AS property_title, p.slug AS property_slug
         FROM inspections i JOIN properties p ON p.id = i.property_id
         WHERE i.agent_user_id = ?
         ORDER BY i.scheduled_date DESC, i.scheduled_time DESC"
        );
        $stmt->execute([$agentUserId]);
        return $stmt->fetchAll();
    }





    public static function forAgents(array $agentUserIds): array
    {
        if (empty($agentUserIds)) return [];
        $placeholders = implode(',', array_fill(0, count($agentUserIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT i.*, p.title AS property_title, p.slug AS property_slug
             FROM inspections i JOIN properties p ON p.id = i.property_id
             WHERE i.agent_user_id IN ($placeholders)
             ORDER BY i.scheduled_date DESC, i.scheduled_time DESC"
        );
        $stmt->execute($agentUserIds);
        return $stmt->fetchAll();
    }

 

public static function searchForAgent(
    int $agentUserId,
    string $q = '',
    string $status = '',
    int $page = 1,
    int $perPage = 10
): array {
    $where  = ['i.agent_user_id = ?'];
    $params = [$agentUserId];

    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $where[] = '(p.title LIKE ? OR i.guest_name LIKE ? OR i.guest_phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }

    if ($status !== '') {
        $where[]  = 'i.status = ?';
        $params[] = $status;
    }

    $whereSql = implode(' AND ', $where);
    $pdo = Database::connection();

    // 1) Total matching rows
    $stmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM inspections i JOIN properties p ON p.id = i.property_id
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
        "SELECT i.*, p.title AS property_title, p.slug AS property_slug
         FROM inspections i JOIN properties p ON p.id = i.property_id
         WHERE $whereSql
         ORDER BY i.scheduled_date DESC, i.scheduled_time DESC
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

    public static function forBuyer(int $buyerUserId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT i.*, p.title AS property_title, p.slug AS property_slug
             FROM inspections i JOIN properties p ON p.id = i.property_id
             WHERE i.buyer_user_id = ?
             ORDER BY i.scheduled_date DESC, i.scheduled_time DESC"
        );
        $stmt->execute([$buyerUserId]);
        return $stmt->fetchAll();
    }

    public static function updateStatus(int $id, string $status, ?string $agentNotes = null): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE inspections SET status = ?, agent_notes = COALESCE(?, agent_notes) WHERE id = ?'
        );
        $stmt->execute([$status, $agentNotes, $id]);
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = 'i.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(p.title LIKE ? OR i.guest_name LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
        }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT i.*, p.title AS property_title, p.slug AS property_slug,
                       au.full_name AS agent_name, bu.full_name AS buyer_name
                FROM inspections i
                JOIN properties p ON p.id = i.property_id
                LEFT JOIN users au ON au.id = i.agent_user_id
                LEFT JOIN users bu ON bu.id = i.buyer_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY i.scheduled_date DESC, i.scheduled_time DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM inspections i JOIN properties p ON p.id = i.property_id WHERE " . implode(' AND ', $where);
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }
}
