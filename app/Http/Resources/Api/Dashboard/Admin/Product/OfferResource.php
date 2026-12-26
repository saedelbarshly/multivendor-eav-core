<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Product;


use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'discount' => $this->discount,
            'start_at' => $this->start_at?->format('Y-m-d'),
            'end_at' => $this->end_at?->format('Y-m-d'),
            'is_active' => $this->is_active && (!$this->end_at || $this->end_at->isFuture()),
            'created_at' => $this->created_at?->format('Y-m-d'),
            'sold_items' => $this->sold_items,
        ];
    }
}
