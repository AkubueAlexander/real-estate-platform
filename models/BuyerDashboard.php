<?php
/**
 * BuyerDashboard
 * Extra read-only queries + view helpers for dashboard-buyer.php.
 * Favorites / enquiries / inspections still come from Property, Lead and Inspection.
 */
class BuyerDashboard
{
    /**
     * ADJUST THIS ONE LINE to however your core/Database.php hands out its PDO.
     * Everything below only needs a PDO instance.
     */
    public static function db(): PDO
    {
        return Database::connection();
    }

    private static function all(string $sql, array $params = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ------------------------------------------------------------------
    // Data
    // ------------------------------------------------------------------

    /** Messages sent by agents that the buyer hasn't read yet. */
    public static function unreadMessages(int $buyerId): int
    {
        $rows = self::all(
            'SELECT COUNT(*) AS c
               FROM messages m
               JOIN conversations c ON c.id = m.conversation_id
              WHERE c.buyer_user_id = ?
                AND m.sender_user_id <> ?
                AND m.is_read = 0',
            [$buyerId, $buyerId]
        );
        return (int)($rows[0]['c'] ?? 0);
    }

    /** Latest in-app notifications. */
    public static function notifications(int $userId, int $limit = 5): array
    {
        $limit = max(1, $limit);
        return self::all(
            "SELECT id, type, title, body, link, is_read, created_at
               FROM notifications
              WHERE user_id = ? AND channel_inapp = 1
              ORDER BY created_at DESC, id DESC
              LIMIT $limit",
            [$userId]
        );
    }

    public static function unreadNotifications(int $userId): int
    {
        $rows = self::all(
            'SELECT COUNT(*) AS c FROM notifications
              WHERE user_id = ? AND channel_inapp = 1 AND is_read = 0',
            [$userId]
        );
        return (int)($rows[0]['c'] ?? 0);
    }

    /** Recently viewed properties (one row per property, newest first). */
    public static function recentlyViewed(int $userId, int $limit = 6): array
    {
        $limit = max(1, $limit);
        return self::all(
            "SELECT p.id, p.title, p.slug, p.price, p.price_period, p.listing_purpose, p.status,
                    MAX(rv.viewed_at) AS viewed_at
               FROM recently_viewed rv
               JOIN properties p ON p.id = rv.property_id
              WHERE rv.user_id = ?
              GROUP BY p.id, p.title, p.slug, p.price, p.price_period, p.listing_purpose, p.status
              ORDER BY viewed_at DESC
              LIMIT $limit",
            [$userId]
        );
    }

    /** Completed inspections where the buyer hasn't reviewed that agent for that property yet. */
    public static function awaitingReview(int $buyerId, int $limit = 3): array
    {
        $limit = max(1, $limit);
        return self::all(
            "SELECT i.id AS inspection_id, i.property_id, i.agent_user_id,
                    p.title AS property_title, p.slug AS property_slug
               FROM inspections i
               JOIN properties p ON p.id = i.property_id
          LEFT JOIN reviews r
                 ON r.agent_user_id = i.agent_user_id
                AND r.reviewer_user_id = i.buyer_user_id
                AND r.property_id = i.property_id
              WHERE i.buyer_user_id = ?
                AND i.status = 'completed'
                AND r.id IS NULL
              ORDER BY i.scheduled_date DESC
              LIMIT $limit",
            [$buyerId]
        );
    }

    /** Filters an Inspection::forBuyer() result down to upcoming ones, soonest first. */
    public static function upcomingInspections(array $inspections): array
    {
        $today = date('Y-m-d');
        $open  = ['requested', 'accepted', 'rescheduled'];

        $upcoming = array_filter($inspections, static function ($i) use ($today, $open) {
            return in_array($i['status'], $open, true) && (string)$i['scheduled_date'] >= $today;
        });

        usort($upcoming, static function ($a, $b) {
            return strcmp($a['scheduled_date'] . ' ' . $a['scheduled_time'], $b['scheduled_date'] . ' ' . $b['scheduled_time']);
        });

        return $upcoming;
    }

    // ------------------------------------------------------------------
    // View helpers
    // ------------------------------------------------------------------

    /** Bootstrap badge classes for each kind of status. */
    public static function badgeClass(string $type, string $status): string
    {
        $maps = [
            'inspection' => [
                'requested'   => 'warning text-dark',
                'accepted'    => 'success',
                'rescheduled' => 'info text-dark',
                'completed'   => 'primary',
                'rejected'    => 'secondary',
                'cancelled'   => 'secondary',
            ],
            'lead' => [
                'new'                  => 'info text-dark',
                'contacted'            => 'primary',
                'inspection_scheduled' => 'warning text-dark',
                'negotiating'          => 'warning text-dark',
                'closed'               => 'success',
                'lost'                 => 'secondary',
            ],
            'property' => [
                'published' => 'success',
                'verified'  => 'success',
                'reserved'  => 'warning text-dark',
                'sold'      => 'danger',
                'rented'    => 'danger',
                'archived'  => 'secondary',
            ],
        ];

        return $maps[$type][$status] ?? 'secondary';
    }

    public static function statusLabel(string $status): string
    {
        return ucwords(str_replace('_', ' ', $status));
    }

    /** True when a saved property can no longer be taken. */
    public static function isUnavailable(string $status): bool
    {
        return in_array($status, ['sold', 'rented', 'archived', 'rejected'], true);
    }

    /** "₦2,500,000 / year" for rentals, plain amount for sales. */
    public static function priceLabel(array $p): string
    {
        $label = '&#8358;' . number_format((float)($p['price'] ?? 0));

        $suffix = [
            'per_year'  => ' / year',
            'per_month' => ' / month',
            'per_night' => ' / night',
        ][$p['price_period'] ?? 'one_time'] ?? '';

        return $label . $suffix;
    }
}