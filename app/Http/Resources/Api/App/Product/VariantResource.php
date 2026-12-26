<?php

namespace App\Http\Resources\Api\App\Product;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\App\Featuer\FeatureResource;

class VariantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isDiscountActive = $this->isDiscountActive();
        return [
            'id'                => $this->id,
            'variant_gallery'   => $this->variant_gallery,
            'is_discount_active'=> $isDiscountActive,
            'features'          => FeatureResource::collection($this->variantFeatures),
            'price'             => $this->price,
            'available_quantity'=> $this->available_quantity,
            'discount'          => $this->when($isDiscountActive, fn() => (float) $this->currentDiscount),
            'price_after_discount'=> $this->when($isDiscountActive, fn() => (float) $this->price_after_discount),
        ];
    }
}
