<?php

declare(strict_types=1);

final class Property
{
    public static function featured(int $limit = 8): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT p.*, pt.name AS type_name, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE p.status = 'published' AND p.deleted_at IS NULL
             ORDER BY p.is_featured DESC, p.is_boosted DESC, p.published_at DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    private static function buildSearchWhere(array $filters): array
    {
        $where = ["p.status = 'published'", 'p.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['purpose'])) {
            $where[] = 'p.listing_purpose = ?';
            $params[] = $filters['purpose'];
        }
        if (!empty($filters['state_id'])) {
            $where[] = 'p.state_id = ?';
            $params[] = $filters['state_id'];
        }
        if (!empty($filters['lga_id'])) {
            $where[] = 'p.lga_id = ?';
            $params[] = $filters['lga_id'];
        }
        if (!empty($filters['property_type_id'])) {
            $where[] = 'p.property_type_id = ?';
            $params[] = $filters['property_type_id'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'pt.slug = ?';
            $params[] = $filters['type'];
        }
        if (!empty($filters['min_price'])) {
            $where[] = 'p.price >= ?';
            $params[] = $filters['min_price'];
        }
        if (!empty($filters['max_price'])) {
            $where[] = 'p.price <= ?';
            $params[] = $filters['max_price'];
        }
        if (!empty($filters['bedrooms'])) {
            $where[] = 'p.bedrooms >= ?';
            $params[] = $filters['bedrooms'];
        }
        if (!empty($filters['bathrooms'])) {
            $where[] = 'p.bathrooms >= ?';
            $params[] = $filters['bathrooms'];
        }
        if (!empty($filters['owner_user_id'])) {
            $where[] = 'p.owner_user_id = ?';
            $params[] = $filters['owner_user_id'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = 'MATCH(p.title, p.description, p.address_line) AGAINST (? IN NATURAL LANGUAGE MODE)';
            $params[] = $filters['keyword'];
        }

        return [$where, $params];
    }

    public static function search(array $filters, int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildSearchWhere($filters);

        $sortSql = match ($filters['sort'] ?? '') {
            'price_asc' => 'p.price ASC',
            'price_desc' => 'p.price DESC',
            'newest' => 'p.published_at DESC',
            default => 'p.is_featured DESC, p.is_boosted DESC, p.published_at DESC',
        };

        $sql = 'SELECT p.*, pt.name AS type_name, pt.slug AS type_slug, s.name AS state_name, a.name AS area_name,
                       (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
                FROM properties p
                JOIN property_types pt ON pt.id = p.property_type_id
                JOIN states s ON s.id = p.state_id
                LEFT JOIN areas a ON a.id = p.area_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $sortSql . '
                LIMIT ' . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function searchCount(array $filters): int
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildSearchWhere($filters);
        $sql = 'SELECT COUNT(*) FROM properties p
                JOIN property_types pt ON pt.id = p.property_type_id
                WHERE ' . implode(' AND ', $where);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name, pt.slug AS type_slug, s.name AS state_name, l.name AS lga_name, a.name AS area_name
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             JOIN lgas l ON l.id = p.lga_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE p.slug = ? AND p.deleted_at IS NULL LIMIT 1"
        );
        $stmt->execute([$slug]);
        return $stmt->fetch() ?: null;
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM properties WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$id]);
        $property = $stmt->fetch();

        if (!$property) {
            return null;
        }

        $mediaStmt = Database::connection()->prepare(
            'SELECT * FROM property_media WHERE property_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC'
        );
        $mediaStmt->execute([$id]);
        $property['media'] = $mediaStmt->fetchAll();

        return $property;
    }

    public static function media(int $propertyId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM property_media WHERE property_id = ? ORDER BY is_primary DESC, sort_order ASC'
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll();
    }

