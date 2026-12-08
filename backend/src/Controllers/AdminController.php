<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Permissions;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\NewsRepository;
use App\Repositories\UserRepository;
use App\Support\Paginator;

final class AdminController
{
    /** GET /api/v1/admin/pregled – sažetak za nadzornu ploču, prilagođen ulozi */
    public function dashboard(Request $request): Response
    {
        $user = Auth::requirePermission('admin.access');
        $db = Database::get();
        $data = ['role' => $user['role']];

        if (Permissions::allows($user, 'reports.manage')) {
            $data['reports'] = [
                'new'        => (int) $db->fetchValue("SELECT COUNT(*) FROM reports WHERE status = 'nova'"),
                'inProgress' => (int) $db->fetchValue("SELECT COUNT(*) FROM reports WHERE status IN ('potvrdena','u_tijeku')"),
                'urgent'     => (int) $db->fetchValue("SELECT COUNT(*) FROM reports WHERE priority = 'hitna' AND status IN ('nova','potvrdena','u_tijeku')"),
                'assignedToMe' => (int) $db->fetchValue("SELECT COUNT(*) FROM reports WHERE assigned_to = :u AND status IN ('nova','potvrdena','u_tijeku')", ['u' => (int) $user['id']]),
                // prijave starije od 7 dana koje još nisu riješene
                'overdue'    => (int) $db->fetchValue("SELECT COUNT(*) FROM reports WHERE status IN ('nova','potvrdena','u_tijeku') AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"),
            ];
            // usmjeravanje: otvorene prijave iz kategorija za koje je nadležna služba referenta
            if (!empty($user['department'])) {
                $data['reports']['department'] = $user['department'];
                $data['reports']['myDepartment'] = (int) $db->fetchValue(
                    "SELECT COUNT(*) FROM reports r JOIN report_categories c ON c.id = r.category_id
                     WHERE c.department = :d AND r.status IN ('nova','potvrdena','u_tijeku')",
                    ['d' => $user['department']]
                );
            }
        }
        if (Permissions::allows($user, 'news.edit_own')) {
            $authorId = Permissions::allows($user, 'news.edit_any') ? null : (int) $user['id'];
            $data['news'] = (new NewsRepository())->statusCounts($authorId);
        }
        if (Permissions::allows($user, 'users.manage')) {
            $data['users'] = [
                'total'    => (int) $db->fetchValue('SELECT COUNT(*) FROM users'),
                'inactive' => (int) $db->fetchValue('SELECT COUNT(*) FROM users WHERE is_active = 0'),
                'newLast7Days' => (int) $db->fetchValue('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'),
            ];
        }
        return Response::data($data);
    }

    /** GET /api/v1/admin/referenti – popis za dodjelu prijava */
    public function officers(Request $request): Response
    {
        Auth::requirePermission('reports.manage');
        $rows = Database::get()->fetchAll(
            "SELECT u.id, u.first_name, u.last_name, u.department, r.code AS role FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND r.code IN ('referent','administrator') ORDER BY u.last_name, u.first_name"
        );
        return Response::data(array_map(static fn (array $u) => [
            'id' => (int) $u['id'], 'name' => trim($u['first_name'] . ' ' . $u['last_name']), 'role' => $u['role'],
            'department' => $u['department'],
        ], $rows));
    }

    /** GET /api/v1/admin/aktivnosti?page= – zapisnik aktivnosti */
    public function activity(Request $request): Response
    {
        Auth::requirePermission('activity.view');
        $p = new Paginator($request, 25, 100);
        $db = Database::get();
        $rows = $db->fetchAll(
            'SELECT a.*, u.first_name, u.last_name, u.email FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.created_at DESC, a.id DESC LIMIT :lim OFFSET :off',
            ['lim' => $p->perPage, 'off' => $p->offset]
        );
        $total = (int) $db->fetchValue('SELECT COUNT(*) FROM activity_log');
        return Response::data(array_map(static fn (array $a) => [
            'id' => (int) $a['id'],
            'user' => $a['user_id'] ? ['id' => (int) $a['user_id'], 'name' => trim($a['first_name'] . ' ' . $a['last_name']), 'email' => $a['email']] : null,
            'action' => $a['action'], 'entityType' => $a['entity_type'], 'entityId' => $a['entity_id'] ? (int) $a['entity_id'] : null,
            'details' => $a['details'], 'ip' => $a['ip_address'], 'createdAt' => UserRepository::iso($a['created_at']),
        ], $rows), 200, $p->meta($total));
    }
}
