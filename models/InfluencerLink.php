<?php
declare(strict_types=1);

final class InfluencerLink
{
    public static function forInfluencer(int $influencerId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT il.*, p.title AS property_title, p.slug AS property_slug,
                    (SELECT COUNT(*) FROM influencer_link_events e WHERE e.influencer_link_id = il.id AND e.event_type = 'click') AS clicks,
                    (SELECT COUNT(*) FROM influencer_link_events e WHERE e.influencer_link_id = il.id AND e.event_type = 'enquiry') AS enquiries
             FROM influencer_links il
             LEFT JOIN properties p ON p.id = il.property_id
             WHERE il.influencer_id = ?
             ORDER BY il.created_at DESC"
        );
        $stmt->execute([$influencerId]);
        return $stmt->fetchAll();
    }

    public static function create(int $influencerId, ?int $propertyId, string $targetUrl): int
    {
        $refCode = bin2hex(random_bytes(6));
        $stmt = Database::connection()->prepare(
            'INSERT INTO influencer_links (influencer_id, property_id, ref_code, target_url) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$influencerId, $propertyId, $refCode, $targetUrl]);
        return (int)Database::connection()->lastInsertId();
    }
}
