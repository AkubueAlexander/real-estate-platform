<?php
declare(strict_types=1);

final class Plan
{
    public static function all(string $audience = 'agent'): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT * FROM subscription_plans'
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }
}
