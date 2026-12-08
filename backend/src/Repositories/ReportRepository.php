<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\ImageStorage;
use App\Support\Str;

final class ReportRepository
{
    public const STATUSES = ['nova', 'potvrdena', 'u_tijeku', 'rijesena', 'odbijena'];
    public const OPEN_STATUSES = ['nova', 'potvrdena', 'u_tijeku'];
    public const PRIORITIES = ['niska', 'srednja', 'visoka', 'hitna'];

    public const STATUS_LABELS = [
        'nova' => 'Nova', 'potvrdena' => 'Potvrđena', 'u_tijeku' => 'U tijeku',
        'rijesena' => 'Riješena', 'odbijena' => 'Odbijena',
    ];

    /** Dopušteni prijelazi statusa (radni tok). */
    public const TRANSITIONS = [
        'nova'      => ['potvrdena', 'u_tijeku', 'rijesena', 'odbijena'],
        'potvrdena' => ['u_tijeku', 'rijesena', 'odbijena'],
        'u_tijeku'  => ['rijesena', 'potvrdena', 'odbijena'],
        'rijesena'  => ['u_tijeku'],            // ponovno otvaranje
        'odbijena'  => ['nova', 'potvrdena'],   // ponovno razmatranje
    ];

    private const SELECT = "SELECT r.*, c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
                                   c.icon AS category_icon, c.department AS category_department, c.department_email AS category_department_email,
                                   u.first_name AS author_first, u.last_name AS author_last,
                                   au.first_name AS assignee_first, au.last_name AS assignee_last,
                                   (SELECT COUNT(*) FROM report_comments rc WHERE rc.report_id = r.id AND rc.is_hidden = 0) AS comments_count,
                                   (SELECT i.stored_name FROM report_images ri JOIN images i ON i.id = ri.image_id
                                     WHERE ri.report_id = r.id ORDER BY ri.kind = 'prijava' DESC, i.id LIMIT 1) AS thumb
                            FROM reports r
                            JOIN report_categories c ON c.id = r.category_id
                            LEFT JOIN users u ON u.id = r.user_id
                            LEFT JOIN users au ON au.id = r.assigned_to";

    private Database $db;

    public function __construct()
    {
        $this->db = Database::get();
    }

    /**
     * @param array{q?:?string,status?:?string,category?:?string,userId?:?int,assignedTo?:?int,bbox?:?array,priority?:?string} $f
     */
    public function search(array $f, string $sort, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($f);
        $order = match ($sort) {
            'oldest'   => 'r.created_at ASC, r.id ASC',
            'votes'    => 'r.votes_count DESC, r.created_at DESC',
            'priority' => "FIELD(r.priority, 'hitna','visoka','srednja','niska'), r.created_at ASC",
            'updated'  => 'r.updated_at DESC',
            default    => 'r.created_at DESC, r.id DESC',
        };
        $params['lim'] = $limit;
        $params['off'] = $offset;
        return $this->db->fetchAll(self::SELECT . $where . " ORDER BY {$order} LIMIT :lim OFFSET :off", $params);
    }

