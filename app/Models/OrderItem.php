<?php

namespace App\Models;

use App\Casts\ModelCast;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'product_data'   => ModelCast::class . ':' . \App\Models\Product::class,
        'variant_data' => ModelCast::class . ':' . \App\Models\Variant::class,
    ];

    protected array $resolvedRelations = [
        'product' => 'product_data',
        'variant' => 'variant_data',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function returnOrderItem(): HasOne
    {
        return $this->hasOne(ReturnOrderItem::class);
    }

    /** The units that the client did not ask to return yet. A rejected return does not count. */
    public function returnableQuantity(): int
    {
        $returned = ReturnOrderItem::where('order_item_id', $this->id)
            ->whereHas('returnOrder', fn ($query) => $query
                ->where('type', ReturnType::RETURN)
                ->whereNot('status', ReturnStatus::REJECTED))
            ->sum('quantity');

        return $this->quantity - (int) $returned;
    }

    /**
     * Get product data, falling back to snapshot if product is deleted
     */
    public function getProductResolvedAttribute()
    {
        return $this->product ?? $this->product_data;
    }

    /**
     * Get variant data, falling back to snapshot if variant is deleted
     */
    public function getVariantResolvedAttribute()
    {
        return $this->variant ?? $this->variant_data;
    }

    /**
     * Get the discount percentage that was applied
     */
    public function getDiscountPercentageAttribute(): float
    {
        // Use the offer_discount column (which stores the percentage)
        return (float) ($this->attributes['offer_discount'] ?? 0);
    }

    /**
     * Get the discount value (amount saved)
     */
    public function getDiscountAttribute(): float
    {
        return (float) ($this->attributes['offer_discount'] ?? 0);
    }

    /**
     * Get the price after discount was applied (unit_price is already after discount)
     */
    public function getPriceAfterDiscountAttribute(): float
    {
        return (float) $this->attributes['unit_price'];
    }


}
