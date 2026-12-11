<?php
declare(strict_types=1);

final class Admin
{
    private static function pctChange(int $current, int $previous): float
    {
        if ($previous <= 0) return $current > 0 ? 100.0 : 0.0;
        return round((($current - $previous) / $previous) * 100, 1);
    }

    private static function countCreatedBetween(string $table, string $start, string $end, string $extraWhere = ''): int
    {
        $pdo = Database::connection();
        $sql = "SELECT COUNT(*) FROM $table WHERE created_at >= ? AND created_at < ?" . ($extraWhere ? " AND $extraWhere" : '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$start, $end]);
        return (int)$stmt->fetchColumn();
    }

    public static function overview(): array
    {
        $pdo = Database::connection();
        $monthStart = date('Y-m-01 00:00:00');
        $nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));
        $prevMonthStart = date('Y-m-01 00:00:00', strtotime('-1 month'));

        $totalProperties = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE deleted_at IS NULL")->fetchColumn();
        $activeAgents = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'agent' AND status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE deleted_at IS NULL")->fetchColumn();
        $totalEnquiries = (int)$pdo->query("SELECT COUNT(*) FROM leads")->fetchColumn();

        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='successful' AND created_at >= ? AND created_at < ?");
        $stmt->execute([$monthStart, $nextMonthStart]);
        $salesThisMonth = (float)$stmt->fetchColumn();

        $stmt->execute([$prevMonthStart, $monthStart]);
        $salesLastMonth = (float)$stmt->fetchColumn();

        $propertiesThisMonth = self::countCreatedBetween('properties', $monthStart, $nextMonthStart, 'deleted_at IS NULL');
        $propertiesLastMonth = self::countCreatedBetween('properties', $prevMonthStart, $monthStart, 'deleted_at IS NULL');
        $agentsThisMonth = self::countCreatedBetween('users', $monthStart, $nextMonthStart, "role='agent' AND deleted_at IS NULL");
        $agentsLastMonth = self::countCreatedBetween('users', $prevMonthStart, $monthStart, "role='agent' AND deleted_at IS NULL");
        $usersThisMonth = self::countCreatedBetween('users', $monthStart, $nextMonthStart, 'deleted_at IS NULL');
        $usersLastMonth = self::countCreatedBetween('users', $prevMonthStart, $monthStart, 'deleted_at IS NULL');
        $enquiriesThisMonth = self::countCreatedBetween('leads', $monthStart, $nextMonthStart);
        $enquiriesLastMonth = self::countCreatedBetween('leads', $prevMonthStart, $monthStart);

