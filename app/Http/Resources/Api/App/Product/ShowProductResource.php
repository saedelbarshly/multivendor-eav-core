<?php

namespace App\Http\Resources\Api\App\Product;

use App\Enums\ProductType;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\VendorResource;
use App\Http\Resources\Api\General\SimpleBrandResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;

class ShowProductResource extends JsonResource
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
            'product_type'         => $this->product_type,
            'unit_type'            => $this->unit_type,
            'unit_type_translation'=> $this->unit_type->getLabel(),
            'main'                 => $this->main,
            'is_favorite'          => $this->isFavorite(),
            'name'                 => (string) $this->name,
            'description'          => (string) $this->description,
            'vendor'               => VendorResource::make($this->user),
            'brand'                => SimpleBrandResource::make($this->brand),
            'category'             => SimpleCategoryResource::make($this->category),
            'sub_category'         => SimpleCategoryResource::make($this->subCategory),
        ];
    }

    private function simpleProductData(): array
    {
        $isDiscountActive = $this->isDiscountActive();
        return array_merge($this->baseProductData(), [
            'gallery'              => $this->gallery,
            'price'                => (float) $this->price,
            'available_quantity'   => (int) $this->available_quantity,
            'price_after_discount' => $this->when($isDiscountActive, fn() => (float) $this->price_after_discount),
            'discount'             => $this->when($isDiscountActive, fn() => (float) $this->currentDiscount),
        ]);
    }

    private function variantProductData(): array
    {
        return array_merge($this->baseProductData(), [
            'variants' => VariantResource::collection($this->variants),
        ]);
    }
}
