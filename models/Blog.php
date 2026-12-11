<?php
declare(strict_types=1);

final class Blog
{
    public static function published(int $page = 1, int $perPage = 9, ?int $categoryId = null): array
    {
        $pdo = Database::connection();
        $where = ["b.status = 'published'"];
        $params = [];
        if ($categoryId) { $where[] = 'b.category_id = ?'; $params[] = $categoryId; }

        $sql = "SELECT b.*, c.name AS category_name, c.slug AS category_slug, u.full_name AS author_name
                FROM blog_posts b
                LEFT JOIN blog_categories c ON c.id = b.category_id
                JOIN users u ON u.id = b.author_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY b.published_at DESC
                LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function count(?int $categoryId = null): int
    {
        $pdo = Database::connection();
        $where = ["status = 'published'"];
        $params = [];
        if ($categoryId) { $where[] = 'category_id = ?'; $params[] = $categoryId; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM blog_posts WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT b.*, c.name AS category_name, u.full_name AS author_name, u.profile_photo AS author_photo
             FROM blog_posts b
             LEFT JOIN blog_categories c ON c.id = b.category_id
             JOIN users u ON u.id = b.author_id
             WHERE b.slug = ? AND b.status = 'published' LIMIT 1"
        );
        $stmt->execute([$slug]);
        return $stmt->fetch() ?: null;
    }

    public static function categories(): array
    {
        return Database::connection()->query('SELECT * FROM blog_categories ORDER BY name')->fetchAll();
    }
}
