<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class ReportCategoryRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    public function all(bool $onlyActive = false): array
    {
        return $this->db->fetchAll(
            "SELECT c.*, COUNT(r.id) AS reports_count,
                    SUM(r.status IN ('nova','potvrdena','u_tijeku')) AS open_count
             FROM report_categories c
             LEFT JOIN reports r ON r.category_id = c.id
             WHERE (:only = 0 OR c.is_active = 1)
             GROUP BY c.id ORDER BY c.name",
            ['only' => $onlyActive ? 1 : 0]
        );
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM report_categories WHERE id = :id', ['id' => $id]);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM report_categories WHERE name = :n AND id <> :id', ['n' => $name, 'id' => $exceptId ?? 0]);
    }

    public function slugTaken(string $slug, ?int $exceptId = null): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM report_categories WHERE slug = :s AND id <> :id', ['s' => $slug, 'id' => $exceptId ?? 0]);
    }

    public function create(array $d): int
    {
        return $this->db->insert(
            'INSERT INTO report_categories (name, slug, description, color, icon, department, department_email, is_active)
             VALUES (:n, :s, :d, :c, :i, :dep, :dmail, :a)',
            ['n' => $d['name'], 's' => $d['slug'], 'd' => $d['description'], 'c' => $d['color'], 'i' => $d['icon'], 'dep' => $d['department'],
             'dmail' => $d['department_email'], 'a' => $d['is_active'] ? 1 : 0]
        );
    }

    public function update(int $id, array $d): void
    {
        $this->db->execute(
            'UPDATE report_categories SET name = :n, slug = :s, description = :d, color = :c, icon = :i, department = :dep,
                    department_email = :dmail, is_active = :a WHERE id = :id',
            ['n' => $d['name'], 's' => $d['slug'], 'd' => $d['description'], 'c' => $d['color'], 'i' => $d['icon'], 'dep' => $d['department'],
             'dmail' => $d['department_email'], 'a' => $d['is_active'] ? 1 : 0, 'id' => $id]
        );
    }

    public function reportsCount(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM reports WHERE category_id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM report_categories WHERE id = :id', ['id' => $id]);
    }

    /** Adresa službe vidljiva je samo administratoru ($withPrivate). */
    public static function toPublic(array $c, bool $withPrivate = false): array
    {
        $out = [
            'id'          => (int) $c['id'],
            'name'        => $c['name'],
            'slug'        => $c['slug'],
            'description' => $c['description'],
            'color'       => $c['color'],
            'icon'        => $c['icon'],
            'department'  => $c['department'],
            'isActive'    => (bool) $c['is_active'],
        ];
        if ($withPrivate) {
            $out['departmentEmail'] = $c['department_email'] ?? null;
        }
        if (array_key_exists('reports_count', $c)) {
            $out['reportsCount'] = (int) $c['reports_count'];
            $out['openCount'] = (int) $c['open_count'];
        }
        return $out;
    }
}
