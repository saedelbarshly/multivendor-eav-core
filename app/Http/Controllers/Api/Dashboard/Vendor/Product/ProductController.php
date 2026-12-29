<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Product;

use App\Models\Product;
use App\Filter\ProductFilter;
use App\Models\ReturnOrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Api\BaseApiController;
use App\Services\Dashboard\Report\VendorProductService as ReportProductService;
use App\Services\Dashboard\Product\ProductService;
use App\Services\General\RateService;
use App\Http\Resources\Api\Dashboard\Vendor\Product\InventoryMovementResource;
use App\Http\Requests\Api\Dashboard\Vendor\Product\{PriceRequest, OfferRequest, ProductRequest, InventoryRequest};
use App\Http\Resources\Api\Dashboard\Vendor\Product\{ProductResource, ProductDetailsResource, PriceResource, OfferResource, InventoryResource};

class ProductController extends BaseApiController
{
    protected ProductService $productService;

    public function __construct(ProductService $productService)
    {
        parent::__construct(Product::class, ProductResource::class, ProductDetailsResource::class, ProductRequest::class);
        $this->productService = $productService;
    }

    public function index()
    {
        $productFilter = resolve(ProductFilter::class);
        $products = Product::vendor()->with('media')->filter($productFilter)
            ->paginate(request()->per_page ?? 10);
        ProductResource::wrap('products');
        return json(ProductResource::collection($products)->response()->getData(true), trans('success'), 200);
    }

    protected function queryWithoutPagination()
    {
        return Product::vendor();
    }

    public function syncRelation($model): void
    {
        $this->productService->syncProductRelations($model, request()->all());
    }

    public function toggleActive($id): JsonResponse
    {
        return $this->toggle($id, 'is_active');
    }
    public function toggleReturn($id): JsonResponse
    {
        return $this->toggle($id, 'is_returnable');
    }
    public function toggleExchange($id): JsonResponse
    {
        return $this->toggle($id, 'is_exchangeable');
    }

    public function toggleRecommended($id): JsonResponse
    {
        return $this->toggle($id, 'is_recommended');
    }

    public function price(PriceRequest $request, Product $product): JsonResponse
    {
        $data = $this->productService->updatePrice($product, $request->validated());
        return json(PriceResource::make($data), trans('Price updated successfully'));
    }

    public function offer(OfferRequest $request, Product $product): JsonResponse
    {
        DB::beginTransaction();
        try {
            $offerData = [
                'discount'  => $request->discount,
                'start_at'  => $request->start_at . ' 00:00:00',
                'end_at'    => $request->end_at . ' 23:59:59',
                'quantity'  => $request->quantity ?? 0,
                'is_active' => true,
            ];

            $data = $this->productService->updateOffer($product, $offerData);
            
            DB::commit();
            return json(OfferResource::make($data), trans('Offer updated successfully'));
        } catch (\Throwable $e) {
            DB::rollBack();
            return json(null, trans('Failed to update offer') . ': ' . $e->getMessage(), 'error', 400);
        }
    }

    public function deactiveOffer(Product $product, $offer): JsonResponse
    {
        $offer = $this->productService->deactivateOffer($product, $offer);
        return json(OfferResource::make($offer), trans('Offer de-activated successfully'));
    }

    public function inventory(
        InventoryRequest $request,
        Product $product
    ): JsonResponse {
        DB::beginTransaction();
        try {
            $data = $this->productService->createInventory($product, $request->validated());
            DB::commit();
            return json(InventoryResource::make($data), trans('Inventory batch created successfully'), 'success', 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            log_activity('error', [
                'message' => 'Inventory batch creation failed',
                'error'   => $e->getMessage(),
            ]);
            return json(null, trans('Failed to create inventory'), 'error', 400);
        }
    }

    public function getPrices($model, $id)
    {
        $prices = $this->productService->getPrices($model, $id);
        PriceResource::wrap('prices');
        return json(PriceResource::collection($prices)->response()->getData(true), trans('Retrieved successfully'));
    }

    public function getOffers($model, $id)
    {
        $offers = $this->productService->getOffers($model, $id);
        OfferResource::wrap('offers');
        return json(OfferResource::collection($offers)->response()->getData(true), trans('Retrieved successfully'));
    }

    public function getInventories($model, $id)
    {
        $inventories = $this->productService->getInventories($model, $id);
        InventoryResource::wrap('inventories');
        return json(InventoryResource::collection($inventories)->response()->getData(true), trans('Retrieved successfully'));
    }


    public function getInventoryMovements($model, $id): JsonResponse
    {
        $inventoryMovements = $this->productService->getInventoryMovements($model, $id);
        InventoryMovementResource::wrap('inventory_movements');
        return json(InventoryMovementResource::collection($inventoryMovements)->response()->getData(true), trans('Retrieved successfully'));
    }

    /**
     * Get the ratings of a specific product
     */
    public function rates(RateService $rateService, Product $product): JsonResponse
    {
        return json($rateService->showRates('product', $product->id), trans('Retrieved successfully'));
    }

    /**
     * Get statistics for a specific product (must belong to vendor)
     */
    public function productStatistics($id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $productService = app(ReportProductService::class);

        $statistics = $productService->statisticsForProduct($product);

        return json($statistics, trans('Retrieved successfully'));
    }

    /**
     * Delete a product - Override to prevent deletion if product has active orders or returns
     */
    public function destroy($id): JsonResponse
    {
        $product = Product::vendor()->findOrFail($id);

        // Define statuses that prevent deletion
        $restrictedOrderStatuses = [
            \App\Enums\OrderStatus::PENDING,
            \App\Enums\OrderStatus::PROCESSING,
            \App\Enums\OrderStatus::SHIPPED,
            \App\Enums\OrderStatus::PREPARING,
            \App\Enums\OrderStatus::IN_WAREHOUSE,
            \App\Enums\OrderStatus::OUT_FOR_DELIVERY,
        ];

        $restrictedReturnStatuses = [
            \App\Enums\ReturnStatus::PENDING,
            \App\Enums\ReturnStatus::APPROVED,
            \App\Enums\ReturnStatus::PICKED,
        ];

        // Check if product has orders with restricted statuses
        $hasActiveOrders = $product->orderItem()
            ->whereHas('order', function ($query) use ($restrictedOrderStatuses) {
                $query->whereIn('status', $restrictedOrderStatuses);
            })
            ->exists();

        if ($hasActiveOrders) {
            return json(null, trans('Cannot delete product with active orders'), 'error', 400);
        }

        // Check if product has return orders with restricted statuses
        $hasActiveReturns = ReturnOrderItem::where('product_id', $product->id)
            ->whereHas('returnOrder', function ($query) use ($restrictedReturnStatuses) {
                $query->whereIn('status', $restrictedReturnStatuses);
            })
            ->exists();

        if ($hasActiveReturns) {
            return json(null, trans('Cannot delete product with active return orders'), 'error', 400);
        }

        // If no restrictions, proceed with deletion
        try {
            $product->delete();
            return json([], trans('Record deleted successfully'), 'success', 200);
        } catch (\Exception $e) {
            return json(null, trans('An error occurred: ' . $e->getMessage()), 'error', 500);
        }
    }
}
