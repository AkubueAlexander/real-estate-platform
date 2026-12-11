<?php

class Review
{
   
    public static function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            "INSERT INTO reviews
                (agent_user_id, reviewer_user_id, property_id, inspection_id,
                 rating, rating_communication, rating_professionalism,
                 rating_accuracy, rating_response_time, comment, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'visible', NOW())"
        );

        $stmt->execute([
            $data['agent_user_id'],
            $data['reviewer_user_id'],
            $data['property_id'] ?? null,
            $data['inspection_id'] ?? null,
            $data['rating'],
            $data['rating_communication'] ?? $data['rating'],
            $data['rating_professionalism'] ?? $data['rating'],
            $data['rating_accuracy'] ?? $data['rating'],
            $data['rating_response_time'] ?? $data['rating'],
            $data['comment'] ?? null,
        ]);

        return (int)Database::connection()->lastInsertId();
    }

    public static function hasReviewed(int $reviewerId, int $agentUserId, ?int $propertyId): bool
    {
        $sql = "SELECT id FROM reviews WHERE reviewer_user_id = ? AND agent_user_id = ? AND property_id "
             . ($propertyId ? "= ?" : "IS NULL") . " LIMIT 1";
        $stmt = Database::connection()->prepare($sql);
        $params = [$reviewerId, $agentUserId];
        if ($propertyId) {
            $params[] = $propertyId;
        }
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    public static function forProperty(int $propertyId, int $limit = 20): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT r.*, u.full_name AS reviewer_name, u.profile_photo AS reviewer_photo
             FROM reviews r
             JOIN users u ON u.id = r.reviewer_user_id
             WHERE r.property_id = ? AND r.status = 'visible'
             ORDER BY r.created_at DESC
             LIMIT " . (int)$limit
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll();
    }

    public static function forAgent(int $agentUserId, int $limit = 20): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT r.*, u.full_name AS reviewer_name, u.profile_photo AS reviewer_photo
             FROM reviews r
             JOIN users u ON u.id = r.reviewer_user_id
             WHERE r.agent_user_id = ? AND r.status = 'visible'
             ORDER BY r.created_at DESC
             LIMIT " . (int)$limit
        );
        $stmt->execute([$agentUserId]);
        return $stmt->fetchAll();
    }
}