<?php
declare(strict_types=1);

final class Settings
{
    public static function all(): array
    {
        $stmt = Database::connection()->query('SELECT setting_key, setting_value FROM settings ORDER BY setting_key');
        $out = [];
        foreach ($stmt->fetchAll() as $row) { $out[$row['setting_key']] = $row['setting_value']; }
        return $out;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $stmt = Database::connection()->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : $val;
    }

    public static function set(string $key, ?string $value): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([$key, $value]);
    }

    public static function setMany(array $pairs): void
    {
        foreach ($pairs as $key => $value) { self::set($key, $value); }
    }

    public static function delete(string $key): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
    }
}
