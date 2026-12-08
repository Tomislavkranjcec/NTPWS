<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Services\ActivityLog;
use App\Support\Paginator;

/** Administracija korisnika – samo administrator. */
final class UserController
{
    private UserRepository $users;

    public function __construct()
    {
        $this->users = new UserRepository();
    }

    /** GET /api/v1/korisnici?q=&uloga=&aktivan=&page= */
    public function index(Request $request): Response
    {
        Auth::requirePermission('users.manage');
        $p = new Paginator($request, 20, 100);
        $q = trim((string) $request->query('q', '')) ?: null;
        $role = $request->query('uloga');
        $activeParam = $request->query('aktivan');
        $active = $activeParam === '1' ? true : ($activeParam === '0' ? false : null);

        $rows = $this->users->search($q, $role, $active, $p->perPage, $p->offset);
        return Response::data(
            array_map(static fn (array $u) => UserRepository::toPublic($u), $rows),
            200,
            $p->meta($this->users->count($q, $role, $active))
        );
    }

    /** GET /api/v1/uloge */
    public function roles(Request $request): Response
    {
        Auth::requirePermission('users.manage');
        return Response::data(array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'description' => $r['description'],
        ], $this->users->roles()));
    }

    /** PATCH /api/v1/korisnici/{id}  { roleId?, isActive? } */
    public function update(Request $request): Response
    {
        $admin = Auth::requirePermission('users.manage');
        $id = $request->intParam('id');
        $target = $this->users->findById($id) ?? throw HttpException::notFound('Korisnik ne postoji.');

        $v = new Validator($request->json());
        $v->onlyAllowed(['roleId', 'isActive', 'department']);
        $roleId = $v->has('roleId') ? $v->int('roleId', 'Uloga', 1, 255) : null;
        $isActive = $v->has('isActive') ? $v->bool('isActive', 'Aktivan') : null;
        $hasDepartment = $v->has('department');
        $department = $hasDepartment ? ($v->string('department', 'Služba', 0, 120, required: false) ?? '') : null;
        $v->throwIfFailed();

        if ($roleId === null && $isActive === null && !$hasDepartment) {
            throw HttpException::badRequest('Nema polja za izmjenu.');
        }
        $role = null;
        if ($roleId !== null) {
            $role = $this->users->roleById($roleId) ?? throw HttpException::validation(['roleId' => 'Uloga ne postoji.']);
        }

        $isSelf = (int) $admin['id'] === $id;
        if ($isSelf && ($isActive === false || ($role !== null && $role['code'] !== 'administrator'))) {
            throw HttpException::conflict('Ne možete deaktivirati vlastiti račun niti sebi ukloniti administratorsku ulogu.');
        }

        Database::get()->transaction(function () use ($target, $role, $isActive, $id, $hasDepartment, $department): void {
            if ($hasDepartment && ($department ?: null) !== ($target['department'] ?? null)) {
                $this->users->setDepartment($id, $department);
                ActivityLog::record('user.department', 'user', $id, "{$target['email']}: " . ($department ?: '—'));
            }
            $removesAdmin = $target['role'] === 'administrator' && $target['is_active']
                && (($role !== null && $role['code'] !== 'administrator') || $isActive === false);
            if ($removesAdmin && $this->users->countActiveAdmins() <= 1) {
                throw HttpException::conflict('Sustav mora imati barem jednog aktivnog administratora.');
            }
            if ($role !== null && $role['code'] !== $target['role']) {
                $this->users->setRole($id, (int) $role['id']);
                ActivityLog::record('user.role_change', 'user', $id, "{$target['email']}: {$target['role']} -> {$role['code']}");
            }
            if ($isActive !== null && $isActive !== (bool) $target['is_active']) {
                $this->users->setActive($id, $isActive);
                ActivityLog::record($isActive ? 'user.activate' : 'user.deactivate', 'user', $id, $target['email']);
            }
        });

        return Response::data(UserRepository::toPublic($this->users->findById($id)));
    }

    /** GET /api/v1/ljestvica – javna ljestvica aktivnih građana (gamifikacija) */
    public function leaderboard(Request $request): Response
    {
        return Response::data(array_map(static fn (array $u) => [
            'id'           => (int) $u['id'],
            'name'         => UserRepository::displayName($u),
            'neighborhood' => $u['neighborhood'],
            'points'       => (int) $u['points'],
            'reportsCount' => (int) $u['reports_count'],
            'badge'        => self::badge((int) $u['points']),
        ], $this->users->leaderboard(10)));
    }

    public static function badge(int $points): array
    {
        return match (true) {
            $points >= 200 => ['code' => 'cuvar', 'name' => 'Čuvar grada', 'icon' => '🏆'],
            $points >= 100 => ['code' => 'heroj', 'name' => 'Heroj kvarta', 'icon' => '🦸'],
            $points >= 40  => ['code' => 'aktivist', 'name' => 'Aktivni građanin', 'icon' => '⭐'],
            $points >= 10  => ['code' => 'susjed', 'name' => 'Brižni susjed', 'icon' => '🏡'],
            default        => ['code' => 'pocetnik', 'name' => 'Početnik', 'icon' => '🌱'],
        };
    }
}
