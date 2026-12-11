<?php

/**
 * Admin queries for the Properties > All Listings page.
 *
 * ONLY pdo() touches your project's DB layer. Use the same line you used in
 * AgentAdmin.php / AgencyAdmin.php.
 */
class PropertyAdmin
{
    public const STATUSES = ['draft', 'scheduled', 'published'];
    public const PURPOSES = ['sale', 'rent', 'lease', 'shortlet'];
    public const KINDS = ['residential', 'commercial'];

    private static function pdo(): PDO
    {
        // >>> ADAPT THIS LINE to your project's DB accessor (same as the other models)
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

    /*
     * property_types is a LEFT JOIN because commercial listings have
     * property_type_id = 0 (they use commercial_subcategory_id instead).
     * An inner join here was hiding every commercial listing.
     */
    private const FROM = "FROM properties p
        JOIN users o ON o.id = p.owner_user_id
        LEFT JOIN property_types pt ON pt.id = p.property_type_id
        JOIN states s ON s.id = p.state_id
        JOIN lgas l ON l.id = p.lga_id
        LEFT JOIN areas a ON a.id = p.area_id
        LEFT JOIN agencies ag ON ag.id = p.agency_id
        LEFT JOIN commercial_subcategories cs ON cs.id = p.commercial_subcategory_id
        LEFT JOIN commercial_categories cc ON cc.id = cs.category_id";

    /** Lookup lists for the filter dropdowns. */
    public static function propertyTypes(): array
    {
        return self::run("SELECT id, name FROM property_types ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Optional: commercial categories for a "Category" dropdown. */
    public static function commercialCategories(): array
    {
        return self::run("SELECT id, name FROM commercial_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function states(): array
    {
        return self::run("SELECT id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function where(array $f): array
    {
        $w = ['p.deleted_at IS NULL']; // trashed listings live on properties-trash.php
        $p = [];

        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(p.title LIKE :k1 OR p.address_line LIKE :k2 OR o.full_name LIKE :k3 OR o.email LIKE :k4 OR cc.name LIKE :k5 OR cs.name LIKE :k6)';
            $like = '%' . $f['keyword'] . '%';
            $p[':k1'] = $p[':k2'] = $p[':k3'] = $p[':k4'] = $p[':k5'] = $p[':k6'] = $like;
        }
        if (in_array($f['status'] ?? '', self::STATUSES, true)) {
            $w[] = 'p.status = :status';
            $p[':status'] = $f['status'];
        }
        if (in_array($f['purpose'] ?? '', self::PURPOSES, true)) {
            $w[] = 'p.listing_purpose = :purpose';
            $p[':purpose'] = $f['purpose'];
        }
        if (in_array($f['kind'] ?? '', self::KINDS, true)) {
            $w[] = 'p.listing_kind = :kind';
            $p[':kind'] = $f['kind'];
        }
        if ((int)($f['type'] ?? 0) > 0) {
            // Residential property type (commercial listings have property_type_id = 0)
            $w[] = 'p.property_type_id = :type';
            $p[':type'] = (int)$f['type'];
        }
        if ((int)($f['category'] ?? 0) > 0) {
            // Commercial category (optional filter)
            $w[] = 'cs.category_id = :category';
            $p[':category'] = (int)$f['category'];
        }
        if ((int)($f['state'] ?? 0) > 0) {
            $w[] = 'p.state_id = :state';
            $p[':state'] = (int)$f['state'];
        }
        if (($f['date_from'] ?? '') !== '') {
            $w[] = 'p.created_at >= :date_from';
            $p[':date_from'] = $f['date_from'] . ' 00:00:00';
        }
        if (($f['date_to'] ?? '') !== '') {
            $w[] = 'p.created_at < :date_to';
            $p[':date_to'] = date('Y-m-d', strtotime($f['date_to'] . ' +1 day')) . ' 00:00:00';
        }
        return [implode(' AND ', $w), $p];
    }

/** Counts for the stat cards. Same filters (and joins) as the list, so numbers always match. */
public static function stats(array $filters): array
{
    [$where, $p] = self::where($filters);

    $row = self::run(
        "SELECT COUNT(*) AS total,
                COALESCE(SUM(COALESCE(p.is_boosted, 0) > 0), 0) AS boosted
         " . self::FROM . "
         WHERE $where",
        $p
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    $total   = (int)($row['total'] ?? 0);
    $boosted = (int)($row['boosted'] ?? 0);

    return [
        'total'      => $total,
        'boosted'    => $boosted,
        'unboosted'  => $total - $boosted,
        'boost_rate' => $total > 0 ? round($boosted / $total * 100, 1) : 0.0,
    ];
}


    public static function adminList(array $filters, int $page, int $perPage): array
    {
        [$where, $p] = self::where($filters);
        $p[':limit'] = $perPage;
        $p[':offset'] = max(0, ($page - 1) * $perPage);

        $sql = "SELECT p.id, p.title, p.slug, p.listing_purpose, p.listing_kind, p.price, p.price_period,
                       p.status, p.verification_level, p.is_featured, p.is_boosted,
                       p.views_count, p.created_at, p.other_area,
                       o.id AS owner_id, o.full_name AS owner_name,
                       CASE WHEN p.listing_kind = 'commercial'
                            THEN CONCAT_WS(' › ', cc.name, cs.name)
                            ELSE pt.name
                       END AS type_name,
                       s.name AS state_name, l.name AS lga_name,
                       COALESCE(a.name, NULLIF(p.other_area, '')) AS area_name,
                       ag.name AS agency_name,
                       (SELECT m.file_path FROM property_media m
                         WHERE m.property_id = p.id AND m.media_type = 'image'
                         ORDER BY m.is_primary DESC, m.sort_order ASC, m.id ASC LIMIT 1) AS thumb
                " . self::FROM . "
                WHERE $where
                ORDER BY p.created_at DESC, p.id DESC
                LIMIT :limit OFFSET :offset";

        return self::run($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminCount(array $filters): int
    {
        [$where, $p] = self::where($filters);
        return (int)self::run("SELECT COUNT(*) " . self::FROM . " WHERE $where", $p)->fetchColumn();
    }
}
