<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Rate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'product_type'      => $this->product_type,
            'name'              => $this->name,
            'main'              => $this->main,
            'price'             => $this->price,
            'rate'              => $this->avg_rate,
        ];
    }
}
