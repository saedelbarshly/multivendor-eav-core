<?php

namespace App\Models;

use App\Filter\OfferFilter;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Offer extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'is_active' => 'boolean',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'discount' => 'float',
    ];

    public function scopeFilter($query, OfferFilter $filter)
    {
        return $filter->apply($query);
    }

    public function model(): MorphTo
    {
        return $this->morphTo('model', 'model_type', 'model_id', 'id');
    }



    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('start_at')
                    ->orWhere('start_at', '<=', now());
            })
            ->where(function ($q) {
                $q->whereNull('end_at')
                    ->orWhere('end_at', '>=', now());
            });
    }


    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function soldItems(): Attribute
    {
        return Attribute::make(
            get: fn() => (int) $this->orderItems()
                ->whereRelation('order', 'status', OrderStatus::COMPLETED)
                ->sum('quantity')
        );
    }

    /**
     * Get discount value
     */
    public function getDiscount(): float
    {
        return (float) $this->discount;
    }
}
