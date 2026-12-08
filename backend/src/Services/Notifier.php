<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Obavijesti unutar aplikacije za korisnike koji prate prijavu. */
final class Notifier
{
    /** Obavještava sve pratitelje prijave osim korisnika koji je izazvao događaj. */
    public static function reportFollowers(int $reportId, string $type, string $message, ?int $exceptUserId = null): void
    {
        Database::get()->execute(
            'INSERT INTO notifications (user_id, report_id, type, message)
             SELECT s.user_id, s.report_id, :t, :m FROM report_subscriptions s
             WHERE s.report_id = :r AND (:ex IS NULL OR s.user_id <> :ex2)',
            ['t' => $type, 'm' => mb_substr($message, 0, 255), 'r' => $reportId, 'ex' => $exceptUserId, 'ex2' => $exceptUserId]
        );
    }

    /** Nova prijava: obavijest svim aktivnim referentima čija je služba nadležna za kategoriju. */
    public static function department(string $department, int $reportId, string $message): int
    {
        if ($department === '') {
            return 0;
        }
        return Database::get()->execute(
            "INSERT INTO notifications (user_id, report_id, type, message)
             SELECT u.id, :r, 'new_report', :m FROM users u JOIN roles ro ON ro.id = u.role_id
             WHERE ro.code = 'referent' AND u.is_active = 1 AND u.department = :d",
            ['r' => $reportId, 'm' => mb_substr($message, 0, 255), 'd' => $department]
        );
    }

    public static function user(int $userId, string $type, string $message, ?int $reportId = null): void
    {
        Database::get()->execute(
            'INSERT INTO notifications (user_id, report_id, type, message) VALUES (:u, :r, :t, :m)',
            ['u' => $userId, 'r' => $reportId, 't' => $type, 'm' => mb_substr($message, 0, 255)]
        );
    }
}
