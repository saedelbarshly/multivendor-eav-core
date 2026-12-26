<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Product;

use App\Enums\ProductType;
use App\Http\Resources\Api\General\SimpleBrandResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;
use App\Http\Resources\Api\General\VendorResource;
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
            'unit_type'         => $this->unit_type,
            'unit_type_translation' => $this->unit_type->getLabel(),
            'vendor'            => VendorResource::make($this->user),
            'name'              => $this->name,
            'main'              => $this->main,
            'category'          => SimpleCategoryResource::make($this->category),
            'sub_category'      => SimpleCategoryResource::make($this->subCategory),
            'brand'             => SimpleBrandResource::make($this->brand),
            'price'             => $this->product_type == ProductType::SIMPLE ? $this->price : $this->variant_price_range,
            'min_price'         => $this->when($this->product_type == ProductType::VARIANT, fn() => $this->min_variant_price),
            'max_price'         => $this->when($this->product_type == ProductType::VARIANT, fn() => $this->max_variant_price),
            'price_after_discount' => $this->when($this->product_type == ProductType::SIMPLE && $this->isDiscountActive(), fn() => (float) $this->price_after_discount),
            'available_quantity'=> $this->product_type == ProductType::SIMPLE ? $this->available_quantity : $this->variant_available_quantity,
            'sold_quantity'     => $this->product_type == ProductType::SIMPLE ? $this->sold_quantity : $this->variant_sold_quantity,
            'created_at'        => $this->created_at?->format('Y-m-d'),
            'is_active'         => $this->is_active,    
            'is_recommended'    => $this->is_recommended,
        ];
    }
}
