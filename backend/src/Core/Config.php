<?php
declare(strict_types=1);

namespace App\Core;

/** Jednostavan spremnik konfiguracije s dohvatom po točkastom ključu ("db.host"). */
final class Config
{
    private static array $values = [];

    public static function load(array $values): void
    {
        self::$values = $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $current = self::$values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($current) || !array_key_exists($part, $current)) {
                return $default;
            }
            $current = $current[$part];
        }
        return $current;
    }

    /** Samo za testove. */
    public static function set(string $key, mixed $value): void
    {
        $parts = explode('.', $key);
        $ref = &self::$values;
        foreach ($parts as $part) {
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = $ref[$part] ?? [];
            }
            $ref = &$ref[$part];
        }
        $ref = $value;
    }
}
