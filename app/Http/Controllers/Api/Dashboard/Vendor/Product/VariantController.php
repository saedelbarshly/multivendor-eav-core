<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Product;

use App\Models\Product;
use App\Models\Variant;
use App\Enums\InventoryType;
use App\Models\InventoryMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dashboard\Vendor\Product\{VariantRequest, PriceRequest, OfferRequest, InventoryRequest};
use App\Http\Resources\Api\Dashboard\Vendor\Product\{VariantResource, VariantDetailsResource};
use App\Http\Resources\Api\Dashboard\Vendor\Product\OfferResource;

class VariantController extends Controller
{
    /**
     * List all variants for a product
     */
    public function index(Product $product): JsonResponse
    {
        $variants = $product->variants()->paginate(request()->input('perPage', 15));
        VariantResource::wrap('variants');
        return json(VariantResource::collection($variants)->response()->getData(true), trans('success'), 200);
    }

    /**
     * Store a new variant
     */
    public function store(VariantRequest $request, Product $product): JsonResponse
    {
        DB::beginTransaction();
        try {
            // Create variant
            $variant = $product->variants()->create($request->only([
                'sku',
                'barcode',
            ]));

            // Sync features (array of objects with feature_id and feature_value_id)
            foreach ($request->input('features', []) as $feature) {
                $variant->variantFeatures()->create([
                    'feature_id' => $feature['feature_id'],
                    'feature_value_id' => $feature['feature_value_id'],
                ]);
            }

            // Sync relations (price, offer, inventory)
            $this->syncRelation($variant, $request);

            DB::commit();

            return json(new VariantDetailsResource($variant), trans('Variant created successfully'), 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], 'An error occurred: ' . $e->getMessage(), 'error', 500);
        }
    }

    /**
     * Show variant details
     */
    public function show(Product $product, Variant $variant): JsonResponse
    {
        // Ensure variant belongs to product
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        return json(new VariantDetailsResource($variant), trans('success'), 200);
    }

    /**
     * Update variant
     */
    public function update(VariantRequest $request, Product $product, Variant $variant): JsonResponse
    {
        // Ensure variant belongs to product
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        DB::beginTransaction();
        try {
            // Update variant
            $variant->update($request->only([
                'sku',
                'barcode',
            ]));

            // Update features if provided
            if ($request->filled('features')) {
                $variant->variantFeatures()->delete();
                foreach ($request->input('features', []) as $feature) {
                    $variant->variantFeatures()->create([
                        'feature_id' => $feature['feature_id'],
                        'feature_value_id' => $feature['feature_value_id'],
                    ]);
                }
            }

            // Sync relations
            $this->syncRelation($variant, $request);

            DB::commit();

            return json(new VariantDetailsResource($variant), trans('Variant updated successfully'), 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return json([], 'An error occurred: ' . $e->getMessage(), 'error', 500);
        }
    }

    /**
     * Delete variant
     */
    public function destroy(Product $product, Variant $variant): JsonResponse
    {
        // Ensure variant belongs to product
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        try {
            $variant->delete();
            return json([], trans('Variant deleted successfully'), 200);
        } catch (\Exception $e) {
            return json([], 'An error occurred: ' . $e->getMessage(), 'error', 500);
        }
    }

    /**
     * Sync variant relations (price, offer, inventory, variant_gallery)
     */
    protected function syncRelation($variant, $request): void
    {
        if ($request->filled('price')) {
            $variant->prices()->update(['is_active' => false]);
            $variant->prices()->create([
                'price' => $request->price,
                'is_active' => true
            ]);
        }

        if ($request->filled('offer')) {
            $offerData = $request->input('offer');
            $variant->offers()->update(['is_active' => false]);
            $variant->offers()->create([
                'discount' => $offerData['discount'] ?? 0,
                'start_at' => $offerData['start_at'] ?? null,
                'end_at'   => $offerData['end_at'] ?? null,
                'quantity' => $offerData['quantity'] ?? 0,
                'is_active' => true
            ]);
        }

        if ($request->filled('inventory')) {
            $inventoryData = $request->input('inventory');
            $inventory = $variant->inventories()->create([
                'batch_number' => $inventoryData['batch_number'] ?? null,
                'expiry_date'  => $inventoryData['expiry_date'] ?? null,
                'initial_quantity' => $inventoryData['initial_quantity'] ?? 0,
            ]);

            InventoryMovement::create([
                'model_id'          => $variant->id,
                'model_type'        => get_class($variant),
                'inventory_id'      => $inventory->id,
                'type'              => InventoryType::IN,
                'quantity'          => $inventoryData['initial_quantity'] ?? 0,
            ]);
        }

        // Add variant gallery
        if ($request->filled('variant_gallery')) {
            $variant->syncMedia($request->input('variant_gallery'), 'variant_gallery');
        }
    }

    /**
     * Toggle active status
     */
    public function toggleActive(Product $product, $variantId): JsonResponse
    {
        $variant = $product->variants()->findOrFail($variantId);
        $variant->is_active = !$variant->is_active;
        $variant->save();
        return json(new VariantResource($variant), trans('Variant status updated successfully'));
    }

    /**
     * Toggle returnable status
     */
    public function toggleReturn(Product $product, $variantId): JsonResponse
    {
        $variant = $product->variants()->findOrFail($variantId);
        $variant->is_returnable = !$variant->is_returnable;
        $variant->save();
        return json(new VariantResource($variant), trans('Variant status updated successfully'));
    }

    /**
     * Toggle exchangeable status
     */
    public function toggleExchange(Product $product, $variantId): JsonResponse
    {
        $variant = $product->variants()->findOrFail($variantId);
        $variant->is_exchangeable = !$variant->is_exchangeable;
        $variant->save();
        return json(new VariantResource($variant), trans('Variant status updated successfully'));
    }

    /**
     * Add/update variant price
     */
    public function price(PriceRequest $request, Product $product, Variant $variant): JsonResponse
    {
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        $variant->prices()->update(['is_active' => false]);
        $variant->prices()->create($request->validated());
        return json(null, trans('Price updated successfully'));
    }

    public function offer(OfferRequest $request, Product $product, Variant $variant): JsonResponse
    {
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        $offerData = $request->validated();

        try {
            $offer = DB::transaction(function () use ($variant, $offerData) {

                // Deactivate previous offers
                $variant->offers()->update(['is_active' => false]);

                // Create new offer
                return $variant->offers()->create([
                    'discount'  => $offerData['discount'] ?? 0,
                    'start_at'  => $offerData['start_at'] ?? null,
                    'end_at'    => $offerData['end_at'] ?? null,
                    'quantity'  => $offerData['quantity'] ?? 0,
                    'is_active' => true,
                ]);
            });

            return json(
                OfferResource::make($offer),
                trans('Offer updated successfully')
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            return json(null, trans('Failed to update offer'), 'error', 400);
        }
    }

    /**
     * Add variant inventory
     */
    public function inventory(InventoryRequest $request, Product $product, Variant $variant): JsonResponse
    {
        if ($variant->product_id !== $product->id) {
            return json([], 'Variant not found', 'error', 404);
        }

        DB::beginTransaction();
        try {
            $inventory = $variant->inventories()->create($request->validated());

            InventoryMovement::create([
                'model_id'         => $variant->id,
                'model_type'       => get_class($variant),
                'inventory_id'     => $inventory->id,
                'type'             => InventoryType::IN,
                'quantity'         => $request->initial_quantity,
            ]);

            DB::commit();
            return json(null, trans('Inventory batch created successfully'), 'success', 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return json(null, trans('Failed to create inventory'), 'error', 400);
        }
    }
}