    public static function features(int $propertyId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT f.* FROM features f
             JOIN property_features pf ON pf.feature_id = f.id
             WHERE pf.property_id = ? ORDER BY f.name'
        );
        $stmt->execute([$propertyId]);
        return $stmt->fetchAll();
    }

    public static function owner(int $ownerUserId): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT u.id, u.full_name, u.email, u.phone, u.whatsapp, u.profile_photo, u.role,
            ap.company_name, ap.verification_level, ap.years_experience, ap.avg_response_minutes,
            (SELECT COALESCE(ROUND(AVG(rating), 2), 0) FROM reviews WHERE agent_user_id = u.id) AS rating_avg,
            (SELECT COUNT(*) FROM reviews WHERE agent_user_id = u.id) AS rating_count
            FROM users u
            LEFT JOIN agent_profiles ap ON ap.user_id = u.id
            WHERE u.id = ? AND u.deleted_at IS NULL 
            LIMIT 1"
        );
        $stmt->execute([$ownerUserId]);
        return $stmt->fetch() ?: null;
    }

    public static function similar(array $property, int $limit = 4): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE p.status = 'published' AND p.deleted_at IS NULL
               AND p.id != ? AND p.state_id = ? AND p.listing_purpose = ?
             ORDER BY p.is_featured DESC, p.is_boosted DESC, p.published_at DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, $property['id'], PDO::PARAM_INT);
        $stmt->bindValue(2, $property['state_id'], PDO::PARAM_INT);
        $stmt->bindValue(3, $property['listing_purpose']);
        $stmt->bindValue(4, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function incrementViews(int $propertyId): void
    {
        $stmt = Database::connection()->prepare('UPDATE properties SET views_count = views_count + 1 WHERE id = ?');
        $stmt->execute([$propertyId]);
    }

    public static function favoritesForUser(int $userId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name, s.name AS state_name, l.name AS lga_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM favorites f
             JOIN properties p ON p.id = f.property_id
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             LEFT JOIN lgas l ON l.id = p.lga_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE f.user_id = ? AND p.deleted_at IS NULL
             ORDER BY f.created_at DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function forOwner(int $ownerUserId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE p.owner_user_id = ? AND p.deleted_at IS NULL
             ORDER BY p.created_at DESC"
        );
        $stmt->execute([$ownerUserId]);
        return $stmt->fetchAll();
    }

    public static function forOwners(array $ownerUserIds): array
    {
        if (empty($ownerUserIds)) return [];
        $placeholders = implode(',', array_fill(0, count($ownerUserIds), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             JOIN states s ON s.id = p.state_id
             LEFT JOIN areas a ON a.id = p.area_id
             WHERE p.owner_user_id IN ($placeholders) AND p.deleted_at IS NULL
             ORDER BY p.created_at DESC"
        );
        $stmt->execute($ownerUserIds);
        return $stmt->fetchAll();
    }

    public static function softDelete(int $propertyId): void
    {
        $stmt = Database::connection()->prepare('UPDATE properties SET deleted_at = NOW() WHERE id = ?');
        $stmt->execute([$propertyId]);
    }

    public static function create(array $data): int
    {
        $status = $data['status'] ?? null;
        if (!in_array($status, ['draft', 'pending_review', 'scheduled', 'published'], true)) {
            throw new InvalidArgumentException('Property::create() requires an explicit valid status.');
        }

        $scheduledAt = $data['scheduled_at'] ?? null;
        if ($status === 'scheduled' && empty($scheduledAt)) {
            throw new InvalidArgumentException('Scheduled properties require a scheduled_at value.');
        }
        // scheduled_at is only meaningful while status is 'scheduled'; never store it otherwise.
        if ($status !== 'scheduled') {
            $scheduledAt = null;
        }

        $stmt = Database::connection()->prepare(
            'INSERT INTO properties
            (owner_user_id, agency_id, estate_id, property_type_id, title, slug, listing_purpose,
             price, price_negotiable, price_period, state_id, lga_id, area_id, address_line,
             bedrooms, bathrooms, toilets, parking_spaces, property_size_sqm, land_size_sqm,
             description, youtube_url, status, scheduled_at, published_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        // Scheduled listings have no published_at yet — the cron job sets it when it actually goes live.
        $publishedAt = $status === 'scheduled' ? null : date('Y-m-d H:i:s');

        $stmt->execute([
            $data['owner_user_id'],
            $data['agency_id'] ?? null,
            $data['estate_id'] ?? null,
            $data['property_type_id'],
            $data['title'],
            $data['slug'],
            $data['listing_purpose'],
            $data['price'],
            $data['price_negotiable'] ?? 0,
            $data['price_period'] ?? 'one_time',
            $data['state_id'],
            $data['lga_id'],
            $data['area_id'] ?? null,
            $data['address_line'] ?? null,
            $data['bedrooms'] ?? null,
            $data['bathrooms'] ?? null,
            $data['toilets'] ?? null,
            $data['parking_spaces'] ?? null,
            $data['property_size_sqm'] ?? null,
            $data['land_size_sqm'] ?? null,
            $data['description'] ?? null,
            $data['youtube_url'] ?? null,
            $status,
            $scheduledAt,
            $publishedAt,
        ]);

        return (int)Database::connection()->lastInsertId();
    }

    public static function update(int $propertyId, array $data): void
    {

        $status = $data['status'] ?? null;
        if (!in_array($status, ['draft', 'pending_review', 'scheduled', 'verified', 'published', 'reserved', 'sold', 'rented', 'archived', 'rejected'], true)) {
            throw new InvalidArgumentException('Property::update() requires an explicit valid status.');
        }

        $scheduledAt = $data['scheduled_at'] ?? null;
        if ($status === 'scheduled' && empty($scheduledAt)) {
            throw new InvalidArgumentException('Scheduled properties require a scheduled_at value.');
        }
        if ($status !== 'scheduled') {
            $scheduledAt = null;
        }

        $stmt = Database::connection()->prepare(
            'UPDATE properties SET
            estate_id = ?, property_type_id = ?, title = ?, listing_purpose = ?, price = ?, price_negotiable = ?,
            price_period = ?, state_id = ?, lga_id = ?, area_id = ?, address_line = ?,
            bedrooms = ?, bathrooms = ?, toilets = ?, parking_spaces = ?, property_size_sqm = ?,
            land_size_sqm = ?, description = ?, youtube_url = ?, status = ?, scheduled_at = ?,
            published_at = CASE
                WHEN ? = \'scheduled\' THEN NULL
                WHEN ? = \'published\' AND published_at IS NULL THEN NOW()
                ELSE published_at
            END
         WHERE id = ?'
        );

        $stmt->execute([
            $data['estate_id'] ?? null,
            $data['property_type_id'],
            $data['title'],
            $data['listing_purpose'],
            $data['price'],
            $data['price_negotiable'] ?? 0,
            $data['price_period'] ?? 'one_time',
            $data['state_id'],
            $data['lga_id'],
            $data['area_id'] ?? null,
            $data['address_line'] ?? null,
            $data['bedrooms'] ?? null,
            $data['bathrooms'] ?? null,
            $data['toilets'] ?? null,
            $data['parking_spaces'] ?? null,
            $data['property_size_sqm'] ?? null,
            $data['land_size_sqm'] ?? null,
            $data['description'] ?? null,
            $data['youtube_url'] ?? null,
            $status,
            $scheduledAt,
            $status,   // for the first WHEN check
            $status,   // for the second WHEN check
            $propertyId,
        ]);
    }

    public static function setFeatures(int $propertyId, array $featureIds): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM property_features WHERE property_id = ?')->execute([$propertyId]);
        if (empty($featureIds)) return;
        $stmt = $pdo->prepare('INSERT INTO property_features (property_id, feature_id) VALUES (?, ?)');
        foreach ($featureIds as $fid) {
            $stmt->execute([$propertyId, (int)$fid]);
        }
    }

    public static function addMedia(int $propertyId, string $filePath, bool $isPrimary, int $sortOrder): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO property_media (property_id, media_type, file_path, is_primary, sort_order) VALUES (?, "image", ?, ?, ?)'
        );
        $stmt->execute([$propertyId, $filePath, $isPrimary ? 1 : 0, $sortOrder]);
    }

    public static function deleteMedia(int $mediaId, int $propertyId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM property_media WHERE id = ? AND property_id = ?');
        $stmt->execute([$mediaId, $propertyId]);
    }

    public static function isFavorited(int $userId, int $propertyId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND property_id = ? LIMIT 1');
        $stmt->execute([$userId, $propertyId]);
        return (bool)$stmt->fetchColumn();
    }

    /** Toggles a user's favorite on a property and keeps properties.favorites_count in sync. Returns the new favorited state. */
    public static function toggleFavorite(int $userId, int $propertyId): bool
    {
        $pdo = Database::connection();

        if (self::isFavorited($userId, $propertyId)) {
            $stmt = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND property_id = ?');
            $stmt->execute([$userId, $propertyId]);
            $pdo->prepare('UPDATE properties SET favorites_count = GREATEST(favorites_count - 1, 0) WHERE id = ?')
                ->execute([$propertyId]);
            return false;
        }

        $stmt = $pdo->prepare('INSERT INTO favorites (user_id, property_id) VALUES (?, ?)');
        $stmt->execute([$userId, $propertyId]);
        $pdo->prepare('UPDATE properties SET favorites_count = favorites_count + 1 WHERE id = ?')
            ->execute([$propertyId]);
        return true;
    }

    private static function buildAdminWhere(array $filters): array
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(p.title LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
        }
        if (empty($filters['include_deleted'])) {
            $where[] = 'p.deleted_at IS NULL';
        }
        return [$where, $params];
    }

    public static function adminList(array $filters, int $page = 1, int $perPage = 15): array
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT p.*, pt.name AS type_name, s.name AS state_name, a.name AS area_name, u.full_name AS owner_name,
                       (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
                FROM properties p
                JOIN property_types pt ON pt.id = p.property_type_id
                JOIN states s ON s.id = p.state_id
                LEFT JOIN areas a ON a.id = p.area_id
                JOIN users u ON u.id = p.owner_user_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.created_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function adminCount(array $filters): int
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildAdminWhere($filters);
        $sql = "SELECT COUNT(*) FROM properties p JOIN users u ON u.id = p.owner_user_id WHERE " . implode(' AND ', $where);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function setStatus(int $id, string $status, ?string $rejectionReason = null): void
    {
        $stmt = Database::connection()->prepare(
            "UPDATE properties SET status = ?, rejection_reason = ?, published_at = IF(? = 'published' AND published_at IS NULL, NOW(), published_at) WHERE id = ?"
        );
        $stmt->execute([$status, $rejectionReason, $status, $id]);
    }

    public static function setVerification(int $id, string $level, int $verifiedBy): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE properties SET verification_level = ?, verified_at = NOW(), verified_by = ? WHERE id = ?'
        );
        $stmt->execute([$level, $verifiedBy, $id]);
    }

    public static function toggleFeatured(int $id, bool $featured): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE properties SET is_featured = ?, featured_until = IF(? = 1, DATE_ADD(NOW(), INTERVAL 30 DAY), NULL) WHERE id = ?'
        );
        $stmt->execute([$featured ? 1 : 0, $featured ? 1 : 0, $id]);
    }

    public static function restore(int $id): void
    {
        $stmt = Database::connection()->prepare('UPDATE properties SET deleted_at = NULL WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function platformStats(): array
    {
        $pdo = Database::connection();

        $agents = (int)$pdo->query(
            "SELECT COUNT(*) FROM users WHERE role IN ('agent','agency_owner') AND status = 'active' AND deleted_at IS NULL"
        )->fetchColumn();

        $properties = (int)$pdo->query(
            "SELECT COUNT(*) FROM properties WHERE status = 'published' AND deleted_at IS NULL"
        )->fetchColumn();

        $clients = (int)$pdo->query(
            "SELECT COUNT(*) FROM users WHERE role = 'buyer' AND deleted_at IS NULL"
        )->fetchColumn();

        $cities = (int)$pdo->query(
            "SELECT COUNT(DISTINCT state_id) FROM properties WHERE status = 'published' AND deleted_at IS NULL"
        )->fetchColumn();

        return [
            'agents' => $agents,
            'properties' => $properties,
            'clients' => $clients,
            'cities' => $cities,
        ];
    }
}
