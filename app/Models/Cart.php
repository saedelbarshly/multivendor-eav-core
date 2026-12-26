<?php

namespace App\Models;

use App\Enums\DeliveryMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    protected $guarded   = ['id','created_at', 'updated_at'];

    protected $attributes = [
        'delivery_method' => 'delivery',
    ];

    protected $casts = [
        'delivery_method' => DeliveryMethod::class,
    ];

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }
}
