<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Permissions;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\ReportCategoryRepository;
use App\Repositories\ReportRepository;
use App\Repositories\UserRepository;
use App\Services\ActivityLog;
use App\Services\ImageStorage;
use App\Services\Notifier;
use App\Support\JsonSchemaValidator;
use App\Support\Paginator;

final class ReportController
{
    /** Bodovi za gamifikaciju */
    private const POINTS_CREATE = 10;
    private const POINTS_RESOLVED = 20;

    private ReportRepository $reports;

    public function __construct()
    {
        $this->reports = new ReportRepository();
    }

    // =====================================================================
    // Pregled
    // =====================================================================

    /** GET /api/v1/prijave?q=&status=&kategorija=&prioritet=&sort=&moje=1&dodijeljene=1&bbox=&page=&perPage= */
    public function index(Request $request): Response
    {
        $viewer = Auth::user();
        $staff = Permissions::allows($viewer, 'reports.manage');
        $p = new Paginator($request, 12, 60);
        $filters = $this->filters($request, $viewer);
        $sort = (string) $request->query('sort', 'newest');

        $rows = $this->reports->search($filters, $sort, $p->perPage, $p->offset);
        return Response::data(
            array_map(static fn (array $r) => ReportRepository::toPublic($r, $viewer, $staff), $rows),
            200,
            $p->meta($this->reports->count($filters))
        );
    }

    /** GET /api/v1/prijave/karta – sve točke za kartu (isti filtri kao popis) */
    public function map(Request $request): Response
    {
        $filters = $this->filters($request, Auth::user());
        $points = $this->reports->mapPoints($filters);
        return Response::data(array_map([ReportRepository::class, 'pointToPublic'], $points), 200, ['count' => count($points)]);
    }

    /** GET /api/v1/prijave/blizu?lat=&lng=&radius=&kategorija= – mogući duplikati */
    public function nearby(Request $request): Response
    {
        $v = new Validator([
            'lat' => $request->query('lat'), 'lng' => $request->query('lng'),
            'radius' => $request->query('radius', '150'), 'kategorija' => $request->query('kategorija'),
        ]);
        $lat = $v->float('lat', 'Geografska širina', -90, 90);
        $lng = $v->float('lng', 'Geografska dužina', -180, 180);
        $radius = $v->int('radius', 'Radijus', 10, 2000);
        $category = $v->int('kategorija', 'Kategorija', 1, 65535, required: false);
        $exclude = $request->queryInt('osim', 0, 0);
        $v->throwIfFailed();

        $rows = $this->reports->nearby($lat, $lng, $radius, $category, $exclude ?: null);
        return Response::data(array_map(static fn (array $r) => [
            'id' => (int) $r['id'], 'title' => $r['title'], 'status' => $r['status'],
            'statusLabel' => ReportRepository::STATUS_LABELS[$r['status']],
            'distance' => (int) round((float) $r['distance']), 'votesCount' => (int) $r['votes_count'],
            'address' => $r['address'], 'createdAt' => UserRepository::iso($r['created_at']),
            'lat' => (float) $r['latitude'], 'lng' => (float) $r['longitude'],
            'category' => ['name' => $r['category_name'], 'icon' => $r['category_icon'], 'color' => $r['category_color']],
        ], $rows));
    }

    /** GET /api/v1/prijave/{id} */
    public function show(Request $request): Response
    {
        $row = $this->find($request->intParam('id'));
        $viewer = Auth::user();
        $staff = Permissions::allows($viewer, 'reports.manage');
        $id = (int) $row['id'];

        $data = ReportRepository::toPublic($row, $viewer, $staff);
        $data['images'] = array_map(static fn (array $i) => [
            'id' => (int) $i['id'], 'url' => ImageStorage::url($i['stored_name']), 'kind' => $i['kind'],
            'width' => (int) $i['width'], 'height' => (int) $i['height'],
        ], $this->reports->images($id));
        $data['history'] = array_map(static fn (array $h) => [
            'id' => (int) $h['id'],
            'oldStatus' => $h['old_status'],
            'newStatus' => $h['new_status'],
            'newStatusLabel' => ReportRepository::STATUS_LABELS[$h['new_status']] ?? $h['new_status'],
            'note' => $h['note'],
            // službenik se prikazuje imenom, građanin ne
            'changedBy' => in_array($h['role'], ['referent', 'administrator'], true) ? trim($h['first_name'] . ' ' . $h['last_name']) : null,
            'createdAt' => UserRepository::iso($h['created_at']),
        ], $this->reports->history($id));
        $data['followersCount'] = $this->reports->followersCount($id);
        $data['hasVoted'] = $viewer ? $this->reports->hasVoted($id, (int) $viewer['id']) : false;
        $data['isFollowing'] = $viewer ? $this->reports->isFollowing($id, (int) $viewer['id']) : false;
        $data['allowedTransitions'] = $staff ? ReportRepository::TRANSITIONS[$row['status']] : [];
        $data['canEdit'] = $this->canEditContent($row, $viewer);
        $data['canDelete'] = $this->canDelete($row, $viewer);
        return Response::data($data);
    }

