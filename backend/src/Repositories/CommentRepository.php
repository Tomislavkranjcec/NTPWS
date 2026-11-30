<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class CommentRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    public function forReport(int $reportId, bool $includeHidden): array
    {
        return $this->db->fetchAll(
            'SELECT rc.*, u.first_name, u.last_name, ro.code AS role
             FROM report_comments rc JOIN users u ON u.id = rc.user_id JOIN roles ro ON ro.id = u.role_id
             WHERE rc.report_id = :r AND (:all = 1 OR rc.is_hidden = 0)
             ORDER BY rc.created_at ASC, rc.id ASC',
            ['r' => $reportId, 'all' => $includeHidden ? 1 : 0]
        );
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch(
            'SELECT rc.*, u.first_name, u.last_name, ro.code AS role
             FROM report_comments rc JOIN users u ON u.id = rc.user_id JOIN roles ro ON ro.id = u.role_id
             WHERE rc.id = :id',
            ['id' => $id]
        );
    }

    public function create(int $reportId, int $userId, string $body, bool $official): int
    {
        return $this->db->insert(
            'INSERT INTO report_comments (report_id, user_id, body, is_official) VALUES (:r, :u, :b, :o)',
            ['r' => $reportId, 'u' => $userId, 'b' => $body, 'o' => $official ? 1 : 0]
        );
    }

    public function setHidden(int $id, bool $hidden): void
    {
        $this->db->execute('UPDATE report_comments SET is_hidden = :h WHERE id = :id', ['h' => $hidden ? 1 : 0, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM report_comments WHERE id = :id', ['id' => $id]);
    }

    public static function toPublic(array $c, ?array $viewer): array
    {
        $staff = in_array($c['role'], ['referent', 'administrator'], true);
        return [
            'id'         => (int) $c['id'],
            'body'       => $c['body'],
            'isOfficial' => (bool) $c['is_official'],
            'isHidden'   => (bool) $c['is_hidden'],
            'author'     => [
                'id'      => (int) $c['user_id'],
                // službenici se potpisuju punim imenom, građani skraćeno
                'name'    => $staff ? trim($c['first_name'] . ' ' . $c['last_name']) : trim($c['first_name'] . ' ' . mb_substr((string) $c['last_name'], 0, 1) . '.'),
                'isStaff' => $staff,
            ],
            'isMine'     => $viewer !== null && (int) $viewer['id'] === (int) $c['user_id'],
            'createdAt'  => UserRepository::iso($c['created_at']),
        ];
    }
}