    public function count(array $f): int
    {
        [$where, $params] = $this->where($f);
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM reports r JOIN report_categories c ON c.id = r.category_id' . $where,
            $params
        );
    }

    /** Lagani popis točaka za kartu. */
    public function mapPoints(array $f, int $limit = 1500): array
    {
        [$where, $params] = $this->where($f);
        $params['lim'] = $limit;
        return $this->db->fetchAll(
            'SELECT r.id, r.title, r.status, r.priority, r.latitude, r.longitude, r.votes_count, r.created_at,
                    c.id AS category_id, c.name AS category_name, c.color AS category_color, c.icon AS category_icon
             FROM reports r JOIN report_categories c ON c.id = r.category_id' . $where .
            ' ORDER BY r.created_at DESC LIMIT :lim',
            $params
        );
    }

    private function where(array $f): array
    {
        $conditions = [];
        $params = [];
        if (!empty($f['q'])) {
            $conditions[] = '(r.title LIKE :q1 OR r.description LIKE :q2 OR r.address LIKE :q3)';
            $like = Str::like($f['q']);
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if (!empty($f['status'])) {
            $statuses = $f['status'] === 'otvorene' ? self::OPEN_STATUSES : array_intersect(explode(',', $f['status']), self::STATUSES);
            if ($statuses !== []) {
                $placeholders = [];
                foreach (array_values($statuses) as $i => $s) {
                    $placeholders[] = ":st{$i}";
                    $params["st{$i}"] = $s;
                }
                $conditions[] = 'r.status IN (' . implode(',', $placeholders) . ')';
            }
        }
        if (!empty($f['priority']) && in_array($f['priority'], self::PRIORITIES, true)) {
            $conditions[] = 'r.priority = :prio';
            $params['prio'] = $f['priority'];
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
        if (!empty($f['userId'])) {
            $conditions[] = 'r.user_id = :uid';
            $params['uid'] = (int) $f['userId'];
        }
        if (!empty($f['department'])) {
            // usmjeravanje: prijave iz kategorija za koje je nadležna služba referenta
            $conditions[] = 'c.department = :dep';
            $params['dep'] = (string) $f['department'];
        }
        if (!empty($f['assignedTo'])) {
            $conditions[] = 'r.assigned_to = :assigned';
            $params['assigned'] = (int) $f['assignedTo'];
        }
        if (!empty($f['bbox']) && count($f['bbox']) === 4) {
            [$minLng, $minLat, $maxLng, $maxLat] = $f['bbox'];
            $conditions[] = 'r.latitude BETWEEN :bminlat AND :bmaxlat AND r.longitude BETWEEN :bminlng AND :bmaxlng';
            $params += ['bminlat' => $minLat, 'bmaxlat' => $maxLat, 'bminlng' => $minLng, 'bmaxlng' => $maxLng];
        }
        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }

    public function find(int $id): ?array
    {
        return $this->db->fetch(self::SELECT . ' WHERE r.id = :id', ['id' => $id]);
    }

    /**
     * Otvorene prijave u radijusu (m) – za upozorenje o mogućem duplikatu.
     * Grubi filtar kvadratom (koristi indeks), zatim točna udaljenost haversine formulom.
     */
    public function nearby(float $lat, float $lng, int $radius, ?int $categoryId, ?int $excludeId = null, int $limit = 8): array
    {
        $dLat = $radius / 111320;
        $dLng = $radius / (111320 * max(0.01, cos(deg2rad($lat))));
        $params = [
            'lat' => $lat, 'lat2' => $lat, 'lng' => $lng,
            'minLat' => $lat - $dLat, 'maxLat' => $lat + $dLat,
            'minLng' => $lng - $dLng, 'maxLng' => $lng + $dLng,
            'radius' => $radius, 'lim' => $limit, 'ex' => $excludeId ?? 0,
        ];
        $categorySql = '';
        if ($categoryId !== null) {
            $categorySql = ' AND r.category_id = :cat';
            $params['cat'] = $categoryId;
        }
        return $this->db->fetchAll(
            "SELECT * FROM (
                SELECT r.id, r.title, r.status, r.latitude, r.longitude, r.votes_count, r.created_at, r.address,
                       c.name AS category_name, c.icon AS category_icon, c.color AS category_color,
                       6371000 * ACOS(LEAST(1, GREATEST(-1,
                           COS(RADIANS(:lat)) * COS(RADIANS(r.latitude)) * COS(RADIANS(r.longitude) - RADIANS(:lng))
                           + SIN(RADIANS(:lat2)) * SIN(RADIANS(r.latitude))))) AS distance
                FROM reports r JOIN report_categories c ON c.id = r.category_id
                WHERE r.latitude BETWEEN :minLat AND :maxLat
                  AND r.longitude BETWEEN :minLng AND :maxLng
                  AND r.status IN ('nova','potvrdena','u_tijeku')
                  AND r.id <> :ex {$categorySql}
             ) t WHERE t.distance <= :radius ORDER BY t.distance LIMIT :lim",
            $params
        );
    }

    public function create(array $d): int
    {
        return $this->db->insert(
            'INSERT INTO reports (user_id, category_id, title, description, latitude, longitude, address, address_source, priority, is_anonymous,
                                  reporter_email, reporter_name, reporter_token_hash)
             VALUES (:u, :c, :t, :d, :lat, :lng, :addr, :src, :p, :anon, :re, :rn, :rt)',
            [
                'u' => $d['user_id'], 'c' => $d['category_id'], 't' => $d['title'], 'd' => $d['description'],
                'lat' => $d['latitude'], 'lng' => $d['longitude'], 'addr' => $d['address'], 'src' => $d['address_source'],
                'p' => $d['priority'], 'anon' => $d['is_anonymous'] ? 1 : 0,
                're' => $d['reporter_email'] ?? null, 'rn' => $d['reporter_name'] ?? null, 'rt' => $d['reporter_token_hash'] ?? null,
            ]
        );
    }

    public function setReporterNotify(int $id, bool $notify): void
    {
        $this->db->execute('UPDATE reports SET reporter_notify = :n WHERE id = :id', ['n' => $notify ? 1 : 0, 'id' => $id]);
    }

    public function update(int $id, array $fields): void
    {
        $allowed = ['category_id', 'title', 'description', 'status', 'priority', 'assigned_to', 'duplicate_of',
                    'resolved_at', 'address', 'address_source', 'latitude', 'longitude'];
        $set = [];
        $params = ['id' => $id];
        foreach ($fields as $column => $value) {
            if (in_array($column, $allowed, true)) {
                $set[] = "{$column} = :{$column}";
                $params[$column] = $value;
            }
        }
        if ($set === []) {
            return;
        }
        $this->db->execute('UPDATE reports SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = :id', $params);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM reports WHERE id = :id', ['id' => $id]);
    }

    public function addHistory(int $reportId, ?string $old, string $new, string $note, ?int $userId): void
    {
        $this->db->execute(
            'INSERT INTO report_status_history (report_id, old_status, new_status, note, changed_by) VALUES (:r, :o, :n, :note, :u)',
            ['r' => $reportId, 'o' => $old, 'n' => $new, 'note' => $note, 'u' => $userId]
        );
    }

    public function history(int $reportId): array
    {
        return $this->db->fetchAll(
            'SELECT h.*, u.first_name, u.last_name, ro.code AS role
             FROM report_status_history h
             LEFT JOIN users u ON u.id = h.changed_by
             LEFT JOIN roles ro ON ro.id = u.role_id
             WHERE h.report_id = :r ORDER BY h.created_at ASC, h.id ASC',
            ['r' => $reportId]
        );
    }

    public function images(int $reportId): array
    {
        return $this->db->fetchAll(
            'SELECT i.id, i.stored_name, i.width, i.height, ri.kind FROM report_images ri
             JOIN images i ON i.id = ri.image_id WHERE ri.report_id = :r ORDER BY ri.kind, i.id',
            ['r' => $reportId]
        );
    }

    public function imageCount(int $reportId, string $kind): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM report_images WHERE report_id = :r AND kind = :k', ['r' => $reportId, 'k' => $kind]);
    }

    public function attachImage(int $reportId, int $imageId, string $kind): void
    {
        $this->db->execute('INSERT INTO report_images (report_id, image_id, kind) VALUES (:r, :i, :k)', ['r' => $reportId, 'i' => $imageId, 'k' => $kind]);
    }

    public function imageBelongs(int $reportId, int $imageId): ?array
    {
        return $this->db->fetch('SELECT * FROM report_images WHERE report_id = :r AND image_id = :i', ['r' => $reportId, 'i' => $imageId]);
    }

    public function imageIds(int $reportId): array
    {
        return array_map('intval', array_column($this->db->fetchAll('SELECT image_id FROM report_images WHERE report_id = :r', ['r' => $reportId]), 'image_id'));
    }

    // --- Glasovi i praćenje --------------------------------------------

    public function hasVoted(int $reportId, int $userId): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM report_votes WHERE report_id = :r AND user_id = :u', ['r' => $reportId, 'u' => $userId]);
    }

    public function addVote(int $reportId, int $userId): bool
    {
        $added = $this->db->execute('INSERT IGNORE INTO report_votes (report_id, user_id) VALUES (:r, :u)', ['r' => $reportId, 'u' => $userId]) > 0;
        if ($added) {
            $this->db->execute('UPDATE reports SET votes_count = votes_count + 1 WHERE id = :r', ['r' => $reportId]);
        }
        return $added;
    }

    public function removeVote(int $reportId, int $userId): bool
    {
        $removed = $this->db->execute('DELETE FROM report_votes WHERE report_id = :r AND user_id = :u', ['r' => $reportId, 'u' => $userId]) > 0;
        if ($removed) {
            $this->db->execute('UPDATE reports SET votes_count = GREATEST(votes_count - 1, 0) WHERE id = :r', ['r' => $reportId]);
        }
        return $removed;
    }

    public function isFollowing(int $reportId, int $userId): bool
    {
        return (bool) $this->db->fetchValue('SELECT 1 FROM report_subscriptions WHERE report_id = :r AND user_id = :u', ['r' => $reportId, 'u' => $userId]);
    }

    public function follow(int $reportId, int $userId): void
    {
        $this->db->execute('INSERT IGNORE INTO report_subscriptions (report_id, user_id) VALUES (:r, :u)', ['r' => $reportId, 'u' => $userId]);
    }

    public function unfollow(int $reportId, int $userId): void
    {
        $this->db->execute('DELETE FROM report_subscriptions WHERE report_id = :r AND user_id = :u', ['r' => $reportId, 'u' => $userId]);
    }

    public function followersCount(int $reportId): int
    {
        return (int) $this->db->fetchValue('SELECT COUNT(*) FROM report_subscriptions WHERE report_id = :r', ['r' => $reportId]);
    }

    // --- Statistika -----------------------------------------------------

    public function stats(): array
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);
        foreach ($this->db->fetchAll('SELECT status, COUNT(*) AS cnt FROM reports GROUP BY status') as $row) {
            $byStatus[$row['status']] = (int) $row['cnt'];
        }
        $byCategory = $this->db->fetchAll(
            "SELECT c.id, c.name, c.color, c.icon, COUNT(r.id) AS total,
                    SUM(r.status = 'rijesena') AS resolved,
                    SUM(r.status IN ('nova','potvrdena','u_tijeku')) AS open_count,
                    AVG(CASE WHEN r.status = 'rijesena' AND r.resolved_at IS NOT NULL
                             THEN TIMESTAMPDIFF(HOUR, r.created_at, r.resolved_at) END) AS avg_hours
             FROM report_categories c LEFT JOIN reports r ON r.category_id = c.id
             GROUP BY c.id ORDER BY total DESC, c.name"
        );
        $monthly = $this->db->fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS created,
                    SUM(status = 'rijesena') AS resolved
             FROM reports WHERE created_at >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 11 MONTH)
             GROUP BY month ORDER BY month"
        );
        $avgHours = $this->db->fetchValue(
            "SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, resolved_at)) FROM reports WHERE status = 'rijesena' AND resolved_at IS NOT NULL"
        );
        $neighborhoods = $this->db->fetchAll(
            "SELECT SUBSTRING_INDEX(address, ',', -1) AS area, COUNT(*) AS total
             FROM reports WHERE address IS NOT NULL AND address LIKE '%,%'
             GROUP BY area ORDER BY total DESC LIMIT 6"
        );
        $last30 = (int) $this->db->fetchValue('SELECT COUNT(*) FROM reports WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)');
        $resolved30 = (int) $this->db->fetchValue("SELECT COUNT(*) FROM reports WHERE status = 'rijesena' AND resolved_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $citizens = (int) $this->db->fetchValue('SELECT COUNT(DISTINCT user_id) FROM reports');

        return [
            'total'      => array_sum($byStatus),
            'byStatus'   => $byStatus,
            'open'       => $byStatus['nova'] + $byStatus['potvrdena'] + $byStatus['u_tijeku'],
            'last30Days' => ['created' => $last30, 'resolved' => $resolved30],
            'activeCitizens' => $citizens,
            'avgResolutionHours' => $avgHours === null ? null : round((float) $avgHours, 1),
            'byCategory' => array_map(static fn (array $c) => [
                'id' => (int) $c['id'], 'name' => $c['name'], 'color' => $c['color'], 'icon' => $c['icon'],
                'total' => (int) $c['total'], 'resolved' => (int) $c['resolved'], 'open' => (int) $c['open_count'],
                'avgResolutionHours' => $c['avg_hours'] === null ? null : round((float) $c['avg_hours'], 1),
            ], $byCategory),
            'monthly' => array_map(static fn (array $m) => [
                'month' => $m['month'], 'created' => (int) $m['created'], 'resolved' => (int) $m['resolved'],
            ], $monthly),
            'topAreas' => array_map(static fn (array $a) => ['area' => trim($a['area']), 'total' => (int) $a['total']], $neighborhoods),
        ];
    }

    // --- Reprezentacija ---------------------------------------------------

    public static function toPublic(array $r, ?array $viewer = null, bool $staffView = false): array
    {
        $isGuest = $r['user_id'] === null;
        $isOwner = !$isGuest && $viewer !== null && (int) $viewer['id'] === (int) $r['user_id'];
        $showAuthor = !$r['is_anonymous'] || $isOwner || $staffView;
        if ($isGuest) {
            // građanin bez računa: javno samo ime koje je sam upisao (ako ga je upisao), e-pošta nikad
            $author = $showAuthor && !empty($r['reporter_name']) ? ['id' => null, 'name' => $r['reporter_name']] : null;
        } else {
            $author = $showAuthor
                ? ['id' => (int) $r['user_id'], 'name' => trim($r['author_first'] . ' ' . mb_substr((string) $r['author_last'], 0, 1) . '.')]
                : null;
        }
        return [
            'id'          => (int) $r['id'],
            'title'       => $r['title'],
            'description' => $r['description'],
            'status'      => $r['status'],
            'statusLabel' => self::STATUS_LABELS[$r['status']] ?? $r['status'],
            'priority'    => $r['priority'],
            'category'    => [
                'id' => (int) $r['category_id'], 'name' => $r['category_name'], 'slug' => $r['category_slug'],
                'color' => $r['category_color'], 'icon' => $r['category_icon'], 'department' => $r['category_department'],
            ],
            'location'    => [
                'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'],
                'address' => $r['address'], 'addressSource' => $r['address_source'],
            ],
            'author'      => $author,
            'isAnonymous' => (bool) $r['is_anonymous'],
            'isGuest'     => $isGuest,
            // kontakt građanina bez računa vidi samo služba
            'reporterEmail' => $staffView && $isGuest ? $r['reporter_email'] : null,
            'isOwner'     => $isOwner,
            'assignedTo'  => $staffView && $r['assigned_to'] ? ['id' => (int) $r['assigned_to'], 'name' => trim($r['assignee_first'] . ' ' . $r['assignee_last'])] : null,
            'duplicateOf' => $r['duplicate_of'] ? (int) $r['duplicate_of'] : null,
            'votesCount'  => (int) $r['votes_count'],
            'commentsCount' => (int) ($r['comments_count'] ?? 0),
            'thumbnail'   => ImageStorage::url($r['thumb'] ?? null),
            'createdAt'   => UserRepository::iso($r['created_at']),
            'updatedAt'   => UserRepository::iso($r['updated_at']),
            'resolvedAt'  => UserRepository::iso($r['resolved_at']),
        ];
    }

    public static function pointToPublic(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'title' => $p['title'], 'status' => $p['status'], 'priority' => $p['priority'] ?? null,
            'lat' => (float) $p['latitude'], 'lng' => (float) $p['longitude'], 'votesCount' => (int) $p['votes_count'],
            'createdAt' => UserRepository::iso($p['created_at']),
            'category' => ['id' => (int) ($p['category_id'] ?? 0), 'name' => $p['category_name'], 'color' => $p['category_color'], 'icon' => $p['category_icon']],
        ];
    }
}