        return [
            'total_properties' => $totalProperties,
            'total_properties_change' => self::pctChange($propertiesThisMonth, $propertiesLastMonth),
            'active_agents' => $activeAgents,
            'active_agents_change' => self::pctChange($agentsThisMonth, $agentsLastMonth),
            'total_users' => $totalUsers,
            'total_users_change' => self::pctChange($usersThisMonth, $usersLastMonth),
            'total_enquiries' => $totalEnquiries,
            'total_enquiries_change' => self::pctChange($enquiriesThisMonth, $enquiriesLastMonth),
            'sales_this_month' => $salesThisMonth,
            'sales_change' => self::pctChange((int)round($salesThisMonth), (int)round($salesLastMonth)),
        ];
    }

    public static function propertiesByStatus(): array
    {
        $pdo = Database::connection();
        $rows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM properties WHERE deleted_at IS NULL GROUP BY status")->fetchAll();
        $total = 0;
        foreach ($rows as $r) $total += (int)$r['cnt'];

        $colors = [
            'published' => '#12805C', 'verified' => '#1e88e5', 'pending_review' => '#42a5f5',
            'draft' => '#f5b942', 'reserved' => '#8e24aa', 'sold' => '#0e1b2c',
            'rented' => '#00897b', 'rejected' => '#e53935', 'archived' => '#6b7785',
        ];
        $labels = [
            'published' => 'Published', 'verified' => 'Verified', 'pending_review' => 'Pending',
            'draft' => 'Draft', 'reserved' => 'Reserved', 'sold' => 'Sold',
            'rented' => 'Rented', 'rejected' => 'Rejected', 'archived' => 'Archived',
        ];

        $result = [];
        foreach ($rows as $r) {
            $status = $r['status'];
            $cnt = (int)$r['cnt'];
            $result[] = [
                'status' => $status,
                'label' => $labels[$status] ?? ucfirst($status),
                'count' => $cnt,
                'pct' => $total > 0 ? round(($cnt / $total) * 100, 1) : 0,
                'color' => $colors[$status] ?? '#adb5bd',
            ];
        }
        usort($result, fn($a, $b) => $b['count'] <=> $a['count']);
        return ['total' => $total, 'items' => $result];
    }

    public static function recentActivities(int $limit = 6): array
    {
        $pdo = Database::connection();
        $items = [];

        $stmt = $pdo->query(
            "SELECT p.title, u.full_name, p.created_at
             FROM properties p JOIN users u ON u.id = p.owner_user_id
             WHERE p.deleted_at IS NULL
             ORDER BY p.created_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'icon' => 'bi-house-add', 'color' => 'success',
                'text' => "New property \"{$r['title']}\" added by " . $r['full_name'],
                'time' => $r['created_at'],
            ];
        }

        $stmt = $pdo->query(
            "SELECT full_name, created_at FROM users WHERE role = 'agent' AND deleted_at IS NULL
             ORDER BY created_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'icon' => 'bi-person-plus', 'color' => 'primary',
                'text' => "New agent " . $r['full_name'] . ' registered as an agent',
                'time' => $r['created_at'],
            ];
        }

        $stmt = $pdo->query(
            "SELECT l.created_at, p.title, a.name AS area_name, s.name AS state_name
             FROM leads l JOIN properties p ON p.id = l.property_id
             LEFT JOIN areas a ON a.id = p.area_id
             LEFT JOIN states s ON s.id = p.state_id
             WHERE p.deleted_at IS NULL
             ORDER BY l.created_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $loc = $r['area_name'] ?: $r['state_name'];
            $items[] = [
                'icon' => 'bi-chat-dots', 'color' => 'success',
                'text' => "Enquiry received for \"{$r['title']}\"" . ($loc ? " in {$loc}" : ''),
                'time' => $r['created_at'],
            ];
        }

        $stmt = $pdo->query(
            "SELECT title, verified_at FROM properties WHERE verified_at IS NOT NULL AND deleted_at IS NULL
             ORDER BY verified_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'icon' => 'bi-check-circle', 'color' => 'success',
                'text' => "Property \"{$r['title']}\" approved",
                'time' => $r['verified_at'],
            ];
        }

        $stmt = $pdo->query(
            "SELECT pay.amount, pay.created_at, u.full_name FROM payments pay
             JOIN users u ON u.id = pay.user_id
             WHERE pay.status = 'successful' ORDER BY pay.created_at DESC LIMIT 5"
        );
        foreach ($stmt->fetchAll() as $r) {
            $items[] = [
                'icon' => 'bi-wallet2', 'color' => 'success',
                'text' => 'Payment of ' . money((float)$r['amount']) . ' received from ' . $r['full_name'],
                'time' => $r['created_at'],
            ];
        }

        usort($items, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
        return array_slice($items, 0, $limit);
    }

    public static function recentProperties(int $page = 1, int $perPage = 5): array
    {
        $pdo = Database::connection();
        $total = (int)$pdo->query("SELECT COUNT(*) FROM properties WHERE deleted_at IS NULL")->fetchColumn();
        $offset = max(0, ($page - 1) * $perPage);

        $stmt = $pdo->prepare(
            "SELECT p.id, p.title, p.listing_purpose, p.price, p.price_period, p.status, p.created_at,
                    s.name AS state_name, a.name AS area_name, u.full_name AS owner_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN states s ON s.id = p.state_id
             LEFT JOIN areas a ON a.id = p.area_id
             JOIN users u ON u.id = p.owner_user_id
             WHERE p.deleted_at IS NULL
             ORDER BY p.created_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['total' => $total, 'items' => $stmt->fetchAll()];
    }

    public static function salesSeries(int $days = 31): array
    {
        $pdo = Database::connection();
        $start = date('Y-m-d 00:00:00', strtotime("-" . ($days - 1) . " days"));

        $props = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) c FROM properties WHERE deleted_at IS NULL AND created_at >= ? GROUP BY DATE(created_at)");
        $props->execute([$start]);
        $propMap = array_column($props->fetchAll(), 'c', 'd');

        $enq = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) c FROM leads WHERE created_at >= ? GROUP BY DATE(created_at)");
        $enq->execute([$start]);
        $enqMap = array_column($enq->fetchAll(), 'c', 'd');

        $sales = $pdo->prepare("SELECT DATE(created_at) d, COALESCE(SUM(amount),0) c FROM payments WHERE status='successful' AND created_at >= ? GROUP BY DATE(created_at)");
        $sales->execute([$start]);
        $salesMap = array_column($sales->fetchAll(), 'c', 'd');

        $labels = $properties = $enquiries = $salesArr = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime($start . " +{$i} days"));
            $labels[] = date('M j', strtotime($d));
            $properties[] = (int)($propMap[$d] ?? 0);
            $enquiries[] = (int)($enqMap[$d] ?? 0);
            $salesArr[] = (float)($salesMap[$d] ?? 0);
        }

        return compact('labels', 'properties', 'enquiries', 'salesArr');
    }

    public static function salesSummaryThisMonth(): array
    {
        $pdo = Database::connection();
        $monthStart = date('Y-m-01 00:00:00');
        $nextMonthStart = date('Y-m-01 00:00:00', strtotime('+1 month'));

        $sold = $pdo->prepare("SELECT COUNT(*) FROM properties WHERE status IN ('sold','rented') AND deleted_at IS NULL AND updated_at >= ? AND updated_at < ?");
        $sold->execute([$monthStart, $nextMonthStart]);

        $closed = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE status = 'closed' AND updated_at >= ? AND updated_at < ?");
        $closed->execute([$monthStart, $nextMonthStart]);

        $avg = $pdo->prepare("SELECT COALESCE(AVG(amount),0) FROM payments WHERE status='successful' AND created_at >= ? AND created_at < ?");
        $avg->execute([$monthStart, $nextMonthStart]);

        return [
            'sold' => (int)$sold->fetchColumn(),
            'closed' => (int)$closed->fetchColumn(),
            'avg_deal_value' => (float)$avg->fetchColumn(),
        ];
    }

    public static function unreadNotificationCount(int $userId): int
    {
        return Notification::unreadCount($userId);
    }
}
