<?php

namespace App\Services\Dashboard\Product;

use App\Enums\InventoryType;
use App\Enums\ProductType;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Offer;
use App\Models\Price;
use App\Models\Product;
use App\Models\Variant;

class ProductService
{
    /**
     * Sync product relations (price, offer, inventory, variants)
     */
    public function syncProductRelations(Product $model, array $requestData): void
    {
        if ($model->product_type == ProductType::SIMPLE) {
            $this->syncSimpleProductRelations($model, $requestData);
        }

        if ($model->product_type == ProductType::VARIANT && isset($requestData['variants'])) {
            $this->syncProductVariants($model, $requestData['variants']);
        }
    }

    /**
     * Sync relations for simple products (price, offer, inventory)
     */
    protected function syncSimpleProductRelations(Product $model, array $requestData): void
    {
        // Sync price
        if (isset($requestData['price'])) {
            $model->prices()->update(['is_active' => false]);
            $model->prices()->create([
                'price' => $requestData['price'],
                'is_active' => true
            ]);
        }

        // Sync offer
        if (isset($requestData['offer'])) {
            $offerData = $requestData['offer'];
            $model->offers()->update(['is_active' => false]);

            // Create offer with discount
            $model->offers()->create([
                'discount' => $offerData['discount'] ?? 0,
                'start_at' => $offerData['start_at'] ?? null,
                'end_at'   => $offerData['end_at'] ?? null,
                'quantity' => $offerData['quantity'] ?? 0,
                'is_active' => true
            ]);
        }

        // Sync inventory
        if (isset($requestData['inventory'])) {
            $inventoryData = $requestData['inventory'];
            $inventory = $model->inventories()->create([
                'batch_number'     => $inventoryData['batch_number'] ?? null,
                'expiry_date'      => $inventoryData['expiry_date'] ?? null,
                'initial_quantity' => $inventoryData['initial_quantity'] ?? 0,
            ]);

            InventoryMovement::create([
                'model_id'     => $model->id,
                'model_type'   => get_class($model),
                'inventory_id' => $inventory->id,
                'type'         => InventoryType::IN,
                'quantity'     => $inventoryData['initial_quantity'] ?? 0,
            ]);
        }
    }

    /**
     * Sync variants for variant products
     */
    public function syncProductVariants(Product $product, array $variantsData): void
    {
        foreach ($variantsData as $variantData) {
            $variant = $product->variants()->create([
                'sku' => $variantData['sku'] ?? null,
                'barcode' => $variantData['barcode'] ?? null,
            ]);

            // Attach features (array of objects with feature_id and feature_value_id)
            if (isset($variantData['features']) && is_array($variantData['features'])) {
                foreach ($variantData['features'] as $feature) {
                    $variant->variantFeatures()->create([
                        'feature_id' => $feature['feature_id'],
                        'feature_value_id' => $feature['feature_value_id'],
                    ]);
                }
            }

            // Add variant gallery
            if (isset($variantData['variant_gallery']) && is_array($variantData['variant_gallery'])) {
                $variant->syncMedia($variantData['variant_gallery'], 'variant_gallery');
            }

            // Add price
            if (isset($variantData['price'])) {
                $variant->prices()->create([
                    'price' => $variantData['price'],
                    'is_active' => true,
                ]);
            }

            // Add offer
            if (isset($variantData['offer']) && is_array($variantData['offer'])) {
                $variant->offers()->create(array_filter([
                    'discount' => $variantData['offer']['discount'] ?? 0,
                    'start_at' => $variantData['offer']['start_at'] ?? null,
                    'end_at'   => $variantData['offer']['end_at'] ?? null,
                    'quantity' => $variantData['offer']['quantity'] ?? 0,
                    'is_active' => true
                ], fn($value, $key) => $key === 'is_active' || !is_null($value), ARRAY_FILTER_USE_BOTH));
            }

            // Add inventory
            if (isset($variantData['inventory']) && is_array($variantData['inventory'])) {
                $inventory = $variant->inventories()->create($variantData['inventory']);
                InventoryMovement::create([
                    'model_id' => $variant->id,
                    'model_type' => Variant::class,
                    'inventory_id' => $inventory->id,
                    'type' => InventoryType::IN,
                    'quantity' => $variantData['inventory']['initial_quantity'] ?? 0,
                ]);
            }
        }
    }

    /**
     * Update product price
     */
    public function updatePrice(Product $product, array $priceData): Price
    {
        $product->prices()->update(['is_active' => false]);
        $price = $product->prices()->create($priceData);
        return $price;
    }

    /**
     * Update product offer
     */
    public function updateOffer(Product $product, array $offerData): Offer
    {
        // Deactivate previous offers
        $product->offers()->update(['is_active' => false]);

        // Create new offer with discount
        $offer = $product->offers()->create($offerData);

        return $offer;
    }

    /**
     * Deactivate an offer of the product
     */
    public function deactivateOffer(Product $product, $offerId): Offer
    {
        $offer = $product->offers()->findOrFail($offerId);
        $offer->update(['is_active' => false]);
        return $offer;
    }

    /**
     * Create inventory batch with initial movement
     */
    public function createInventory(Product $product, array $inventoryData): Inventory
    {
        $inventory = Inventory::create($inventoryData + [
            'model_id'   => $product->id,
            'model_type' => get_class($product),
        ]);

        InventoryMovement::create([
            'model_id'     => $product->id,
            'model_type'   => get_class($product),
            'inventory_id' => $inventory->id,
            'type'         => InventoryType::IN,
            'quantity'     => $inventoryData['initial_quantity'],
        ]);

        return $inventory;
    }

    /**
     * Get model class from string
     */
    public function getModelClass(string $modelType): string
    {
        return $modelType === 'product' ? Product::class : Variant::class;
    }

    /**
     * Get prices for a model
     */
    public function getPrices(string $modelType, int $modelId)
    {
        $modelClass = $this->getModelClass($modelType);

        return Price::where('model_id', $modelId)
            ->where('model_type', $modelClass)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get offers for a model
     */
    public function getOffers(string $modelType, int $modelId)
    {
        $modelClass = $this->getModelClass($modelType);

        return Offer::where('model_id', $modelId)
            ->where('model_type', $modelClass)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get inventories for a model
     */
    public function getInventories(string $modelType, int $modelId)
    {
        $modelClass = $this->getModelClass($modelType);

        return Inventory::where('model_id', $modelId)
            ->where('model_type', $modelClass)
            ->orderBy('expiry_date', 'desc')
            ->paginate(10);
    }

    /**
     * Get inventory movements for a model
     */
    public function getInventoryMovements(string $modelType, int $modelId)
    {
        $modelClass = $this->getModelClass($modelType);

        return InventoryMovement::where('model_id', $modelId)
            ->where('model_type', $modelClass)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }
}
