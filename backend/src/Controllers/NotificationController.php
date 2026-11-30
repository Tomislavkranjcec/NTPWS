<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;

/** Obavijesti unutar aplikacije za prijavljenog korisnika. */
final class NotificationController
{
    /** GET /api/v1/notifikacije */
    public function index(Request $request): Response
    {
        $user = Auth::require();
        $db = Database::get();
        $rows = $db->fetchAll(
            'SELECT id, report_id, type, message, is_read, created_at FROM notifications
             WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT 30',
            ['u' => (int) $user['id']]
        );
        $unread = (int) $db->fetchValue('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0', ['u' => (int) $user['id']]);
        return Response::data(array_map(static fn (array $n) => [
            'id' => (int) $n['id'], 'reportId' => $n['report_id'] ? (int) $n['report_id'] : null,
            'type' => $n['type'], 'message' => $n['message'], 'isRead' => (bool) $n['is_read'],
            'createdAt' => UserRepository::iso($n['created_at']),
        ], $rows), 200, ['unread' => $unread]);
    }

    /** PATCH /api/v1/notifikacije/{id} – označi pročitanim (samo vlastite) */
    public function markRead(Request $request): Response
    {
        $user = Auth::require();
        $affected = Database::get()->execute(
            'UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :u',
            ['id' => $request->intParam('id'), 'u' => (int) $user['id']]
        );
        if ($affected === 0 && !Database::get()->fetchValue('SELECT 1 FROM notifications WHERE id = :id AND user_id = :u', ['id' => $request->intParam('id'), 'u' => (int) $user['id']])) {
            throw HttpException::notFound('Obavijest ne postoji.');
        }
        return Response::noContent();
    }

    /** POST /api/v1/notifikacije/procitaj-sve */
    public function markAllRead(Request $request): Response
    {
        $user = Auth::require();
        Database::get()->execute('UPDATE notifications SET is_read = 1 WHERE user_id = :u AND is_read = 0', ['u' => (int) $user['id']]);
        return Response::noContent();
    }
}
