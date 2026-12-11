<?php
declare(strict_types=1);

final class Estate
{
    public static function all(int $page = 1, int $perPage = 12): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT e.*, s.name AS state_name, d.company_name AS developer_name,
                    (SELECT COUNT(*) FROM properties p WHERE p.estate_id = e.id AND p.status = 'published' AND p.deleted_at IS NULL) AS listings_count
             FROM estates e
             LEFT JOIN states s ON s.id = e.state_id
             LEFT JOIN developer_profiles d ON d.id = e.developer_id
             ORDER BY e.created_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bindValue(1, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(2, ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function count(): int
    {
        return (int)Database::connection()->query('SELECT COUNT(*) FROM estates')->fetchColumn();
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.*, s.name AS state_name, l.name AS lga_name, a.name AS area_name,
                    d.company_name AS developer_name, d.slug AS developer_slug, d.verification_level AS developer_level
             FROM estates e
             LEFT JOIN states s ON s.id = e.state_id
             LEFT JOIN lgas l ON l.id = e.lga_id
             LEFT JOIN areas a ON a.id = e.area_id
             LEFT JOIN developer_profiles d ON d.id = e.developer_id
             WHERE e.slug = ? LIMIT 1"
        );
        $stmt->execute([$slug]);
        return $stmt->fetch() ?: null;
    }

    public static function properties(int $estateId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT p.*, pt.name AS type_name,
                    (SELECT file_path FROM property_media m WHERE m.property_id = p.id ORDER BY is_primary DESC, sort_order ASC LIMIT 1) AS image
             FROM properties p
             JOIN property_types pt ON pt.id = p.property_type_id
             WHERE p.estate_id = ? AND p.status = 'published' AND p.deleted_at IS NULL
             ORDER BY p.published_at DESC"
        );
        $stmt->execute([$estateId]);
        return $stmt->fetchAll();
    }

    public static function allUnitsCount(int $estateId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM properties WHERE estate_id = ? AND deleted_at IS NULL');
        $stmt->execute([$estateId]);
        return (int)$stmt->fetchColumn();
    }

    public static function forDeveloper(int $developerId): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT e.*, s.name AS state_name,
                    (SELECT COUNT(*) FROM properties p WHERE p.estate_id = e.id AND p.deleted_at IS NULL) AS units_count
             FROM estates e
             LEFT JOIN states s ON s.id = e.state_id
             WHERE e.developer_id = ?
             ORDER BY e.created_at DESC"
        );
        $stmt->execute([$developerId]);
        return $stmt->fetchAll();
    }

    public static function create(array $data): int
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO estates (developer_id, name, slug, state_id, lga_id, area_id, description) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['developer_id'],
            $data['name'],
            $data['slug'],
            $data['state_id'] ?: null,
            $data['lga_id'] ?: null,
            $data['area_id'] ?: null,
            $data['description'] ?? null,
        ]);
        return (int)Database::connection()->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM estates WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }
}
