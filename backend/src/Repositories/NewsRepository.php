<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\ImageStorage;
use App\Support\HtmlSanitizer;
use App\Support\Str;

final class NewsRepository
{
    private const SELECT = "SELECT n.*, c.name AS category_name, c.slug AS category_slug,
                                   a.first_name AS author_first, a.last_name AS author_last,
                                   ub.first_name AS editor_first, ub.last_name AS editor_last,
                                   i.stored_name AS image_name, i.width AS image_width, i.height AS image_height
                            FROM news n
                            JOIN news_categories c ON c.id = n.category_id
                            JOIN users a ON a.id = n.author_id
                            LEFT JOIN users ub ON ub.id = n.updated_by
                            LEFT JOIN images i ON i.id = n.image_id";

    /** Uvjet koji JEDINI određuje što je javno vidljivo (web i API). */
    public const PUBLIC_CONDITION = "n.status = 'published' AND n.published_at IS NOT NULL AND n.published_at <= NOW()";

    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    /**
     * @param array{q?:?string,category?:?string,status?:?string,authorId?:?int,public?:bool,featured?:bool} $f
     */
    public function search(array $f, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($f);
        $params['lim'] = $limit;
        $params['off'] = $offset;
        $order = !empty($f['public'])
            ? 'n.published_at DESC, n.id DESC'
            : 'n.updated_at DESC, n.id DESC';
        return $this->db->fetchAll(self::SELECT . $where . " ORDER BY {$order} LIMIT :lim OFFSET :off", $params);
    }

    public function count(array $f): int
    {
        [$where, $params] = $this->where($f);
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM news n JOIN news_categories c ON c.id = n.category_id' . $where,
            $params
        );
    }

    private function where(array $f): array
    {
        $conditions = [];
        $params = [];
        if (!empty($f['public'])) {
            $conditions[] = self::PUBLIC_CONDITION;
        }
        if (!empty($f['featured'])) {
            $conditions[] = 'n.is_featured = 1';
        }
        if (!empty($f['q'])) {
            $conditions[] = '(n.title LIKE :q1 OR n.summary LIKE :q2 OR n.content LIKE :q3)';
            $like = Str::like($f['q']);
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if (!empty($f['category'])) {
            if (ctype_digit((string) $f['category'])) {
                $conditions[] = 'c.id = :cat';
                $params['cat'] = (int) $f['category'];
            } else {
                $conditions[] = 'c.slug = :cat';
                $params['cat'] = (string) $f['category'];
            }
        }
        if (!empty($f['status'])) {
            $conditions[] = 'n.status = :status';
            $params['status'] = $f['status'];
        }
        if (!empty($f['authorId'])) {
            $conditions[] = 'n.author_id = :author';
            $params['author'] = (int) $f['authorId'];
        }
        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch(self::SELECT . ' WHERE n.id = :id', ['id' => $id]);
    }

    public function findPublic(string $idOrSlug): ?array
    {
        if (ctype_digit($idOrSlug)) {
            return $this->db->fetch(self::SELECT . ' WHERE n.id = :id AND ' . self::PUBLIC_CONDITION, ['id' => (int) $idOrSlug]);
        }
        return $this->db->fetch(self::SELECT . ' WHERE n.slug = :s AND ' . self::PUBLIC_CONDITION, ['s' => $idOrSlug]);
    }

    public function related(int $newsId, int $categoryId, int $limit = 3): array
    {
        return $this->db->fetchAll(
            self::SELECT . ' WHERE ' . self::PUBLIC_CONDITION . ' AND n.category_id = :c AND n.id <> :id
             ORDER BY n.published_at DESC LIMIT :lim',
            ['c' => $categoryId, 'id' => $newsId, 'lim' => $limit]
        );
    }

    public function uniqueSlug(string $title, ?int $exceptId = null): string
    {
        $base = Str::slug($title, 200);
        $slug = $base;
        $i = 2;
        while ($this->db->fetchValue('SELECT 1 FROM news WHERE slug = :s AND id <> :id', ['s' => $slug, 'id' => $exceptId ?? 0])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public function create(array $d): int
    {
        return $this->db->insert(
            'INSERT INTO news (category_id, author_id, title, slug, summary, content, status, is_featured, published_at)
             VALUES (:c, :a, :t, :s, :su, :co, :st, :f, :p)',
            [
                'c' => $d['category_id'], 'a' => $d['author_id'], 't' => $d['title'], 's' => $d['slug'],
                'su' => $d['summary'], 'co' => $d['content'], 'st' => $d['status'], 'f' => $d['is_featured'] ? 1 : 0,
                'p' => $d['published_at'],
            ]
        );
    }

    public function update(int $id, array $fields, int $editorId): void
    {
        $allowed = ['category_id', 'title', 'slug', 'summary', 'content', 'status', 'is_featured', 'published_at', 'image_id'];
        $set = [];
        $params = ['id' => $id, 'editor' => $editorId];
        foreach ($fields as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }
            $set[] = "{$column} = :{$column}";
            $params[$column] = is_bool($value) ? ($value ? 1 : 0) : $value;
        }
        $set[] = 'updated_by = :editor';
        $set[] = 'updated_at = NOW()';
        $this->db->execute('UPDATE news SET ' . implode(', ', $set) . ' WHERE id = :id', $params);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM news WHERE id = :id', ['id' => $id]);
    }

    public function statusCounts(?int $authorId = null): array
    {
        $rows = $this->db->fetchAll(
            'SELECT status, COUNT(*) AS cnt FROM news WHERE (:a IS NULL OR author_id = :a2) GROUP BY status',
            ['a' => $authorId, 'a2' => $authorId]
        );
        $out = ['draft' => 0, 'published' => 0, 'withdrawn' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['cnt'];
        }
        return $out;
    }

    public static function toPublic(array $n, bool $full = true, bool $admin = false): array
    {
        $out = [
            'id'          => (int) $n['id'],
            'title'       => $n['title'],
            'slug'        => $n['slug'],
            'summary'     => $n['summary'],
            'category'    => ['id' => (int) $n['category_id'], 'name' => $n['category_name'], 'slug' => $n['category_slug']],
            'author'      => ['id' => (int) $n['author_id'], 'name' => trim($n['author_first'] . ' ' . $n['author_last'])],
            'image'       => $n['image_name'] ? [
                'url' => ImageStorage::url($n['image_name']), 'width' => (int) $n['image_width'], 'height' => (int) $n['image_height'],
            ] : null,
            'isFeatured'  => (bool) $n['is_featured'],
            'publishedAt' => UserRepository::iso($n['published_at']),
            'readingMinutes' => max(1, (int) round(str_word_count(HtmlSanitizer::toText($n['content'])) / 200)),
        ];
        if ($full) {
            $out['content'] = $n['content'];
        }
        if ($admin) {
            $out['status'] = $n['status'];
            $out['createdAt'] = UserRepository::iso($n['created_at']);
            $out['updatedAt'] = UserRepository::iso($n['updated_at']);
            $out['updatedBy'] = $n['editor_first'] ? trim($n['editor_first'] . ' ' . $n['editor_last']) : null;
        }
        return $out;
    }
}