    // =====================================================================
    // Stvaranje i izmjena
    // =====================================================================

    /** POST /api/v1/prijave */
    public function store(Request $request): Response
    {
        $user = Auth::requirePermission('reports.create');
        RateLimiter::hit('report.create', (string) $user['id'], 10, 3600);

        $schemaErrors = JsonSchemaValidator::validateFile($request->jsonRaw(), dirname(__DIR__, 2) . '/schemas/report.create.schema.json');
        if ($schemaErrors !== []) {
            throw HttpException::validation(AuthController::schemaToFields($schemaErrors));
        }

        $data = $request->json();
        $v = new Validator($data);
        $title = $v->string('title', 'Naslov', 5, 150);
        $description = $v->string('description', 'Opis', 10, 2000);
        $categoryId = $v->int('categoryId', 'Kategorija', 1);
        $lat = $v->float('lat', 'Geografska širina', -90, 90);
        $lng = $v->float('lng', 'Geografska dužina', -180, 180);
        $address = $v->string('address', 'Adresa', 0, 255, required: false);
        $addressSource = $v->in('addressSource', 'Izvor adrese', ['geocoder', 'manual'], required: false);
        $anonymous = $v->bool('isAnonymous', 'Anonimno');
        $category = $categoryId ? (new ReportCategoryRepository())->find($categoryId) : null;
        if ($categoryId && ($category === null || !$category['is_active'])) {
            $v->addError('categoryId', 'Odabrana kategorija ne postoji ili nije aktivna.');
        }
        $v->throwIfFailed();

        $id = Database::get()->transaction(function () use ($user, $title, $description, $categoryId, $lat, $lng, $address, $addressSource, $anonymous): int {
            $id = $this->reports->create([
                'user_id' => (int) $user['id'], 'category_id' => $categoryId, 'title' => $title, 'description' => $description,
                'latitude' => round($lat, 6), 'longitude' => round($lng, 6),
                'address' => $address, 'address_source' => $address ? ($addressSource ?? 'manual') : null,
                'priority' => 'srednja', 'is_anonymous' => $anonymous,
            ]);
            $this->reports->addHistory($id, null, 'nova', 'Prijava je zaprimljena.', (int) $user['id']);
            $this->reports->follow($id, (int) $user['id']);
            (new UserRepository())->addPoints((int) $user['id'], self::POINTS_CREATE);
            return $id;
        });

        return Response::created(ReportRepository::toPublic($this->reports->find($id), $user, false));
    }

