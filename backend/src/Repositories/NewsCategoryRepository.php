<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

final class NewsCategoryRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    /** Sve kategorije s brojem objavljenih (javno) i ukupnih vijesti. */
    public function all(): array
    {
        return $this->db->fetchAll(
            "SELECT c.id, c.name, c.slug, c.description, c.created_at, c.updated_at,
                    SUM(n.status = 'published' AND n.published_at <= NOW()) AS published_count,
                    COUNT(n.id) AS total_count
             FROM news_categories c
             LEFT JOIN news n ON n.category_id = c.id
             GROUP BY c.id ORDER BY c.name"
        );
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM news_categories WHERE id = :id', ['id' => $id]);
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetch('SELECT * FROM news_categories WHERE slug = :s', ['s' => $slug]);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM news_categories WHERE name = :n AND id <> :id', ['n' => $name, 'id' => $exceptId ?? 0]);
    }

    public function slugTaken(string $slug, ?int $exceptId = null): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM news_categories WHERE slug = :s AND id <> :id', ['s' => $slug, 'id' => $exceptId ?? 0]);
    }

    public function create(string $name, string $slug, string $description): int
    {
        return $this->db->insert(
            'INSERT INTO news_categories (name, slug, description) VALUES (:n, :s, :d)',
            ['n' => $name, 's' => $slug, 'd' => $description]
        );
    }

    public function update(int $id, string $name, string $slug, string $description): void
    {
        $this->db->execute(
            'UPDATE news_categories SET name = :n, slug = :s, description = :d WHERE id = :id',
            ['n' => $name, 's' => $slug, 'd' => $description, 'id' => $id]
        );
    }

    public function newsCount(int $id): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM news WHERE category_id = :id', ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM news_categories WHERE id = :id', ['id' => $id]);
    }

    public static function toPublic(array $c, bool $withTotals = false): array
    {
        $out = [
            'id'          => (int) $c['id'],
            'name'        => $c['name'],
            'slug'        => $c['slug'],
            'description' => $c['description'],
        ];
        if (array_key_exists('published_count', $c)) {
            $out['newsCount'] = (int) $c['published_count'];
        }
        if ($withTotals && array_key_exists('total_count', $c)) {
            $out['totalCount'] = (int) $c['total_count'];
            $out['updatedAt'] = UserRepository::iso($c['updated_at']);
        }
        return $out;
    }
}
