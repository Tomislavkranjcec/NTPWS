<?php
declare(strict_types=1);

namespace App\Support;

final class Str
{
    private const MAP = [
        'č' => 'c', 'ć' => 'c', 'ž' => 'z', 'š' => 's', 'đ' => 'dj',
        'Č' => 'c', 'Ć' => 'c', 'Ž' => 'z', 'Š' => 's', 'Đ' => 'dj',
    ];

    public static function slug(string $text, int $max = 200): string
    {
        $text = strtr($text, self::MAP);
        $text = mb_strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        $text = trim($text, '-');
        $text = substr($text, 0, $max);
        return rtrim($text, '-') ?: 'stavka';
    }

    /** Escape za LIKE upite (%, _ i \ se tretiraju doslovno). */
    public static function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }

    public static function excerpt(string $text, int $length = 160): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (mb_strlen($text) <= $length) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $length - 1)) . '…';
    }
}
