<?php

namespace App\Models;

use Modules\Media\Traits\MediaTrait;
use Illuminate\Database\Eloquent\Model;
use App\Enums\{InventoryType, UserType};
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnOrderItem extends Model
{
    use MediaTrait;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'inventory_type'       => InventoryType::class,
        'shipping_cost_by'     => UserType::class,
    ];

    protected array $mediaColumns = [
        'return_images' => [
            'is_single'  => false,
            'type'       => 'image',
            'option'     => 'return_images',
            'default'    => null,
        ],
    ];


    public function returnOrder(): BelongsTo
    {
        return $this->belongsTo(ReturnOrder::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