    /**
     * PATCH /api/v1/prijave/{id}
     *  - autor (dok je prijava "nova"): title, description, categoryId, lat, lng, address
     *  - referent/administrator: status (+note), priority, assignedTo, duplicateOf, categoryId
     */
    public function update(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        $staff = Permissions::allows($user, 'reports.manage');
        $data = $request->json();
        if ($data === []) {
            throw HttpException::badRequest('Nema polja za izmjenu.');
        }

        $contentFields = ['title', 'description', 'categoryId', 'lat', 'lng', 'address', 'addressSource'];
        $staffFields = ['status', 'note', 'priority', 'assignedTo', 'duplicateOf', 'categoryId'];
        $requested = array_keys($data);

        $wantsContent = array_intersect($requested, array_diff($contentFields, ['categoryId'])) !== [];
        $wantsStaff = array_intersect($requested, array_diff($staffFields, ['categoryId'])) !== [];

        if ($wantsStaff && !$staff) {
            throw HttpException::forbidden('Status, prioritet i dodjelu mogu mijenjati samo komunalni referenti.');
        }
        if (($wantsContent || in_array('categoryId', $requested, true) && !$staff) && !$this->canEditContent($row, $user)) {
            throw HttpException::forbidden('Prijavu može uređivati samo autor dok je u statusu „Nova”.');
        }

        $v = new Validator($data);
        $v->onlyAllowed(array_unique(array_merge($contentFields, $staffFields)));
        $fields = [];
        if ($v->has('title'))       { $fields['title'] = $v->string('title', 'Naslov', 5, 150); }
        if ($v->has('description')) { $fields['description'] = $v->string('description', 'Opis', 10, 2000); }
        if ($v->has('categoryId')) {
            $cid = $v->int('categoryId', 'Kategorija', 1);
            $cat = $cid ? (new ReportCategoryRepository())->find($cid) : null;
            if ($cid && ($cat === null || !$cat['is_active'])) {
                $v->addError('categoryId', 'Odabrana kategorija ne postoji ili nije aktivna.');
            }
            $fields['category_id'] = $cid;
        }
        if ($v->has('lat') || $v->has('lng')) {
            $fields['latitude'] = $v->float('lat', 'Geografska širina', -90, 90);
            $fields['longitude'] = $v->float('lng', 'Geografska dužina', -180, 180);
        }
        if ($v->has('address')) {
            $fields['address'] = $v->string('address', 'Adresa', 0, 255, required: false);
            $fields['address_source'] = $fields['address'] ? ($v->in('addressSource', 'Izvor adrese', ['geocoder', 'manual'], required: false) ?? 'manual') : null;
        }
        $newStatus = $v->has('status') ? $v->in('status', 'Status', ReportRepository::STATUSES) : null;
        $note = $v->string('note', 'Napomena', 0, 500, required: false) ?? '';
        if ($v->has('priority')) { $fields['priority'] = $v->in('priority', 'Prioritet', ReportRepository::PRIORITIES); }
        if ($v->has('assignedTo')) {
            $assignee = $data['assignedTo'] === null ? null : $v->int('assignedTo', 'Dodijeljeno', 1);
            if ($assignee !== null) {
                $a = (new UserRepository())->findById($assignee);
                if ($a === null || !$a['is_active'] || !Permissions::allows($a, 'reports.manage')) {
                    $v->addError('assignedTo', 'Prijava se može dodijeliti samo aktivnom referentu ili administratoru.');
                }
            }
            $fields['assigned_to'] = $assignee;
        }
        $duplicateOf = null;
        if ($v->has('duplicateOf') && $data['duplicateOf'] !== null) {
            $duplicateOf = $v->int('duplicateOf', 'Duplikat od', 1);
            if ($duplicateOf === (int) $row['id']) {
                $v->addError('duplicateOf', 'Prijava ne može biti duplikat sama sebi.');
            } elseif ($duplicateOf && $this->reports->find($duplicateOf) === null) {
                $v->addError('duplicateOf', 'Izvorna prijava ne postoji.');
            }
        }
        if ($newStatus !== null && $newStatus !== $row['status'] && !in_array($newStatus, ReportRepository::TRANSITIONS[$row['status']], true)) {
            $v->addError('status', 'Prijelaz iz „' . ReportRepository::STATUS_LABELS[$row['status']] . '” u „' . ReportRepository::STATUS_LABELS[$newStatus] . '” nije dopušten.');
        }
        if (in_array($newStatus, ['odbijena'], true) && $note === '' && $duplicateOf === null) {
            $v->addError('note', 'Kod odbijanja prijave potrebno je navesti razlog.');
        }
        $v->throwIfFailed();

        $id = (int) $row['id'];
        // Više povezanih zapisa (prijava, povijest, obavijesti, bodovi) mijenja se zajedno -> transakcija
        Database::get()->transaction(function () use ($id, $row, $fields, $newStatus, $note, $duplicateOf, $user): void {
            if ($duplicateOf !== null) {
                $fields['duplicate_of'] = $duplicateOf;
                $newStatus = 'odbijena';
                $note = trim("Označeno kao duplikat prijave #{$duplicateOf}. " . $note);
                // pratitelji duplikata automatski prate izvornu prijavu
                Database::get()->execute(
                    'INSERT IGNORE INTO report_subscriptions (report_id, user_id) SELECT :orig, user_id FROM report_subscriptions WHERE report_id = :dup',
                    ['orig' => $duplicateOf, 'dup' => $id]
                );
            }
            $statusChanged = $newStatus !== null && $newStatus !== $row['status'];
            if ($statusChanged) {
                $fields['status'] = $newStatus;
                $fields['resolved_at'] = $newStatus === 'rijesena' ? date('Y-m-d H:i:s') : null;
            }
            $this->reports->update($id, $fields);

            if ($statusChanged) {
                $this->reports->addHistory($id, $row['status'], $newStatus, $note, (int) $user['id']);
                $label = ReportRepository::STATUS_LABELS[$newStatus];
                Notifier::reportFollowers($id, 'status', "Prijava „{$row['title']}” sada ima status: {$label}.", (int) $user['id']);
                if ($newStatus === 'rijesena' && $row['resolved_at'] === null) {
                    (new UserRepository())->addPoints((int) $row['user_id'], self::POINTS_RESOLVED);
                }
                ActivityLog::record('report.status', 'report', $id, "{$row['status']} -> {$newStatus}" . ($note ? ": {$note}" : ''));
            } elseif (isset($fields['priority']) || array_key_exists('assigned_to', $fields)) {
                ActivityLog::record('report.update', 'report', $id, json_encode(array_intersect_key($fields, ['priority' => 1, 'assigned_to' => 1]), JSON_UNESCAPED_UNICODE));
            }
        });

        return Response::data(ReportRepository::toPublic($this->reports->find($id), $user, $staff));
    }

