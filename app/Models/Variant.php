<?php

namespace App\Models;

use App\Enums\InventoryType;
use App\Models\Feature;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Offer;
use App\Models\OrderItem;
use App\Models\Price;
use App\Models\Product;
use App\Models\VariantFeature;
use App\Traits\HasOfferDiscounts;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Modules\Media\Traits\MediaTrait;

class Variant extends Model
{
    use MediaTrait, HasOfferDiscounts;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected array $mediaColumns = [
        'variant_main' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'variant_main',
            'default'    => null,
        ],
        'variant_gallery' => [
            'is_single'  => false,
            'type'       => 'image',
            'option'     => 'variant_gallery',
            'default'    => null,
        ]
    ];

    protected $with = [
        'currentPrice',
        'currentOffer',
        'features',
        'variantFeatures',
    ];


    public function mediaOwnerId(): ?int
    {
        return $this->product?->user_id;
    }

    public function scopeActive($query)
    {
        return $query
            ->where('is_active', true)
            ->whereExists(function ($q) {
                $q->selectRaw("
                    COALESCE(SUM(
                        CASE
                            WHEN type IN ('in','return') THEN quantity
                            WHEN type IN ('sale', 'expired') THEN -quantity
                        END
                    ), 0) as available
                ")
                    ->from('inventory_movements')
                    ->whereColumn('inventory_movements.model_id', 'variants.id')
                    ->where('inventory_movements.model_type', Variant::class)
                    ->havingRaw('available > 0');
            });
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function orderItem(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }


    public function variantFeatures()
    {
        return $this->hasMany(VariantFeature::class, 'variant_id');
    }

    public function features()
    {
        return $this->belongsToMany(Feature::class, 'variant_features', 'variant_id', 'feature_id')
            ->withPivot('feature_value_id');
    }

    // Polymorphic relationships
    public function prices(): MorphMany
    {
        return $this->morphMany(Price::class, 'model');
    }

    public function offers(): MorphMany
    {
        return $this->morphMany(Offer::class, 'model');
    }

    public function inventories(): MorphMany
    {
        return $this->morphMany(Inventory::class, 'model');
    }

    public function inventoryMovements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'model');
    }

    // Current active relationships
    public function currentPrice(): MorphOne
    {
        return $this->morphOne(Price::class, 'model')->ofMany(
            ['id' => 'max'],
            fn($q) => $q->active()
        );
    }

    public function currentOffer(): MorphOne
    {
        return $this->morphOne(Offer::class, 'model')->ofMany(
            ['id' => 'max'],
            fn($q) => $q->active()
        );
    }

    // Accessors
    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn($value) => (float) $this->currentPrice?->price,
        );
    }

    protected function availableQuantity(): Attribute
    {
        return Attribute::make(
            get: function () {
                $total = $this->inventoryMovements()
                    ->selectRaw("
                        COALESCE(SUM(
                            CASE
                                WHEN type IN ('in', 'return') THEN quantity
                                WHEN type IN ('sale', 'expired') THEN -quantity
                            END
                        ), 0) as total
                    ")
                    ->value('total');

                return (int) max(0, $total ?? 0);
            }
        );
    }

    protected function soldQuantity(): Attribute
    {
        return Attribute::make(
            get: fn() => (int) $this->inventoryMovements()
                ->selectRaw('
                    COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0) - 
                    COALESCE(SUM(CASE WHEN type = ? THEN quantity ELSE 0 END), 0) as net_sold
                ', [InventoryType::SALE->value, InventoryType::RETURN->value])
                ->value('net_sold')
        );
    }
}
