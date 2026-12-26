<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\Dashboard\Vendor\Featuer\FeatureResource;

class VariantDetailsResource extends JsonResource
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
            'variant_gallery'   => $this->variant_gallery,
            'is_active'         => $this->is_active,
            'sku'               => $this->sku,
            'barcode'           => $this->barcode,
            'features'          => FeatureResource::collection($this->variantFeatures),
            'price'             => $this->price,
            'available_quantity'=> $this->available_quantity,
            'sold_quantity'     => $this->sold_quantity,
            'created_at'        => $this->created_at?->format('Y-m-d'),
        ];
    }
}