    /** DELETE /api/v1/prijave/{id} */
    public function destroy(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        if (!$this->canDelete($row, $user)) {
            throw HttpException::forbidden('Prijavu može obrisati autor dok je u statusu „Nova” ili administrator.');
        }
        $id = (int) $row['id'];
        $imageIds = $this->reports->imageIds($id);
        Database::get()->transaction(function () use ($id, $imageIds): void {
            $this->reports->delete($id);
            $storage = new ImageStorage();
            foreach ($imageIds as $imageId) {
                $storage->delete($imageId);
            }
        });
        ActivityLog::record('report.delete', 'report', $id, $row['title']);
        return Response::noContent();
    }

    // =====================================================================
    // Fotografije (prije / poslije)
    // =====================================================================

    /** POST /api/v1/prijave/{id}/slike (multipart: images[] ili image, kind=prijava|rjesenje) */
    public function uploadImages(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        $kind = (string) $request->post('kind', 'prijava');
        if (!in_array($kind, ['prijava', 'rjesenje'], true)) {
            throw HttpException::validation(['kind' => 'Vrsta slike mora biti „prijava” ili „rjesenje”.']);
        }
        $staff = Permissions::allows($user, 'reports.manage');
        $isOwner = (int) $row['user_id'] === (int) $user['id'];
        if ($kind === 'rjesenje' && !$staff) {
            throw HttpException::forbidden('Fotografije rješenja dodaju komunalni referenti.');
        }
        if ($kind === 'prijava' && !$staff && !($isOwner && in_array($row['status'], ReportRepository::OPEN_STATUSES, true))) {
            throw HttpException::forbidden('Fotografije može dodati autor dok je prijava otvorena.');
        }

        $files = array_merge($request->fileList('images'), $request->fileList('image'));
        if ($files === []) {
            throw HttpException::validation(['images' => 'Odaberite barem jednu sliku.']);
        }
        $max = (int) Config::get('uploads.max_per_report', 4);
        if ($this->reports->imageCount((int) $row['id'], $kind) + count($files) > $max) {
            throw HttpException::validation(['images' => "Najviše {$max} fotografija po vrsti."]);
        }

        $storage = new ImageStorage();
        $stored = [];
        try {
            foreach ($files as $i => $file) {
                $stored[] = $storage->store($file, (int) $user['id'], "images.{$i}");
            }
            Database::get()->transaction(function () use ($row, $stored, $kind): void {
                foreach ($stored as $image) {
                    $this->reports->attachImage((int) $row['id'], (int) $image['id'], $kind);
                }
            });
        } catch (\Throwable $e) {
            foreach ($stored as $image) {
                $storage->delete((int) $image['id']);
            }
            throw $e;
        }
        if ($kind === 'rjesenje') {
            Notifier::reportFollowers((int) $row['id'], 'photo', "Dodana je fotografija rješenja za „{$row['title']}”.", (int) $user['id']);
        }
        return Response::created(array_map(static fn (array $i) => [
            'id' => (int) $i['id'], 'url' => ImageStorage::url($i['stored_name']), 'kind' => $kind,
            'width' => (int) $i['width'], 'height' => (int) $i['height'],
        ], $stored));
    }

