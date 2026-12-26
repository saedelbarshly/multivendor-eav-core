<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\Dashboard\Admin\Featuer\FeatureResource;

class VariantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'is_active'         => $this->is_active,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'features' => FeatureResource::collection($this->variantFeatures),
            'price' => $this->price,
            'available_quantity' => $this->available_quantity,
            'sold_quantity' => $this->sold_quantity,
        ];
    }
}
