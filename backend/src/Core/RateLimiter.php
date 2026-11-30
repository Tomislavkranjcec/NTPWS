<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Ograničavanje broja pokušaja u vremenskom prozoru (fixed window), spremljeno u bazi.
 * Koristi se za prijavu (brute force), registraciju i slanje novih prijava problema.
 */
final class RateLimiter
{
    public static function hit(string $name, string $identity, int $maxHits, int $windowSeconds): void
    {
        $db = Database::get();
        $bucket = hash('sha256', $name . '|' . $identity);
        $now = date('Y-m-d H:i:s');
        $row = $db->fetch('SELECT window_start, hits FROM rate_limits WHERE bucket = :b', ['b' => $bucket]);

        if ($row === null || strtotime($row['window_start']) + $windowSeconds <= time()) {
            $db->execute(
                'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (:b, :w, 1)
                 ON DUPLICATE KEY UPDATE window_start = VALUES(window_start), hits = 1',
                ['b' => $bucket, 'w' => $now]
            );
            return;
        }
        if ((int) $row['hits'] >= $maxHits) {
            throw HttpException::tooManyRequests();
        }
        $db->execute('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = :b', ['b' => $bucket]);
    }

    public static function clear(string $name, string $identity): void
    {
        Database::get()->execute('DELETE FROM rate_limits WHERE bucket = :b', ['b' => hash('sha256', $name . '|' . $identity)]);
    }
}
