<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'created_at'            => $this->created_at?->format('Y-m-d'),
            'expiry_date'           => $this->expiry_date?->format('Y-m-d'),
            'is_expired'            => $this->expiry_date && $this->expiry_date->isPast(),
            'batch_number'          => $this->batch_number,
            'initial_quantity'      => $this->initial_quantity,
            'available_quantity'    => $this->available_quantity,
            'sold_quantity'         => $this->sold_quantity,
        ];
    }
}
