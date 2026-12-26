<?php

namespace App\Http\Resources\Api\App\Product;

use App\Enums\ProductType;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\App\Featuer\FeatureResource;
use App\Http\Resources\Api\General\SimpleBrandResource;

class SimpleProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return match ($this->product_type) {
            ProductType::SIMPLE   => $this->simpleProductData(),
            ProductType::VARIANT  => $this->variantProductData(),
            default               => $this->baseProductData(),
        };
    }
    private function baseProductData(): array
    {
        return [
            'id'                   => $this->id,
            'unit_type'            => $this->unit_type,
            'unit_type_translation'=> $this->unit_type->getLabel(),
            'product_type'         => $this->product_type,
            'main'                 => $this->main,
            'rate'                 => $this->avg_rate,
            'is_favorite'          => $this->isFavorite(),
            'brand'                => SimpleBrandResource::make($this->brand),
            'name'                 => (string) $this->name,
            'description'          => (string) $this->description,
        ];
    }

    private function simpleProductData(): array
    {
        $isDiscountActive = $this->isDiscountActive();
        return array_merge($this->baseProductData(), [
            'price'                => (float) $this->price,
            'available_quantity'   => (int) $this->available_quantity,
            'price_after_discount' => $this->when($isDiscountActive, fn() => (float) $this->price_after_discount),
            'discount'             => $this->when($isDiscountActive, fn() => (float) $this->currentDiscount),
        ]);
    }

    private function variantProductData(): array
    {
        $isDiscountActive = $this->currentVariant->isDiscountActive();
        return array_merge($this->baseProductData(), [
            'variant_id'           => $this->currentVariant->id,
            'features'             => FeatureResource::collection($this->currentVariant->variantFeatures),
            'price'                => (float) $this->currentVariant->price,
            'available_quantity'   => (int) $this->currentVariant->available_quantity,
            'price_after_discount' => $this->when($isDiscountActive, fn() => (float) $this->currentVariant->price_after_discount),
            'discount'             => $this->when($isDiscountActive, fn() => (float) $this->currentVariant->currentDiscount),
        ]);
    }
}
