<?php

namespace App\Http\Controllers\Api\App\Client\Product;

use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\App\Product\FilterRequest;
use App\Services\App\ProductService;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    public function home(): JsonResponse
    {
        return json($this->service->home(), trans('Retrieved successfully'), 200);
    }

    public function index(): JsonResponse
    {
        return json($this->service->index(), trans('Retrieved successfully'), 200);
    }

    public function filter(FilterRequest $request): JsonResponse
    {
        return json($this->service->filter(), trans('Retrieved successfully'), 200);
    }

    public function show(string $type, int $id): JsonResponse
    {
        return json($this->service->show($type, $id), trans('Retrieved successfully'), 200);
    }

    public function showRates(string $type, int $id): JsonResponse
    {
        return json($this->service->showRates($type, $id), trans('Retrieved successfully'), 200);
    }
}
