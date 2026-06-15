<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ProductCollection extends ResourceCollection
{

    public $collects = ProductResource::class;

    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection,
        ];
    }

    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'meta' => [
                'current_page' => $paginated['current_page'] ?? null,
                'last_page'    => $paginated['last_page'] ?? null,
                'per_page'     => $paginated['per_page'] ?? null,
                'total'        => $paginated['total'] ?? null,
            ],
        ];
    }
}
