<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Models\Variant;
use App\Services\Dashboard\Product\ProductService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

class ProductOwnerMiddleware
{
    public function __construct(private readonly ProductService $productService)
    {
    }

    /**
     * Handle an incoming request.
     *
     * The product or variant in the url must belong to the logged-in vendor.
     * The controller checks that a variant belongs to the product before it.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $record = $this->ownRecord($request->route());

        if ($record && !$record->exists()) {
            return json(null, trans('Record not found'), 'fail', 404);
        }

        return $next($request);
    }

    /**
     * The query for the record in the url, or null for a url without one.
     */
    private function ownRecord(Route $route): ?Builder
    {
        // products/{model}/{id}/get-prices, get-offers, ...
        if ($route->hasParameter('model')) {
            $id = $route->parameter('id');

            return $this->productService->getModelClass($route->parameter('model')) === Product::class
                ? Product::vendor()->whereKey($id)
                : Variant::whereKey($id)->whereHas('product', fn ($product) => $product->vendor());
        }

        if ($route->hasParameter('product')) {
            $product = $route->parameter('product');

            // Already a model where the controller asks for one
            return Product::vendor()->whereKey($product instanceof Product ? $product->id : $product);
        }

        return null;
    }
}
