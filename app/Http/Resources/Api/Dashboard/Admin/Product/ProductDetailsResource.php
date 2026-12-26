<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Product;

use App\Enums\ProductType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleBrandResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;
use App\Http\Resources\Api\General\VendorResource;

class ProductDetailsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->product_type == ProductType::VARIANT) {
            $this->loadMissing(['variants.prices', 'variants.offers', 'variants.inventories']);
        }

        $locales = [];
        foreach (config('translatable.locales') as $locale) {
            $locales[$locale]['name']       = $this->translate($locale)?->name;
            $locales[$locale]['description'] = $this->translate($locale)?->description;
        }
        return [
            'id'                => $this->id,
                        'sku'               => $this->when($this->product_type == ProductType::SIMPLE,$this->sku),
            'barcode'           => $this->when($this->product_type == ProductType::SIMPLE,$this->barcode),
            'unit_type'         => $this->unit_type,
            'unit_type_translation' => $this->unit_type->getLabel(),
            'product_type'      => $this->product_type,
            'main'              => $this->main,
            'gallery'           =>  $this->when($this->product_type == ProductType::SIMPLE,$this->gallery),
            'vendor'            => VendorResource::make($this->user),
            'category'          => SimpleCategoryResource::make($this->category),
            'sub_category'      => SimpleCategoryResource::make($this->subcategory),
            'brand'             => SimpleBrandResource::make($this->brand),
            'price'             => $this->when($this->product_type == ProductType::SIMPLE,$this->current_price),
            'available_quantity'=> $this->when($this->product_type == ProductType::SIMPLE,$this->available_quantity),
            'sold_quantity'     => $this->when($this->product_type == ProductType::SIMPLE,$this->sold_quantity),
            'variants'          => $this->when(
                $this->product_type == ProductType::VARIANT,
                VariantDetailsResource::collection($this->variants)
            ),
            'is_active'         => $this->is_active,
            'is_recommended'    => $this->is_recommended,
        ] + $locales;
    }
}
