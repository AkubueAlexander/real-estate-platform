<?php
/**
 * BuyerNotification
 * In-app notifications for the buyer area: list, counts, mark read, delete.
 * Uses the PDO from BuyerDashboard::db().
 */
class BuyerNotification
{
    public const PER_PAGE = 15;

    // ------------------------------------------------------------------
    // Reads
    // ------------------------------------------------------------------

    /** @return array{rows: array, total: int, page: int, pages: int} */
    public static function search(int $userId, string $tab, int $page): array
    {
        $where = 'user_id = ? AND channel_inapp = 1' . ($tab === 'unread' ? ' AND is_read = 0' : '');
        $pdo   = BuyerDashboard::db();

        $st = $pdo->prepare("SELECT COUNT(*) AS c FROM notifications WHERE $where");
        $st->execute([$userId]);
        $total = (int)($st->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);

        $pages  = max(1, (int)ceil($total / self::PER_PAGE));
        $page   = min(max(1, $page), $pages);
        $offset = ($page - 1) * self::PER_PAGE;
        $limit  = self::PER_PAGE;

        $st = $pdo->prepare(
            "SELECT id, type, title, body, link, is_read, created_at
               FROM notifications
              WHERE $where
              ORDER BY created_at DESC, id DESC
              LIMIT $limit OFFSET $offset"
        );
        $st->execute([$userId]);

        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /** @return array{all: int, unread: int} */
    public static function counts(int $userId): array
    {
        $st = BuyerDashboard::db()->prepare(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) AS unread
               FROM notifications WHERE user_id = ? AND channel_inapp = 1'
        );
        $st->execute([$userId]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['all' => (int)($r['total'] ?? 0), 'unread' => (int)($r['unread'] ?? 0)];
    }

    // ------------------------------------------------------------------
    // Writes (all scoped to the signed-in buyer's own rows)
    // ------------------------------------------------------------------

    public static function markRead(int $userId, int $id): array
    {
        return self::run('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $userId], 'Marked as read.');
    }

    public static function markAllRead(int $userId): array
    {
        return self::run(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND channel_inapp = 1 AND is_read = 0',
            [$userId],
            'All notifications marked as read.'
        );
    }

    public static function delete(int $userId, int $id): array
    {
        return self::run('DELETE FROM notifications WHERE id = ? AND user_id = ?', [$id, $userId], 'Notification deleted.');
    }

    public static function clearRead(int $userId): array
    {
        return self::run(
            'DELETE FROM notifications WHERE user_id = ? AND channel_inapp = 1 AND is_read = 1',
            [$userId],
            'Read notifications cleared.'
        );
    }

    private static function run(string $sql, array $params, string $okMessage): array
    {
        try {
            BuyerDashboard::db()->prepare($sql)->execute($params);
            return ['ok' => true, 'message' => $okMessage];
        } catch (Throwable $e) {
            error_log('BuyerNotification ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Something went wrong. Please try again.'];
        }
    }

    // ------------------------------------------------------------------
    // View helpers
    // ------------------------------------------------------------------

    /** Icon + color class for a notification type. */
    public static function meta(string $type): array
    {
        $map = [
            'inspection_requested'            => ['bi-calendar-plus',       'bx-icon-navy'],
            'inspection_accepted'             => ['bi-calendar-check',      'bx-icon-green'],
            'inspection_completed'            => ['bi-check2-circle',       'bx-icon-green'],
            'inspection_rejected'             => ['bi-calendar-x',          'bx-icon-red'],
            'inspection_cancelled'            => ['bi-calendar-x',          'bx-icon-red'],
            'inspection_rescheduled'          => ['bi-calendar2-week',      'bx-icon-gold'],
            'inspection_reschedule_requested' => ['bi-calendar2-week',      'bx-icon-gold'],
            'new_message'                     => ['bi-chat-dots',           'bx-icon-teal'],
            'new_review'                      => ['bi-star',                'bx-icon-gold'],
            'property_verified'               => ['bi-patch-check',         'bx-icon-green'],
            'agent_verification'              => ['bi-patch-check',         'bx-icon-green'],
            'account_suspended'               => ['bi-exclamation-triangle', 'bx-icon-red'],
        ];
        return $map[$type] ?? ['bi-bell', 'bx-icon-navy'];
    }

    /** "5 minutes ago", "Yesterday", "Aug 4, 2026"... */
    public static function timeAgo(string $datetime): string
    {
        $ts = strtotime($datetime);
        if (!$ts) {
            return '';
        }
        $diff = time() - $ts;
        if ($diff < 60)     return 'Just now';
        if ($diff < 3600)   return (int)floor($diff / 60) . ' min ago';
        if ($diff < 86400)  return (int)floor($diff / 3600) . ' hr ago';
        if ($diff < 172800) return 'Yesterday';
        if ($diff < 604800) return (int)floor($diff / 86400) . ' days ago';
        return date('M j, Y', $ts);
    }

    /** Group label used to split the list: Today / Yesterday / Earlier. */
    public static function group(string $datetime): string
    {
        $d = date('Y-m-d', strtotime($datetime));
        if ($d === date('Y-m-d')) {
            return 'Today';
        }
        if ($d === date('Y-m-d', strtotime('-1 day'))) {
            return 'Yesterday';
        }
        return 'Earlier';
    }

    /**
     * Only http(s) links or plain relative paths are allowed (blocks javascript:, data:, //host).
     * Relative links are resolved with url().
     */
    public static function safeLink(?string $link): ?string
    {
        $link = trim((string)$link);
        if ($link === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $link)) {
            return $link;
        }
        if (strpos($link, '//') === 0 || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $link)) {
            return null;
        }
        return url($link);
    }
}