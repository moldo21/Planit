<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

abstract class ApiController extends Controller
{
    protected const PAGINACION = [
        'page' => ['integer', 'min:1', 'max:1000000'],
        'per_page' => ['integer', 'min:1', 'max:100'],
    ];

    protected function pagina(LengthAwarePaginator $pagina, callable $formatear): JsonResponse
    {
        return response()->json([
            'data' => $pagina->getCollection()->map($formatear)->values(),
            'meta' => [
                'count' => $pagina->count(),
                'total' => $pagina->total(),
                'page' => $pagina->currentPage(),
                'per_page' => $pagina->perPage(),
                'last_page' => $pagina->lastPage(),
            ],
        ]);
    }
}
