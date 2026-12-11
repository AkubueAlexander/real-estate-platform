<?php
/**
 * BuyerFavorite
 * Saved-properties queries for the buyer area (filters, paging, remove).
 * Uses the PDO from BuyerDashboard::db().
 */
class BuyerFavorite
{
    public const PER_PAGE   = 12;
    public const AVAILABLE  = ['published', 'verified', 'reserved'];
    public const PURPOSES   = ['sale', 'rent', 'lease', 'shortlet'];

    private const AVAIL_SQL = "(p.deleted_at IS NULL AND p.status IN ('published','verified','reserved'))";

    private const JOINS = 'FROM favorites f
          JOIN properties p ON p.id = f.property_id
     LEFT JOIN areas a ON a.id = p.area_id
     LEFT JOIN lgas l ON l.id = p.lga_id
     LEFT JOIN property_types pt ON pt.id = p.property_type_id';

    /**
     * @param array $f  q, purpose, availability (all|available|unavailable), sort (recent|price_low|price_high), page
     * @return array{rows: array, total: int, page: int, pages: int}
     */
    public static function search(int $userId, array $f): array
    {
        $where  = ['f.user_id = ?'];
        $params = [$userId];

        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(p.title LIKE ? OR a.name LIKE ? OR p.other_area LIKE ? OR l.name LIKE ? OR p.address_line LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $purpose = (string)($f['purpose'] ?? '');
        if (in_array($purpose, self::PURPOSES, true)) {
            $where[]  = 'p.listing_purpose = ?';
            $params[] = $purpose;
        }

        $avail = (string)($f['availability'] ?? 'all');
        if ($avail === 'available') {
            $where[] = self::AVAIL_SQL;
        } elseif ($avail === 'unavailable') {
            $where[] = 'NOT ' . self::AVAIL_SQL;
        }

        $order = [
            'recent'     => 'f.created_at DESC, f.id DESC',
            'price_low'  => 'p.price ASC, f.id DESC',
            'price_high' => 'p.price DESC, f.id DESC',
        ][$f['sort'] ?? 'recent'] ?? 'f.created_at DESC, f.id DESC';

        $whereSql = implode(' AND ', $where);
        $pdo = BuyerDashboard::db();

        $st = $pdo->prepare("SELECT COUNT(*) AS c " . self::JOINS . " WHERE $whereSql");
        $st->execute($params);
        $total = (int)($st->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);

        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page  = min(max(1, (int)($f['page'] ?? 1)), $pages);
        $offset = ($page - 1) * self::PER_PAGE;
        $limit  = self::PER_PAGE;

        $st = $pdo->prepare(
            "SELECT f.created_at AS saved_at,
                    p.id, p.title, p.slug, p.listing_purpose, p.price, p.price_period, p.price_negotiable,
                    p.bedrooms, p.bathrooms, p.toilets, p.status, p.verification_level, p.deleted_at,
                    p.address_line, COALESCE(a.name, p.other_area) AS area_name, l.name AS lga_name,
                    pt.name AS type_name,
                    (SELECT m.file_path FROM property_media m
                      WHERE m.property_id = p.id AND m.media_type = 'image'
                      ORDER BY m.is_primary DESC, m.sort_order ASC, m.id ASC LIMIT 1) AS image_path "
            . self::JOINS . " WHERE $whereSql ORDER BY $order LIMIT $limit OFFSET $offset"
        );
        $st->execute($params);

        return [
            'rows'  => $st->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /** @return array{total: int, available: int, unavailable: int} */
    public static function counts(int $userId): array
    {
        $st = BuyerDashboard::db()->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN ' . self::AVAIL_SQL . ' THEN 1 ELSE 0 END) AS available
               FROM favorites f JOIN properties p ON p.id = f.property_id
              WHERE f.user_id = ?'
        );
        $st->execute([$userId]);
        $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = (int)($r['total'] ?? 0);
        $avail = (int)($r['available'] ?? 0);
        return ['total' => $total, 'available' => $avail, 'unavailable' => $total - $avail];
    }

    public static function isAvailable(array $p): bool
    {
        return empty($p['deleted_at']) && in_array($p['status'], self::AVAILABLE, true);
    }

    // ------------------------------------------------------------------
    // Writes
    // ------------------------------------------------------------------

    public static function remove(int $userId, int $propertyId): array
    {
        $pdo = BuyerDashboard::db();
        $pdo->beginTransaction();
        try {
            self::removeOne($pdo, $userId, $propertyId);
            $pdo->commit();
            return ['ok' => true, 'message' => 'Removed from saved properties.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BuyerFavorite::remove ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Something went wrong. Please try again.'];
        }
    }

    public static function removeUnavailable(int $userId): array
    {
        $pdo = BuyerDashboard::db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'SELECT p.id FROM favorites f JOIN properties p ON p.id = f.property_id
                  WHERE f.user_id = ? AND NOT ' . self::AVAIL_SQL
            );
            $st->execute([$userId]);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];

            $removed = 0;
            foreach ($ids as $pid) {
                $removed += self::removeOne($pdo, $userId, (int)$pid) ? 1 : 0;
            }
            $pdo->commit();

            return [
                'ok'      => true,
                'message' => $removed > 0
                    ? $removed . ' unavailable ' . ($removed === 1 ? 'property' : 'properties') . ' removed.'
                    : 'Nothing to remove.',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BuyerFavorite::removeUnavailable ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Something went wrong. Please try again.'];
        }
    }

    /** Deletes the favorite row and keeps properties.favorites_count in step. */
    private static function removeOne(PDO $pdo, int $userId, int $propertyId): bool
    {
        $del = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND property_id = ?');
        $del->execute([$userId, $propertyId]);
        if ($del->rowCount() < 1) {
            return false;
        }
        $pdo->prepare('UPDATE properties SET favorites_count = GREATEST(favorites_count - 1, 0) WHERE id = ?')
            ->execute([$propertyId]);
        return true;
    }
}