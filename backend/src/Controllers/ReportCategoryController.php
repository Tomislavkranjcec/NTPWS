<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\ReportCategoryRepository;
use App\Services\ActivityLog;
use App\Support\Str;

final class ReportCategoryController
{
    private ReportCategoryRepository $categories;

    public function __construct()
    {
        $this->categories = new ReportCategoryRepository();
    }

    /** GET /api/v1/kategorije-prijava (?sve=1 za administratora – uključuje neaktivne) */
    public function index(Request $request): Response
    {
        $all = $request->query('sve') === '1' && Auth::can('report_categories.manage');
        $private = Auth::can('report_categories.manage');
        return Response::data(array_map(static fn (array $c) => ReportCategoryRepository::toPublic($c, $private), $this->categories->all(!$all)));
    }

    public function store(Request $request): Response
    {
        Auth::requirePermission('report_categories.manage');
        $d = $this->validate($request->json(), null);
        $id = $this->categories->create($d);
        ActivityLog::record('report_category.create', 'report_category', $id, $d['name']);
        return Response::created(ReportCategoryRepository::toPublic($this->categories->find($id), true));
    }

    public function update(Request $request): Response
    {
        Auth::requirePermission('report_categories.manage');
        $id = $request->intParam('id');
        $existing = $this->categories->find($id) ?? throw HttpException::notFound('Kategorija ne postoji.');
        $merged = $request->json() + [
            'name' => $existing['name'], 'description' => $existing['description'], 'color' => $existing['color'],
            'icon' => $existing['icon'], 'department' => $existing['department'], 'departmentEmail' => $existing['department_email'],
            'isActive' => (bool) $existing['is_active'],
        ];
        $d = $this->validate($merged, $id);
        $this->categories->update($id, $d);
        ActivityLog::record('report_category.update', 'report_category', $id, $d['name']);
        return Response::data(ReportCategoryRepository::toPublic($this->categories->find($id), true));
    }

    /** Kategorija s prijavama ne briše se – može se deaktivirati (409). */
    public function destroy(Request $request): Response
    {
        Auth::requirePermission('report_categories.manage');
        $id = $request->intParam('id');
        $existing = $this->categories->find($id) ?? throw HttpException::notFound('Kategorija ne postoji.');
        $count = $this->categories->reportsCount($id);
        if ($count > 0) {
            throw HttpException::conflict("Kategorija ima {$count} prijava i ne može se obrisati. Možete je deaktivirati.");
        }
        $this->categories->delete($id);
        ActivityLog::record('report_category.delete', 'report_category', $id, $existing['name']);
        return Response::noContent();
    }

    private function validate(array $data, ?int $id): array
    {
        $v = new Validator($data);
        $v->onlyAllowed(['name', 'description', 'color', 'icon', 'department', 'departmentEmail', 'isActive']);
        $name = $v->string('name', 'Naziv', 2, 80);
        $description = $v->string('description', 'Opis', 0, 255, required: false) ?? '';
        $color = $v->string('color', 'Boja', 7, 7, required: false) ?? '#3b82f6';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $v->addError('color', 'Boja mora biti u obliku #RRGGBB.');
        }
        $icon = $v->string('icon', 'Ikona', 1, 8, required: false) ?? '📍';
        $department = $v->string('department', 'Nadležna služba', 0, 120, required: false) ?? '';
        $departmentEmail = $v->string('departmentEmail', 'E-pošta službe', 0, 190, required: false);
        if ($departmentEmail !== null && $departmentEmail !== '' && !filter_var($departmentEmail, FILTER_VALIDATE_EMAIL)) {
            $v->addError('departmentEmail', 'Upišite ispravnu adresu e-pošte službe.');
        }
        $active = $v->bool('isActive', 'Aktivna', true);
        $v->throwIfFailed();

        $slug = Str::slug($name, 90);
        if ($this->categories->nameTaken($name, $id) || $this->categories->slugTaken($slug, $id)) {
            throw HttpException::validation(['name' => 'Kategorija s tim nazivom već postoji.']);
        }
        return ['name' => $name, 'slug' => $slug, 'description' => $description, 'color' => strtolower($color),
                'icon' => $icon, 'department' => $department, 'department_email' => $departmentEmail ?: null, 'is_active' => $active];
    }
}
