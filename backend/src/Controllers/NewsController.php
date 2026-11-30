<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Permissions;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\NewsCategoryRepository;
use App\Repositories\NewsRepository;
use App\Services\ActivityLog;
use App\Services\ImageStorage;
use App\Support\HtmlSanitizer;
use App\Support\JsonSchemaValidator;
use App\Support\Paginator;

final class NewsController
{
    private NewsRepository $news;

    public function __construct()
    {
        $this->news = new NewsRepository();
    }

    // =====================================================================
    // Javni dio – SAMO objavljene vijesti (status published i published_at <= sada)
    // =====================================================================

    /** GET /api/v1/vijesti?q=&kategorija=&page=&perPage=&istaknute=1 */
    public function index(Request $request): Response
    {
        $p = new Paginator($request, 9, 50);
        $filters = [
            'public'   => true,
            'q'        => $this->searchTerm($request),
            'category' => $request->query('kategorija'),
            'featured' => $request->query('istaknute') === '1',
        ];
        $rows = $this->news->search($filters, $p->perPage, $p->offset);
        return Response::data(
            array_map(static fn (array $n) => NewsRepository::toPublic($n, false), $rows),
            200,
            $p->meta($this->news->count($filters))
        );
    }

    /** GET /api/v1/vijesti/{id} – id ili slug */
    public function show(Request $request): Response
    {
        $row = $this->news->findPublic($request->param('id'));
        if ($row === null) {
            // isti odgovor za nepostojeću i neobjavljenu vijest
            throw HttpException::notFound('Vijest ne postoji ili nije objavljena.');
        }
        $data = NewsRepository::toPublic($row);
        $data['related'] = array_map(
            static fn (array $n) => NewsRepository::toPublic($n, false),
            $this->news->related((int) $row['id'], (int) $row['category_id'])
        );
        return Response::data($data);
    }

    // =====================================================================
    // CMS – urednik (vlastite vijesti) i administrator (sve)
    // =====================================================================

    /** GET /api/v1/admin/vijesti?status=&q=&kategorija=&page= */
    public function adminIndex(Request $request): Response
    {
        $user = Auth::requirePermission('news.edit_own');
        $p = new Paginator($request, 15, 100);
        $status = $request->query('status');
        $filters = [
            'q'        => $this->searchTerm($request),
            'category' => $request->query('kategorija'),
            'status'   => in_array($status, ['draft', 'published', 'withdrawn'], true) ? $status : null,
            // urednik vidi samo vlastite vijesti
            'authorId' => Permissions::allows($user, 'news.edit_any') ? null : (int) $user['id'],
        ];
        $rows = $this->news->search($filters, $p->perPage, $p->offset);
        $meta = $p->meta($this->news->count($filters));
        $meta['statusCounts'] = $this->news->statusCounts($filters['authorId']);
        return Response::data(array_map(static fn (array $n) => NewsRepository::toPublic($n, false, true), $rows), 200, $meta);
    }

    /** GET /api/v1/admin/vijesti/{id} */
    public function adminShow(Request $request): Response
    {
        $row = $this->authorizedNews($request->intParam('id'));
        return Response::data(NewsRepository::toPublic($row, true, true));
    }

    /** POST /api/v1/vijesti */
    public function store(Request $request): Response
    {
        $user = Auth::requirePermission('news.create');

        $schemaErrors = JsonSchemaValidator::validateFile($request->jsonRaw(), dirname(__DIR__, 2) . '/schemas/news.create.schema.json');
        if ($schemaErrors !== []) {
            throw HttpException::validation(AuthController::schemaToFields($schemaErrors));
        }

        $fields = $this->validate($request->json(), true);
        $status = $fields['status'] ?? 'draft';
        $id = $this->news->create([
            'category_id'  => $fields['category_id'],
            'author_id'    => (int) $user['id'],
            'title'        => $fields['title'],
            'slug'         => $this->news->uniqueSlug($fields['title']),
            'summary'      => $fields['summary'],
            'content'      => $fields['content'],
            'status'       => $status,
            'is_featured'  => $fields['is_featured'] ?? false,
            'published_at' => $status === 'published' ? ($fields['published_at'] ?? date('Y-m-d H:i:s')) : ($fields['published_at'] ?? null),
        ]);
        ActivityLog::record('news.create', 'news', $id, $fields['title'] . " [{$status}]");
        return Response::created(NewsRepository::toPublic($this->news->find($id), true, true));
    }

    /** PATCH /api/v1/vijesti/{id} – djelomična izmjena, uključujući objavu i povlačenje */
    public function update(Request $request): Response
    {
        $row = $this->authorizedNews($request->intParam('id'));
        $user = Auth::user();
        $fields = $this->validate($request->json(), false);
        if ($fields === []) {
            throw HttpException::badRequest('Nema polja za izmjenu.');
        }

        if (isset($fields['title']) && $fields['title'] !== $row['title']) {
            $fields['slug'] = $this->news->uniqueSlug($fields['title'], (int) $row['id']);
        }
        // objavljena vijest uvijek mora imati datum objave (inače ne bi bila javno vidljiva)
        $finalStatus = $fields['status'] ?? $row['status'];
        $finalPublishedAt = array_key_exists('published_at', $fields) ? $fields['published_at'] : $row['published_at'];
        if ($finalStatus === 'published' && $finalPublishedAt === null) {
            $fields['published_at'] = date('Y-m-d H:i:s');
        }

        $this->news->update((int) $row['id'], $fields, (int) $user['id']);
        $action = match ($fields['status'] ?? null) {
            'published' => 'news.publish',
            'withdrawn' => 'news.withdraw',
            'draft'     => 'news.to_draft',
            default     => 'news.update',
        };
        ActivityLog::record($action, 'news', (int) $row['id'], $fields['title'] ?? $row['title']);
        return Response::data(NewsRepository::toPublic($this->news->find((int) $row['id']), true, true));
    }

