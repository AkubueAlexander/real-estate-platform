<?php

declare(strict_types=1);

class NotificationAdmin
{
    public const AUDIENCES = ['user', 'role', 'all'];
    public const ROLES = [
        'super_admin',
        'admin',
        'operations_manager',
        'verification_officer',
        'finance_officer',
        'support_staff',
        'agency_owner',
        'agency_manager',
        'agent',
        'developer',
        'influencer',
        'buyer',
    ];
    public const READ_FILTERS = ['unread', 'read'];
    public const CHANNELS = [
        'inapp' => ['col' => 'channel_inapp', 'label' => 'In-app', 'icon' => 'bi-bell'],
        'email' => ['col' => 'channel_email', 'label' => 'Email', 'icon' => 'bi-envelope'],
        'sms' => ['col' => 'channel_sms', 'label' => 'SMS', 'icon' => 'bi-phone'],
        'whatsapp' => ['col' => 'channel_whatsapp', 'label' => 'WhatsApp', 'icon' => 'bi-whatsapp'],
    ];
    public const ANNOUNCEMENT_TYPE = 'admin_announcement';
    public const MAX_RECIPIENTS = 20000;
    public const TITLE_MAX = 150;
    public const BODY_MAX = 255;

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

    private const FROM = "FROM notifications n JOIN users u ON u.id = n.user_id";

    private const COLUMNS = "n.id, n.user_id, n.type, n.title, n.body, n.link, n.is_read,
                       n.channel_inapp, n.channel_email, n.channel_sms, n.channel_whatsapp, n.created_at,
                       u.full_name, u.email, u.role";

    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(n.title LIKE :k1 OR n.body LIKE :k2 OR u.full_name LIKE :k3 OR u.email LIKE :k4)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $like;
        }
        if (($f['type'] ?? '') !== '') {
            $w[] = 'n.type = :type';
            $p[':type'] = $f['type'];
        }
        if (($f['read'] ?? '') === 'unread') {
            $w[] = 'n.is_read = 0';
        } elseif (($f['read'] ?? '') === 'read') {
            $w[] = 'n.is_read = 1';
        }
        if (isset(self::CHANNELS[$f['channel'] ?? ''])) {
            $w[] = 'n.' . self::CHANNELS[$f['channel']]['col'] . ' = 1'; // column comes from the whitelist above
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'n.created_at >= :date_from';
            $p[':date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'n.created_at < :date_to';
            $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
        }

        return [implode(' AND ', $w), $p];
    }

    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        return self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . "
             WHERE $where
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT :limit OFFSET :offset",
            $p
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $row = self::run(
            "SELECT " . self::COLUMNS . " " . self::FROM . " WHERE n.id = :id LIMIT 1",
            [':id' => $id]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Distinct notification types currently in the table, for the filter dropdown. */
    public static function types(): array
    {
        return self::run("SELECT DISTINCT type FROM notifications ORDER BY type")->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function stats(array $filters = []): array
    {
        [$where, $p] = self::where($filters);
        $p[':ann'] = self::ANNOUNCEMENT_TYPE;
        $r = self::run(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(n.is_read = 0), 0) AS unread,
                    COALESCE(SUM(n.type = :ann), 0) AS announcements,
                    COALESCE(SUM(n.created_at >= (NOW() - INTERVAL 7 DAY)), 0) AS week
             " . self::FROM . " WHERE $where",
            $p
        )->fetch(PDO::FETCH_ASSOC);
        $total = (int)($r['total'] ?? 0);
        $unread = (int)($r['unread'] ?? 0);
        return [
            'unread' => $unread,
            'read_rate' => $total > 0 ? round(($total - $unread) / $total * 100, 1) : 0.0,
            'announcements' => (int)($r['announcements'] ?? 0),
            'week' => (int)($r['week'] ?? 0),
        ];
    }

    public static function findUserByEmail(string $email): ?array
    {
        $r = self::run(
            "SELECT id, full_name, email, status FROM users WHERE email = :e AND deleted_at IS NULL LIMIT 1",
            [':e' => $email]
        )->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** @return array{0:string,1:array} SQL condition on alias u, and positional params. */
    private static function recipients(string $audience, string $role, int $userId): array
    {
        return match ($audience) {
            'user' => ['u.id = ? AND u.deleted_at IS NULL', [$userId]],
            'role' => ["u.role = ? AND u.status = 'active' AND u.deleted_at IS NULL", [$role]],
            default => ["u.status = 'active' AND u.deleted_at IS NULL", []],
        };
    }

    public static function recipientCount(string $audience, string $role, int $userId): int
    {
        [$cond, $params] = self::recipients($audience, $role, $userId);
        $st = self::pdo()->prepare("SELECT COUNT(*) FROM users u WHERE $cond");
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    /**
     * Sends an in-app announcement to the audience with one INSERT ... SELECT.
     * @return array{ok:bool, count?:int, message?:string}
     */
    public static function send(string $audience, string $role, int $userId, string $title, string $body, ?string $link): array
    {
        try {
            $count = self::recipientCount($audience, $role, $userId);
            if ($count === 0) {
                return ['ok' => false, 'message' => 'No recipients match that audience.'];
            }
            if ($count > self::MAX_RECIPIENTS) {
                return ['ok' => false, 'message' => 'That audience is too large (' . number_format($count) . '). Narrow it to a role.'];
            }

            [$cond, $params] = self::recipients($audience, $role, $userId);
            $st = self::pdo()->prepare(
                "INSERT INTO notifications (user_id, type, title, body, link, is_read, channel_inapp, channel_email, channel_sms, channel_whatsapp)
                 SELECT u.id, ?, ?, ?, ?, 0, 1, 0, 0, 0 FROM users u WHERE $cond"
            );
            $st->execute(array_merge([self::ANNOUNCEMENT_TYPE, $title, $body !== '' ? $body : null, $link], $params));

            return ['ok' => true, 'count' => $st->rowCount()];
        } catch (Throwable $e) {
            error_log('NotificationAdmin::send failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Nothing was sent.'];
        }
    }

    public static function delete(int $id): bool
    {
        try {
            $st = self::pdo()->prepare("DELETE FROM notifications WHERE id = ?");
            $st->execute([$id]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('NotificationAdmin::delete failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function audit(int $adminId, string $action, ?int $recordId, ?array $old, ?array $new): void
    {
        try {
            self::pdo()->prepare(
                "INSERT INTO audit_logs (user_id, action, module, record_type, record_id, ip_address, old_value, new_value)
                 VALUES (?, ?, 'notifications', 'notification', ?, ?, ?, ?)"
            )->execute([
                $adminId,
                $action,
                $recordId,
                substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
                $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
                $new !== null ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (Throwable $e) {
            error_log('NotificationAdmin::audit failed: ' . $e->getMessage());
        }
    }
}
