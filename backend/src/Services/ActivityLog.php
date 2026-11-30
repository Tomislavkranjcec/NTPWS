<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/** Zapisnik administratorskih i uredničkih aktivnosti. */
final class ActivityLog
{
    public static function record(string $action, string $entityType, ?int $entityId = null, string $details = ''): void
    {
        $user = Auth::user();
        Database::get()->execute(
            'INSERT INTO activity_log (user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (:u, :a, :t, :e, :d, :ip)',
            [
                'u'  => $user['id'] ?? null,
                'a'  => $action,
                't'  => $entityType,
                'e'  => $entityId,
                'd'  => mb_substr($details, 0, 1000),
                'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            ]
        );
    }
}
