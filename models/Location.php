<?php
declare(strict_types=1);

final class Location
{
    public static function states(): array
    {
        return Database::connection()->query('SELECT * FROM states ORDER BY name')->fetchAll();
    }

    public static function lgas(): array
    {
        return Database::connection()->query('SELECT * FROM lgas ORDER BY name')->fetchAll();
    }

    public static function areas(): array
    {
        return Database::connection()->query('SELECT * FROM areas ORDER BY name')->fetchAll();
    }

    public static function propertyTypes(): array
    {
        return Database::connection()->query('SELECT * FROM property_types ORDER BY name')->fetchAll();
    }

    public static function features(): array
    {
        return Database::connection()->query('SELECT * FROM features ORDER BY category, name')->fetchAll();
    }
}
