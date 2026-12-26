<?php

namespace App\Models;

use App\Enums\InventoryType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Inventory extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];
    protected $casts = [
        'expiry_date' => 'datetime',
    ];

    protected function availableQuantity(): Attribute
    {
        return Attribute::make(
            get: function () {
                return (int) ($this->movements()
                    ->selectRaw("
                    COALESCE(SUM(
                        CASE
                            WHEN type IN ('in','return') THEN quantity
                            WHEN type IN ('sale','expired') THEN -quantity
                        END
                    ),0) as total
                ")
                    ->value('total') ?? 0);
            }
        );
    }


    protected function soldQuantity(): Attribute
    {
        return Attribute::make(
            get: fn() =>
            (int) $this->movements()
                ->where('type', InventoryType::SALE)
                ->sum('quantity')
        );
    }


    public function model(): MorphTo
    {
        return $this->morphTo('model', 'model_type', 'model_id', 'id');
    }

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class);
    }
}
