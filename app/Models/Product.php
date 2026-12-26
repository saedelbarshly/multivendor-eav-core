<?php

namespace App\Models;

use App\Enums\InventoryType;
use App\Enums\ProductType;
use App\Enums\UnitType;
use App\Filter\ProductFilter;
use App\Models\Offer;
use App\Traits\HasOfferDiscounts;
use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Media\Traits\MediaTrait;

class Product extends Model implements TranslatableContract
{
    use  Translatable, MediaTrait, HasOfferDiscounts;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    public $translatedAttributes = ['name', 'description'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_returnable' => 'boolean',
        'is_exchangeable' => 'boolean',
        'is_recommended' => 'boolean',
        'product_type'  => ProductType::class,
        'unit_type' => UnitType::class,
    ];

    protected array $mediaColumns = [
        'main' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'main',
            'default'    => null,
        ],
        'gallery' => [
            'is_single'  => false,
            'type'       => 'image',
            'option'     => 'gallery',
            'default'    => null,
        ]
    ];

    protected $with = [
        'translations',
        'currentPrice',
        'currentOffer',
        'currentVariant'
    ];

    public function scopeLoadRelations($query)
    {
        return $query->with([
            'user',
            'brand',
            'category',
            'subCategory',
            'currentVariant',
        ]);
    }

    public function scopeFilter($query, ProductFilter $filter)
    {
        return $filter->apply($query);
    }

    public function scopeVendor($query)
    {
        return $query->where('user_id', auth('api')->id());
    }

    public function scopeActive($query)
    {
        return $query
            ->where('products.is_active', true)
            ->whereHas('user', function ($q) {
                $q->where('is_active', true)
                    ->where('is_banned', false)
                    ->whereNull('deleted_at');
            })
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('product_type', ProductType::SIMPLE)
                        ->whereExists(function ($subQuery) {
                            $subQuery->selectRaw("
                                COALESCE(SUM(
                                    CASE
                                        WHEN type IN ('in','return') THEN quantity
                                        WHEN type IN ('sale', 'expired') THEN -quantity
                                    END
                                ), 0) as available
                            ")
                                ->from('inventory_movements')
                                ->whereColumn('inventory_movements.model_id', 'products.id')
                                ->where('inventory_movements.model_type', Product::class)
                                ->havingRaw('available > 0');
                        });
                })
                    ->orWhere(function ($q) {
                        $q->where('product_type', ProductType::VARIANT)
                            ->whereHas('variants', function ($q) {
                                $q->active();
                            });
                    });
            });
    }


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


    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn($value) => (float) $this->currentPrice?->price,
        );
    }

    /**
     * Scope to filter products with active discounts
     * Includes both simple products with offers AND variant products where variants have offers
     */
    public function scopeWithActiveOffer($query)
    {
        return $query->where(function ($q) {
            // Simple products: offers directly on the product
            $q->whereHas('offers', function ($offerQuery) {
                $offerQuery->active();
            })
            // OR Variant products: offers on any of the product's variants
            ->orWhereHas('variants.offers', function ($variantOfferQuery) {
                $variantOfferQuery->active();
            });
        });
    }

    /**
     * Scope to add current_price as a subquery column
     */
    public function scopeWithCurrentPrice($query)
    {
        return $query->addSelect([
            'current_price' => Price::select('price')
                ->whereColumn('model_id', 'products.id')
                ->where('model_type', Product::class)
                ->active()
                ->latest()
                ->take(1)
        ]);
    }

    /**
     * Scope to order products by closest price to a given price
     */
    public function scopeOrderByClosestPrice($query, float $price)
    {
        return $query
            ->withCurrentPrice()
            ->orderByRaw('ABS(current_price - ?) ASC', [$price]);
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

    protected function variantAvailableQuantity(): Attribute
    {
        return Attribute::make(
            get: function () {
                return (int) $this->variants->reduce(function ($carry, $variant) {
                    return $carry + $variant->available_quantity;
                }, 0);
            }
        );
    }

    protected function variantSoldQuantity(): Attribute
    {
        return Attribute::make(
            get: function () {
                return (int) $this->variants->reduce(function ($carry, $variant) {
                    return $carry + $variant->sold_quantity;
                }, 0);
            }
        );
    }

    protected function minVariantPrice(): Attribute
    {
        return Attribute::make(
            get: function () {
                $prices = $this->variants->map(fn($variant) => $variant->price)->filter();
                return $prices->isEmpty() ? null : (float) $prices->min();
            }
        );
    }

    protected function maxVariantPrice(): Attribute
    {
        return Attribute::make(
            get: function () {
                $prices = $this->variants->map(fn($variant) => $variant->price)->filter();
                return $prices->isEmpty() ? null : (float) $prices->max();
            }
        );
    }

    protected function variantPriceRange(): Attribute
    {
        return Attribute::make(
            get: function () {
                $min = $this->min_variant_price;
                $max = $this->max_variant_price;

                if ($min === null || $max === null) {
                    return null;
                }

                // If min and max are the same, return single price
                if ($min == $max) {
                    return (string) $min;
                }

                return $min . ' - ' . $max;
            }
        );
    }

    protected function avgRate(): Attribute
    {
        return Attribute::make(
            get: fn() => round($this->ratings()->published()->avg('rating'), 1)
        );
    }



    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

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


    public function brand(): belongsTo
    {
        return $this->belongsTo(Brand::class);
    }
    public function category(): belongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
    public function subCategory(): belongsTo
    {
        return $this->belongsTo(Category::class, 'sub_category_id');
    }

    public function ratings()
    {
        return $this->morphMany(Rate::class, 'rateable');
    }

    public function variantFeatures(): HasManyThrough
    {
        return $this->hasManyThrough(VariantFeature::class, Variant::class);
    }

    public function features()
    {
        return Feature::query()
            ->join('variant_features', 'features.id', '=', 'variant_features.feature_id')
            ->join('variants', 'variant_features.variant_id', '=', 'variants.id')
            ->where('variants.product_id', $this->id)
            ->select('features.*')
            ->distinct();
    }

    public function variants()
    {
        return $this->hasMany(Variant::class);
    }

    public function orderItem(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function currentVariant(): HasOne
    {
        return $this->hasOne(Variant::class)
            ->active()
            ->orderByDesc(
                Offer::selectRaw('COUNT(*)')
                    ->whereColumn('model_id', 'variants.id')
                    ->where('model_type', Variant::class)
                    ->active()
            )
            ->orderByDesc(
                InventoryMovement::selectRaw("
                    COALESCE(SUM(
                        CASE
                            WHEN type IN ('in','return') THEN quantity
                            WHEN type IN ('sale', 'expired') THEN -quantity
                        END
                    ), 0)
                ")
                    ->whereColumn('model_id', 'variants.id')
                    ->where('model_type', Variant::class)
            );
    }

    public function isFavorite(): bool
    {
        try {
            $client = User::getUserOrGuest();
        } catch (HttpResponseException $e) {
            return false;
        }

        return $this->favorites()
            ->when($client instanceof User, fn($q) => $q->where('user_id', $client->id))
            ->when($client instanceof Guest, fn($q) => $q->where('guest_id', $client->id))
            ->exists();
    }

    public function favorites()
    {
        return $this->morphMany(Favorite::class, 'favoritable');
    }
}
