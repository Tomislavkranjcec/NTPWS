<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\NewsCategoryRepository;
use App\Services\ActivityLog;
use App\Support\Str;

final class NewsCategoryController
{
    private NewsCategoryRepository $categories;

    public function __construct()
    {
        $this->categories = new NewsCategoryRepository();
    }

    /** GET /api/v1/kategorije – javno; broj vijesti uključuje samo objavljene */
    public function index(Request $request): Response
    {
        $withTotals = Auth::can('news.edit_own');
        return Response::data(array_map(
            static fn (array $c) => NewsCategoryRepository::toPublic($c, $withTotals),
            $this->categories->all()
        ));
    }

    /** POST /api/v1/kategorije */
    public function store(Request $request): Response
    {
        Auth::requirePermission('news_categories.manage');
        [$name, $slug, $description] = $this->validate($request->json(), null);
        $id = $this->categories->create($name, $slug, $description);
        ActivityLog::record('news_category.create', 'news_category', $id, $name);
        return Response::created(NewsCategoryRepository::toPublic($this->categories->find($id)));
    }

    /** PATCH /api/v1/kategorije/{id} */
    public function update(Request $request): Response
    {
        Auth::requirePermission('news_categories.manage');
        $id = $request->intParam('id');
        $existing = $this->categories->find($id) ?? throw HttpException::notFound('Kategorija ne postoji.');
        $data = $request->json() + ['name' => $existing['name'], 'description' => $existing['description']];
        [$name, $slug, $description] = $this->validate($data, $id);
        $this->categories->update($id, $name, $slug, $description);
        ActivityLog::record('news_category.update', 'news_category', $id, $name);
        return Response::data(NewsCategoryRepository::toPublic($this->categories->find($id)));
    }

    /**
     * DELETE /api/v1/kategorije/{id}
     * Pravilo: kategorija koja sadrži vijesti ne može se obrisati (409). U bazi dodatno ON DELETE RESTRICT.
     */
    public function destroy(Request $request): Response
    {
        Auth::requirePermission('news_categories.manage');
        $id = $request->intParam('id');
        $existing = $this->categories->find($id) ?? throw HttpException::notFound('Kategorija ne postoji.');
        $count = $this->categories->newsCount($id);
        if ($count > 0) {
            throw HttpException::conflict("Kategorija sadrži {$count} vijesti. Premjestite ili obrišite vijesti prije brisanja kategorije.");
        }
        $this->categories->delete($id);
        ActivityLog::record('news_category.delete', 'news_category', $id, $existing['name']);
        return Response::noContent();
    }

    private function validate(array $data, ?int $id): array
    {
        $v = new Validator($data);
        $v->onlyAllowed(['name', 'description', 'slug']);
        $name = $v->string('name', 'Naziv', 2, 80);
        $description = $v->string('description', 'Opis', 0, 255, required: false) ?? '';
        $v->throwIfFailed();

        $slug = Str::slug($name, 90);
        if ($this->categories->nameTaken($name, $id) || $this->categories->slugTaken($slug, $id)) {
            throw HttpException::validation(['name' => 'Kategorija s tim nazivom već postoji.']);
        }
        return [$name, $slug, $description];
    }
}
