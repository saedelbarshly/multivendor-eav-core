<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Product;


use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OfferDiscountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'client_type'     => $this->client_type,
            'discount'        => $this->discount,
            'discount_amount' => $this->discount_amount,
            'sold_items'      => $this->sold_items,
        ];
    }
}
