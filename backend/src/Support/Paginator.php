<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Request;

final class Paginator
{
    public readonly int $page;
    public readonly int $perPage;
    public readonly int $offset;

    public function __construct(Request $request, int $defaultPerPage = 10, int $maxPerPage = 50)
    {
        $this->page = $request->queryInt('page', 1, 1, 100000);
        $this->perPage = $request->queryInt('perPage', $defaultPerPage, 1, $maxPerPage);
        $this->offset = ($this->page - 1) * $this->perPage;
    }

    public function meta(int $total): array
    {
        return [
            'page'       => $this->page,
            'perPage'    => $this->perPage,
            'total'      => $total,
            'totalPages' => max(1, (int) ceil($total / $this->perPage)),
        ];
    }
}
