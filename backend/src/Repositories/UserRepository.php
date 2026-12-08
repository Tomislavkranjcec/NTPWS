<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Support\Str;

final class UserRepository
{
    private const SELECT = 'SELECT u.id, u.email, u.password_hash, u.first_name, u.last_name, u.neighborhood, u.department, u.email_notifications,
                                   u.is_active, u.points, u.created_at, u.updated_at, u.last_login_at,
                                   r.id AS role_id, r.code AS role, r.name AS role_name
                            FROM users u JOIN roles r ON r.id = u.role_id';

    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetch(self::SELECT . ' WHERE u.id = :id', ['id' => $id]);
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->fetch(self::SELECT . ' WHERE u.email = :email', ['email' => $email]);
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return (bool) $this->db->fetchValue(
            'SELECT 1 FROM users WHERE email = :e AND id <> :id',
            ['e' => $email, 'id' => $exceptId ?? 0]
        );
    }

    public function create(string $email, string $passwordHash, string $firstName, string $lastName, ?string $neighborhood, string $roleCode = 'korisnik'): int
    {
        return $this->db->insert(
            'INSERT INTO users (role_id, email, password_hash, first_name, last_name, neighborhood)
             VALUES ((SELECT id FROM roles WHERE code = :role), :e, :p, :f, :l, :n)',
            ['role' => $roleCode, 'e' => $email, 'p' => $passwordHash, 'f' => $firstName, 'l' => $lastName, 'n' => $neighborhood]
        );
    }

    public function updateProfile(int $id, string $firstName, string $lastName, ?string $neighborhood): void
    {
        $this->db->execute(
            'UPDATE users SET first_name = :f, last_name = :l, neighborhood = :n WHERE id = :id',
            ['f' => $firstName, 'l' => $lastName, 'n' => $neighborhood, 'id' => $id]
        );
    }

    public function updatePassword(int $id, string $hash): void
    {
        $this->db->execute('UPDATE users SET password_hash = :p WHERE id = :id', ['p' => $hash, 'id' => $id]);
    }

    public function touchLogin(int $id): void
    {
        $this->db->execute('UPDATE users SET last_login_at = NOW() WHERE id = :id', ['id' => $id]);
    }

    public function addPoints(int $id, int $points): void
    {
        $this->db->execute('UPDATE users SET points = points + :p WHERE id = :id', ['p' => $points, 'id' => $id]);
    }

    public function search(?string $q, ?string $role, ?bool $active, int $limit, int $offset): array
    {
        [$where, $params] = $this->filters($q, $role, $active);
        $params['lim'] = $limit;
        $params['off'] = $offset;
        return $this->db->fetchAll(
            self::SELECT . $where . ' ORDER BY u.created_at DESC, u.id DESC LIMIT :lim OFFSET :off',
            $params
        );
    }

    public function count(?string $q, ?string $role, ?bool $active): int
    {
        [$where, $params] = $this->filters($q, $role, $active);
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id' . $where, $params);
    }

    private function filters(?string $q, ?string $role, ?bool $active): array
    {
        $conditions = [];
        $params = [];
        if ($q !== null && $q !== '') {
            $conditions[] = '(u.email LIKE :q1 OR u.first_name LIKE :q2 OR u.last_name LIKE :q3)';
            $like = Str::like($q);
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if ($role !== null && $role !== '') {
            $conditions[] = 'r.code = :role';
            $params['role'] = $role;
        }
        if ($active !== null) {
            $conditions[] = 'u.is_active = :active';
            $params['active'] = $active ? 1 : 0;
        }
        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    public function setRole(int $id, int $roleId): void
    {
        $this->db->execute('UPDATE users SET role_id = :r WHERE id = :id', ['r' => $roleId, 'id' => $id]);
    }

    public function setDepartment(int $id, ?string $department): void
    {
        $this->db->execute('UPDATE users SET department = :d WHERE id = :id', ['d' => $department ?: null, 'id' => $id]);
    }

    public function setEmailNotifications(int $id, bool $on): void
    {
        $this->db->execute('UPDATE users SET email_notifications = :n WHERE id = :id', ['n' => $on ? 1 : 0, 'id' => $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->execute('UPDATE users SET is_active = :a WHERE id = :id', ['a' => $active ? 1 : 0, 'id' => $id]);
    }

    public function roles(): array
    {
        return $this->db->fetchAll('SELECT id, code, name, description FROM roles ORDER BY id');
    }

    public function roleById(int $id): ?array
    {
        return $this->db->fetch('SELECT id, code, name FROM roles WHERE id = :id', ['id' => $id]);
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->db->fetchValue(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'administrator' AND u.is_active = 1"
        );
    }

    /** Ljestvica najaktivnijih građana (bodovi za prijave i riješene probleme). */
    public function leaderboard(int $limit = 10): array
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.first_name, u.last_name, u.neighborhood, u.points,
                    (SELECT COUNT(*) FROM reports rp WHERE rp.user_id = u.id AND rp.is_anonymous = 0) AS reports_count
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.is_active = 1 AND r.code = 'korisnik' AND u.points > 0
             ORDER BY u.points DESC, u.id ASC LIMIT :lim",
            ['lim' => $limit]
        );
    }

    /** Javno sigurna reprezentacija (bez lozinke). */
    public static function toPublic(array $u, bool $includeEmail = true): array
    {
        $out = [
            'id'           => (int) $u['id'],
            'firstName'    => $u['first_name'],
            'lastName'     => $u['last_name'],
            'displayName'  => self::displayName($u),
            'neighborhood' => $u['neighborhood'],
            'department'   => $u['department'] ?? null,
            'emailNotifications' => (bool) ($u['email_notifications'] ?? 1),
            'role'         => $u['role'],
            'roleName'     => $u['role_name'],
            'roleId'       => (int) $u['role_id'],
            'isActive'     => (bool) $u['is_active'],
            'points'       => (int) $u['points'],
            'createdAt'    => self::iso($u['created_at']),
            'lastLoginAt'  => self::iso($u['last_login_at']),
        ];
        if ($includeEmail) {
            $out['email'] = $u['email'];
        }
        return $out;
    }

    /** "Ana K." – javno se ne prikazuje puno prezime građana. */
    public static function displayName(array $u): string
    {
        return trim($u['first_name'] . ' ' . mb_substr((string) $u['last_name'], 0, 1) . '.');
    }

    public static function iso(?string $date): ?string
    {
        return $date === null ? null : date(DATE_ATOM, strtotime($date));
    }
}
