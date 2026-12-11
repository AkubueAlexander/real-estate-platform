<?php

declare(strict_types=1);

final class Property
{
    // ------------------------------------------------------------------
    // Shared by every listing query so residential AND commercial listings
    // are always included (property_type_id is NULL for commercial ones).
    // ------------------------------------------------------------------
    private const TYPE_JOINS = "LEFT JOIN property_types pt ON pt.id = p.property_type_id
             LEFT JOIN commercial_subcategories cs ON cs.id = p.commercial_subcategory_id";

    private const TYPE_SELECT = "COALESCE(pt.name, cs.name) AS type_name,
             COALESCE(pt.slug, 'commercial') AS type_slug";

    private const RATING_WEIGHT    = 10; // avg_rating (0-5) * 10 => 0-50
    private const FRESHNESS_CAP    = 30; // days a listing keeps decaying freshness credit
    private const FRESHNESS_WEIGHT = 1;  // freshness_days_left (0-30) * 1 => 0-30

    public static function featured(int $limit = 8): array
    {
        $pdo = Database::connection();
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $stmt = $pdo->prepare(
            "SELECT p.*, {$typeSelect}, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             {$typeJoins}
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

    public static function lgasByState(int $stateId): array
    {
        $stmt = Database::connection()->prepare('SELECT id, name FROM lgas WHERE state_id = ? ORDER BY name');
        $stmt->execute([$stateId]);
        return $stmt->fetchAll();
    }

    public static function areasByLga(int $lgaId): array
    {
        $stmt = Database::connection()->prepare('SELECT id, name FROM areas WHERE lga_id = ? ORDER BY name');
        $stmt->execute([$lgaId]);
        return $stmt->fetchAll();
    }

    public static function rankedFeed(array $filters = [], int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildSearchWhere($filters);
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        // published_at can be NULL (e.g. property 6), which would make the whole score NULL
        $freshness = "GREATEST(0, " . self::FRESHNESS_CAP
            . " - DATEDIFF(NOW(), COALESCE(p.published_at, p.created_at)))";

        $orderSql = match ($filters['sort'] ?? '') {
            'price_asc'  => 'p.price ASC, p.published_at DESC, p.id DESC',
            'price_desc' => 'p.price DESC, p.published_at DESC, p.id DESC',
            'newest'     => 'p.published_at DESC, p.id DESC',
            // 1) active boost  2) plan tier  3) rating + freshness  4) stable tie-breakers
            default      => 'is_boosted_active DESC, plan_tier DESC, rank_score DESC, p.published_at DESC, p.id DESC',
        };

        $sql = "SELECT p.*, {$typeSelect},
               s.name AS state_name, a.name AS area_name,
               (SELECT file_path FROM property_media m
                 WHERE m.property_id = p.id
                 ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image,
               CASE WHEN p.boosted_until > NOW() THEN 1 ELSE 0 END AS is_boosted_active,
               COALESCE(plan.plan_tier, 1)      AS plan_tier,
               COALESCE(agent.avg_rating, 0)    AS agent_rating_avg,
               COALESCE(agent.review_count, 0)  AS agent_review_count,
               {$freshness} AS freshness_days,
               (
                   COALESCE(agent.avg_rating, 0) * " . self::RATING_WEIGHT . "
                   + {$freshness} * " . self::FRESHNESS_WEIGHT . "
               ) AS rank_score
        FROM properties p
        {$typeJoins}
        JOIN states s ON s.id = p.state_id
        LEFT JOIN areas a ON a.id = p.area_id
        LEFT JOIN (
            SELECT sub.user_id,
                   MAX(CASE
                       WHEN LOWER(TRIM(sp.name)) LIKE 'standard%' THEN 3
                       WHEN LOWER(TRIM(sp.name)) LIKE 'regular%'  THEN 2
                       WHEN LOWER(TRIM(sp.name)) LIKE 'free%'     THEN 1
                       ELSE 0
                   END) AS plan_tier
            FROM subscriptions sub
            JOIN subscription_plans sp ON sp.id = sub.plan_id
            WHERE sub.status = 'active' AND sub.ends_at > NOW()
            GROUP BY sub.user_id
        ) plan ON plan.user_id = p.owner_user_id
        LEFT JOIN (
            SELECT agent_user_id,
                   AVG(rating) AS avg_rating,
                   COUNT(*)    AS review_count
            FROM reviews
            WHERE status = 'visible'
            GROUP BY agent_user_id
        ) agent ON agent.agent_user_id = p.owner_user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $orderSql . "
        LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private static function buildSearchWhere(array $filters): array
    {
        // Opt-in: agent profile pages pass include_closed to also show closed properties.
        // Everywhere else this stays published-only.
        $statusSql = !empty($filters['include_closed'])
            ? "p.status IN ('published','closed')"
            : "p.status = 'published'";

        $where = [$statusSql, 'p.deleted_at IS NULL'];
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
        if (!empty($filters['area_id'])) {
            $where[] = 'p.area_id = ?';
            $params[] = $filters['area_id'];
        }
        if (!empty($filters['property_type_id'])) {
            $where[] = 'p.property_type_id = ?';
            $params[] = $filters['property_type_id'];
        }
        if (!empty($filters['type'])) {
            if ($filters['type'] === 'commercial') {
                // Commercial listings have no residential type, so filter on the kind instead.
                $where[] = "p.listing_kind = 'commercial'";
            } else {
                $where[] = 'pt.slug = ?';
                $params[] = $filters['type'];
            }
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
            $where[] = '(MATCH(p.title, p.description, p.address_line) AGAINST (? IN NATURAL LANGUAGE MODE)
             OR a.name LIKE ?
             OR p.other_area LIKE ?
             OR p.address_line LIKE ?)';
            $params[] = $filters['keyword'];
            $like = '%' . $filters['keyword'] . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [$where, $params];
    }

    public static function search(array $filters, int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildSearchWhere($filters);
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $sortSql = match ($filters['sort'] ?? '') {
            'price_asc' => 'p.price ASC',
            'price_desc' => 'p.price DESC',
            'newest' => 'p.published_at DESC',
            default => 'p.is_featured DESC, p.is_boosted DESC, p.published_at DESC',
        };

        // When closed properties are included, show open ones first
        if (!empty($filters['include_closed'])) {
            $sortSql = "(p.status = 'closed') ASC, " . $sortSql;
        }

        $sql = "SELECT p.*, {$typeSelect}, s.name AS state_name, a.name AS area_name,
                   (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
            FROM properties p
            {$typeJoins}
            JOIN states s ON s.id = p.state_id
            LEFT JOIN areas a ON a.id = p.area_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY " . $sortSql . "
            LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function searchCount(array $filters): int
    {
        $pdo = Database::connection();
        [$where, $params] = self::buildSearchWhere($filters);
        $typeJoins = self::TYPE_JOINS;

        // Must mirror the joins in rankedFeed()/search() so total and results always agree.
        $sql = "SELECT COUNT(*) FROM properties p
        {$typeJoins}
        JOIN states s ON s.id = p.state_id
        LEFT JOIN areas a ON a.id = p.area_id
        WHERE " . implode(' AND ', $where);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function durationInDays(int $userId): ?int
    {
        $stmt = Database::connection()->prepare(
            'SELECT DATEDIFF(s.ends_at, s.starts_at) AS days
         FROM subscriptions s
         JOIN subscription_plans p ON p.id = s.plan_id
         WHERE s.user_id = ?
           AND s.status = ?
           AND s.ends_at > NOW()
           AND p.price > 0
         ORDER BY s.id DESC
         LIMIT 1'
        );
        $stmt->execute([$userId, 'active']);

        $days = $stmt->fetchColumn();

        return $days === false ? null : (int) $days;
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*,
                COALESCE(pt.name, cs.name) AS type_name,
                COALESCE(pt.slug, 'commercial') AS type_slug,
                s.name AS state_name, l.name AS lga_name, a.name AS area_name
         FROM properties p
         LEFT JOIN property_types pt ON pt.id = p.property_type_id
         LEFT JOIN commercial_subcategories cs ON cs.id = p.commercial_subcategory_id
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
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $stmt = Database::connection()->prepare(
            "SELECT p.*, {$typeSelect}, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             {$typeJoins}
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
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $stmt = Database::connection()->prepare(
            "SELECT p.*, {$typeSelect}, s.name AS state_name, l.name AS lga_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM favorites f
             JOIN properties p ON p.id = f.property_id
             {$typeJoins}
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
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $stmt = Database::connection()->prepare(
            "SELECT p.*, {$typeSelect},
                s.name AS state_name, a.name AS area_name,
                (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
         FROM properties p
         {$typeJoins}
         JOIN states s ON s.id = p.state_id
         LEFT JOIN areas a ON a.id = p.area_id
         WHERE p.owner_user_id = ? AND p.deleted_at IS NULL
         ORDER BY p.created_at DESC"
        );
        $stmt->execute([$ownerUserId]);
        return $stmt->fetchAll();
    }

    public static function boostableRemaining(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT s.boost_remaining
         FROM subscriptions s
         JOIN subscription_plans p ON p.id = s.plan_id
         WHERE s.user_id = ? AND s.status = 'active' AND s.ends_at >= NOW()
         ORDER BY p.price DESC, s.ends_at DESC
         LIMIT 1"
        );
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function forOwners(array $ownerUserIds): array
    {
        if (empty($ownerUserIds)) return [];
        $placeholders = implode(',', array_fill(0, count($ownerUserIds), '?'));
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $stmt = Database::connection()->prepare(
            "SELECT p.*, {$typeSelect}, s.name AS state_name, a.name AS area_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             {$typeJoins}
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
        (owner_user_id, agency_id, estate_id, property_type_id, commercial_subcategory_id, listing_kind,
        title, slug, listing_purpose,
        price, price_negotiable, price_period, state_id, lga_id, area_id, other_area, address_line,
        bedrooms, bathrooms, toilets, parking_type, parking_spaces, property_size_sqm, land_size_sqm,
        description, agent_fee, agent_fee_percent, caution_fee, lawyer_fee, youtube_url,
        status, scheduled_at, published_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?,
             ?, ?, ?, ?, ?, ?,
             ?, ?, ?)'
        );

        // Scheduled listings have no published_at yet — the cron job sets it when it actually goes live.
        $publishedAt = $status === 'scheduled' ? null : date('Y-m-d H:i:s');

        $stmt->execute([
            $data['owner_user_id'],
            $data['agency_id'] ?? null,
            $data['estate_id'] ?? null,
            $data['property_type_id'] ?? null,
            $data['commercial_subcategory_id'] ?? null,
            $data['listing_kind'] ?? 'residential',
            $data['title'],
            $data['slug'],
            $data['listing_purpose'],
            $data['price'],
            $data['price_negotiable'] ?? 0,
            $data['price_period'] ?? 'one_time',
            $data['state_id'],
            $data['lga_id'],
            $data['area_id'] ?? null,
            $data['other_area'] ?? null,
            $data['address_line'] ?? null,
            $data['bedrooms'] ?? null,
            $data['bathrooms'] ?? null,
            $data['toilets'] ?? null,
            $data['parking_type'] ?? null,
            $data['parking_spaces'] ?? null,
            $data['property_size_sqm'] ?? null,
            $data['land_size_sqm'] ?? null,
            $data['description'] ?? null,
            $data['agent_fee'] ?? null,
            $data['agent_fee_percent'] ?? null,
            $data['caution_fee'] ?? null,
            $data['lawyer_fee'] ?? null,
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
        if (!in_array($status, ['draft', 'pending_review', 'scheduled', 'verified', 'published', 'reserved', 'sold', 'rented', 'closed', 'archived', 'rejected'], true)) {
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
        estate_id = ?, property_type_id = ?, commercial_subcategory_id = ?, listing_kind = ?,
        title = ?, listing_purpose = ?, price = ?, price_negotiable = ?,
        price_period = ?, state_id = ?, lga_id = ?, area_id = ?, other_area = ?, address_line = ?,
        bedrooms = ?, bathrooms = ?, toilets = ?, parking_type = ?, parking_spaces = ?, property_size_sqm = ?,
        land_size_sqm = ?, description = ?, agent_fee = ?, agent_fee_percent = ?,
        caution_fee = ?, lawyer_fee = ?, youtube_url = ?, status = ?, scheduled_at = ?,
        published_at = CASE
            WHEN ? = \'scheduled\' THEN NULL
            WHEN ? = \'published\' AND published_at IS NULL THEN NOW()
            ELSE published_at
                END
            WHERE id = ?'
        );

        $stmt->execute([
            $data['estate_id'] ?? null,
            $data['property_type_id'] ?? null,
            $data['commercial_subcategory_id'] ?? null,
            $data['listing_kind'] ?? 'residential',
            $data['title'],
            $data['listing_purpose'],
            $data['price'],
            $data['price_negotiable'] ?? 0,
            $data['price_period'] ?? 'one_time',
            $data['state_id'],
            $data['lga_id'],
            $data['area_id'] ?? null,
            $data['other_area'] ?? null,
            $data['address_line'] ?? null,
            $data['bedrooms'] ?? null,
            $data['bathrooms'] ?? null,
            $data['toilets'] ?? null,
            $data['parking_type'] ?? null,
            $data['parking_spaces'] ?? null,
            $data['property_size_sqm'] ?? null,
            $data['land_size_sqm'] ?? null,
            $data['description'] ?? null,
            $data['agent_fee'] ?? null,
            $data['agent_fee_percent'] ?? null,
            $data['caution_fee'] ?? null,
            $data['lawyer_fee'] ?? null,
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

    public static function deleteMedias(int $propertyId, array $mediaIds): void
    {
        $mediaIds = array_values(array_unique(array_filter(array_map('intval', $mediaIds))));
        if (empty($mediaIds)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($mediaIds), '?'));

        // Only rows that actually belong to this property are eligible — the IDs arrived
        // from client-side JS and must be re-verified server-side before anything is deleted.
        $stmt = Database::connection()->prepare(
            "SELECT id, file_path, is_primary FROM property_media
         WHERE property_id = ? AND id IN ($placeholders)"
        );
        $stmt->execute(array_merge([$propertyId], $mediaIds));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return;
        }

        $verifiedIds = array_column($rows, 'id');
        $hadPrimary = (bool)array_filter($rows, fn($r) => (int)$r['is_primary'] === 1);

        $delPlaceholders = implode(',', array_fill(0, count($verifiedIds), '?'));
        $delStmt = Database::connection()->prepare(
            "DELETE FROM property_media WHERE property_id = ? AND id IN ($delPlaceholders)"
        );
        $delStmt->execute(array_merge([$propertyId], $verifiedIds));

        // Remove the physical files only after the DB rows are confirmed gone.
        foreach ($rows as $row) {
            $fullPath = __DIR__ . '/../' . ltrim($row['file_path'], '/');
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        // If the removed set included the primary image, promote the next remaining one.
        if ($hadPrimary) {
            $next = Database::connection()->prepare(
                'SELECT id FROM property_media WHERE property_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1'
            );
            $next->execute([$propertyId]);
            $nextId = $next->fetchColumn();
            if ($nextId) {
                $setPrimary = Database::connection()->prepare('UPDATE property_media SET is_primary = 1 WHERE id = ?');
                $setPrimary->execute([$nextId]);
            }
        }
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
        $typeSelect = self::TYPE_SELECT;
        $typeJoins  = self::TYPE_JOINS;

        $sql = "SELECT p.*, {$typeSelect}, s.name AS state_name, a.name AS area_name, u.full_name AS owner_name,
                       (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
                FROM properties p
                {$typeJoins}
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
            "SELECT COUNT(*) FROM users WHERE role = 'agent' AND status = 'active' AND deleted_at IS NULL"
        )->fetchColumn();

        $properties = (int)$pdo->query(
            "SELECT COUNT(*) FROM properties WHERE status = 'published' AND deleted_at IS NULL"
        )->fetchColumn();

        // Happy clients: distinct users who left at least one visible review above 1 star
        $clients = (int)$pdo->query(
            "SELECT COUNT(DISTINCT r.reviewer_user_id)
           FROM reviews r
           JOIN users u ON u.id = r.reviewer_user_id AND u.deleted_at IS NULL
          WHERE r.rating > 1
            AND r.status = 'visible'"
        )->fetchColumn();

        $cities = (int)$pdo->query(
            "SELECT COUNT(DISTINCT lga_id) FROM properties WHERE status = 'published' AND deleted_at IS NULL"
        )->fetchColumn();

        return [
            'agents'     => $agents,
            'properties' => $properties,
            'clients'    => $clients,
            'cities'     => $cities,
        ];
    }
}