<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Product;

use App\Enums\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Calculate total sold items from completed orders
        $totalSold = (int) $this->orderItems()
            ->whereRelation('order', 'status', OrderStatus::COMPLETED)
            ->sum('quantity');

        // Calculate returned items (only count delivered returns as they are actually returned)
        $returnedItems = (int) $this->orderItems()
            ->whereRelation('order', 'status', OrderStatus::COMPLETED)
            ->whereHas('returnOrderItem', function ($query) {
                $query->whereHas('returnOrder', function ($q) {
                    $q->where('status', \App\Enums\ReturnStatus::DELIVERED);
                });
            })
            ->withSum('returnOrderItem', 'quantity')
            ->get()
            ->sum('return_order_item_sum_quantity');

        return [
            'id'            => $this->id,
            'price'         => (float) $this->price,
            'created_at'    => $this->created_at?->format('Y-m-d'),
            'is_active'     => $this->is_active,
            'sold_items'    => max(0, $totalSold - $returnedItems), // Ensure it doesn't go negative
        ];
    }
}
