<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $guarded   = ['id','created_at', 'updated_at'];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class,'product_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class,'variant_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class,'vendor_id');
    }

    protected $with = [
        'product',
        'variant',
        'vendor'
    ];
}