    /** DELETE /api/v1/vijesti/{id} */
    public function destroy(Request $request): Response
    {
        $row = $this->authorizedNews($request->intParam('id'));
        Database::get()->transaction(function () use ($row): void {
            $this->news->delete((int) $row['id']);
            if ($row['image_id']) {
                (new ImageStorage())->delete((int) $row['image_id']);
            }
        });
        ActivityLog::record('news.delete', 'news', (int) $row['id'], $row['title']);
        return Response::noContent();
    }

    /** POST /api/v1/vijesti/{id}/slika (multipart, polje "image") – prijenos ili zamjena */
    public function uploadImage(Request $request): Response
    {
        $row = $this->authorizedNews($request->intParam('id'));
        $file = $request->file('image');
        if ($file === null) {
            throw HttpException::validation(['image' => 'Odaberite sliku.']);
        }
        $storage = new ImageStorage();
        $image = $storage->store($file, (int) Auth::user()['id']);
        try {
            Database::get()->transaction(function () use ($row, $image, $storage): void {
                $this->news->update((int) $row['id'], ['image_id' => $image['id']], (int) Auth::user()['id']);
                if ($row['image_id']) {
                    $storage->delete((int) $row['image_id']); // zamjena: stara slika se briše
                }
            });
        } catch (\Throwable $e) {
            $storage->delete((int) $image['id']);
            throw $e;
        }
        ActivityLog::record($row['image_id'] ? 'news.image_replace' : 'news.image_upload', 'news', (int) $row['id']);
        return Response::data(NewsRepository::toPublic($this->news->find((int) $row['id']), true, true));
    }

    /** DELETE /api/v1/vijesti/{id}/slika */
    public function deleteImage(Request $request): Response
    {
        $row = $this->authorizedNews($request->intParam('id'));
        if (!$row['image_id']) {
            throw HttpException::notFound('Vijest nema sliku.');
        }
        Database::get()->transaction(function () use ($row): void {
            $this->news->update((int) $row['id'], ['image_id' => null], (int) Auth::user()['id']);
            (new ImageStorage())->delete((int) $row['image_id']);
        });
        ActivityLog::record('news.image_delete', 'news', (int) $row['id']);
        return Response::noContent();
    }

    // ---------------------------------------------------------------------

    /** Dohvaća vijest i provjerava smije li trenutni korisnik upravljati njome. */
    private function authorizedNews(int $id): array
    {
        $user = Auth::requirePermission('news.edit_own');
        $row = $this->news->find($id);
        if ($row === null) {
            throw HttpException::notFound('Vijest ne postoji.');
        }
        if (!Permissions::allows($user, 'news.edit_any') && (int) $row['author_id'] !== (int) $user['id']) {
            throw HttpException::forbidden('Možete uređivati samo vlastite vijesti.');
        }
        return $row;
    }

    private function validate(array $data, bool $creating): array
    {
        $v = new Validator($data);
        $v->onlyAllowed(['title', 'summary', 'content', 'categoryId', 'status', 'isFeatured', 'publishedAt']);
        $fields = [];

        if ($creating || $v->has('title')) {
            $fields['title'] = $v->string('title', 'Naslov', 5, 200);
        }
        if ($creating || $v->has('summary')) {
            $fields['summary'] = $v->string('summary', 'Sažetak', 10, 500);
        }
        if ($creating || $v->has('content')) {
            $raw = $v->string('content', 'Sadržaj', 1, 200000);
            if ($raw !== null) {
                $clean = HtmlSanitizer::clean($raw);
                if (mb_strlen(HtmlSanitizer::toText($clean)) < 20) {
                    $v->addError('content', 'Sadržaj mora imati najmanje 20 znakova teksta.');
                }
                $fields['content'] = $clean;
            }
        }
        if ($creating || $v->has('categoryId')) {
            $categoryId = $v->int('categoryId', 'Kategorija', 1);
            if ($categoryId !== null && (new NewsCategoryRepository())->find($categoryId) === null) {
                $v->addError('categoryId', 'Odabrana kategorija ne postoji.');
            }
            $fields['category_id'] = $categoryId;
        }
        if ($v->has('status')) {
            $fields['status'] = $v->in('status', 'Status', ['draft', 'published', 'withdrawn']);
        }
        if ($v->has('isFeatured')) {
            $fields['is_featured'] = $v->bool('isFeatured', 'Istaknuto');
        }
        if ($v->has('publishedAt')) {
            $value = $data['publishedAt'];
            if ($value === null || $value === '') {
                $fields['published_at'] = null;
            } elseif (!is_string($value) || ($ts = strtotime($value)) === false) {
                $v->addError('publishedAt', 'Datum objave nije ispravan.');
            } else {
                $fields['published_at'] = date('Y-m-d H:i:s', $ts);
            }
        }
        $v->throwIfFailed();
        return array_filter($fields, static fn ($val, $key) => $val !== null || $key === 'published_at', ARRAY_FILTER_USE_BOTH);
    }

    private function searchTerm(Request $request): ?string
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) > 100) {
            throw HttpException::validation(['q' => 'Pojam pretrage smije imati najviše 100 znakova.']);
        }
        return $q === '' ? null : $q;
    }
}
