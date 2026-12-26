<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Guest extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'guest_id');
    }

    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(CartItem::class, Cart::class, 'guest_id', 'cart_id');
    }

    public function search(): HasMany
    {
        return $this->hasMany(Search::class, 'guest_id');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'guest_id');
    }

    public function favoriteProducts()
    {
        return $this->morphedByMany(
            Product::class,
            'favoritable',
            'favorites'
        );
    }
}
