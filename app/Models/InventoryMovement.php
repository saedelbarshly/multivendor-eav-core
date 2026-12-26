<?php

namespace App\Models;

use App\Enums\InventoryType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class InventoryMovement extends Model
{
    protected $guarded = ['id','created_at','updated_at'];
    protected $casts = [
        'type' => InventoryType::class,
    ];

    public function model(): MorphTo
    {
        return $this->morphTo('model', 'model_type', 'model_id', 'id');
    }

    public function inventory()
    {
        return $this->belongsTo(Inventory::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }
}
