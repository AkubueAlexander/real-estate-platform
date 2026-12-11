<?php
class CommercialCategory
{
    /** Returns parents with nested children, ordered. */
    public static function tree(): array
    {
        $db = Database::connection();
        $parents = $db->query(
            'SELECT id, name, slug FROM commercial_categories
             WHERE is_active = 1 ORDER BY sort_order, name'
        )->fetchAll();

        $children = $db->query(
            'SELECT id, category_id, name FROM commercial_subcategories
             WHERE is_active = 1 ORDER BY category_id, sort_order, name'
        )->fetchAll();

        $byParent = [];
        foreach ($children as $c) {
            $byParent[(int)$c['category_id']][] = $c;
        }
        foreach ($parents as &$p) {
            $p['children'] = $byParent[(int)$p['id']] ?? [];
        }
        return $parents;
    }

    /** Lookup a single subcategory (for display on the detail page). */
    public static function findSubcategory(int $id): ?array
    {
        $st = Database::connection()->prepare(
            'SELECT s.id, s.name AS subcategory, c.id AS category_id, c.name AS category
             FROM commercial_subcategories s
             JOIN commercial_categories c ON c.id = s.category_id
             WHERE s.id = ? LIMIT 1'
        );
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }
}