    /** DELETE /api/v1/prijave/{id}/slike/{imageId} */
    public function deleteImage(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        $imageId = $request->intParam('imageId');
        $link = $this->reports->imageBelongs((int) $row['id'], $imageId) ?? throw HttpException::notFound('Slika ne pripada ovoj prijavi.');
        $staff = Permissions::allows($user, 'reports.manage');
        $ownerCanDelete = $link['kind'] === 'prijava' && $this->canEditContent($row, $user);
        if (!$staff && !$ownerCanDelete) {
            throw HttpException::forbidden();
        }
        (new ImageStorage())->delete($imageId);
        return Response::noContent();
    }

    // =====================================================================
    // Glasovi "I mene muči" i praćenje
    // =====================================================================

    /** POST /api/v1/prijave/{id}/glas */
    public function vote(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        if ((int) $row['user_id'] === (int) $user['id']) {
            throw HttpException::conflict('Ne možete glasati za vlastitu prijavu.');
        }
        if (!in_array($row['status'], ReportRepository::OPEN_STATUSES, true)) {
            throw HttpException::conflict('Glasati se može samo za otvorene prijave.');
        }
        $id = (int) $row['id'];
        Database::get()->transaction(function () use ($id, $user): void {
            if ($this->reports->addVote($id, (int) $user['id'])) {
                $this->reports->follow($id, (int) $user['id']); // tko glasa, automatski prati
            }
        });
        $fresh = $this->reports->find($id);
        return Response::data(['votesCount' => (int) $fresh['votes_count'], 'hasVoted' => true, 'isFollowing' => true]);
    }

    /** DELETE /api/v1/prijave/{id}/glas */
    public function unvote(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        Database::get()->transaction(fn () => $this->reports->removeVote((int) $row['id'], (int) $user['id']));
        $fresh = $this->reports->find((int) $row['id']);
        return Response::data(['votesCount' => (int) $fresh['votes_count'], 'hasVoted' => false]);
    }

    /** POST /api/v1/prijave/{id}/pracenje */
    public function follow(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        $this->reports->follow((int) $row['id'], (int) $user['id']);
        return Response::data(['isFollowing' => true, 'followersCount' => $this->reports->followersCount((int) $row['id'])]);
    }

    /** DELETE /api/v1/prijave/{id}/pracenje */
    public function unfollow(Request $request): Response
    {
        $user = Auth::require();
        $row = $this->find($request->intParam('id'));
        $this->reports->unfollow((int) $row['id'], (int) $user['id']);
        return Response::data(['isFollowing' => false, 'followersCount' => $this->reports->followersCount((int) $row['id'])]);
    }

    /** GET /api/v1/statistika */
    public function stats(Request $request): Response
    {
        return Response::data($this->reports->stats());
    }

    // ---------------------------------------------------------------------

    private function find(int $id): array
    {
        return $this->reports->find($id) ?? throw HttpException::notFound('Prijava ne postoji.');
    }

    private function canEditContent(array $row, ?array $user): bool
    {
        return $user !== null && (int) $row['user_id'] === (int) $user['id'] && $row['status'] === 'nova';
    }

    private function canDelete(array $row, ?array $user): bool
    {
        return $this->canEditContent($row, $user) || Permissions::allows($user, 'reports.delete_any');
    }

    private function filters(Request $request, ?array $viewer): array
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) > 100) {
            throw HttpException::validation(['q' => 'Pojam pretrage smije imati najviše 100 znakova.']);
        }
        $filters = [
            'q'        => $q ?: null,
            'status'   => $request->query('status'),
            'category' => $request->query('kategorija'),
            'priority' => $request->query('prioritet'),
        ];
        if ($request->query('moje') === '1') {
            $filters['userId'] = (int) Auth::require()['id'];
        }
        if ($request->query('dodijeljene') === '1') {
            $filters['assignedTo'] = (int) Auth::requirePermission('reports.manage')['id'];
        }
        $bbox = $request->query('bbox');
        if (is_string($bbox) && $bbox !== '') {
            $parts = explode(',', $bbox);
            if (count($parts) !== 4 || array_filter($parts, static fn ($x) => !is_numeric($x)) !== []) {
                throw HttpException::validation(['bbox' => 'bbox mora biti u obliku minLng,minLat,maxLng,maxLat.']);
            }
            $filters['bbox'] = array_map('floatval', $parts);
        }
        return $filters;
    }
}
