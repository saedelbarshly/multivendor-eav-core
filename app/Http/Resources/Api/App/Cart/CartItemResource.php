<?php

namespace App\Http\Resources\Api\App\Cart;

use App\Enums\ProductType;
use App\Http\Resources\Api\App\Featuer\FeatureResource;
use App\Http\Resources\Api\General\CartVendorResource;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return match ($this->product?->product_type) {
            ProductType::SIMPLE   => $this->simpleProductData(),
            ProductType::VARIANT  => $this->variantProductData(),
            default               => $this->baseProductData(),
        };
    }


    private function baseProductData()
    {
        return [
            'id'                      => $this->id,
            'vendor'                  => CartVendorResource::make($this->vendor->load('profile')),
            'product_id'              => $this->product->id,
            'product_main'            => $this->product->main,
            'product_name'            => $this->product->name,
            'product_description'     => $this->product->description,
            'is_favorite'             => $this->product->isFavorite(),
        ];
    }

    private function SimpleProductData()
    {
        $isDiscountActive = $this->product->isDiscountActive();
        return array_merge($this->baseProductData(), [
            'quantity'             => $this->quantity,
            'price'                => $this->product->price,
            'price_after_discount' => $this->when($isDiscountActive, fn() => (float) $this->product->price_after_discount),
            'discount'             => $this->when($isDiscountActive, fn() => (float) $this->product->currentDiscount),
            'total'                => $this->total ?? ($this->product->price * $this->quantity),
        ]);
    }

    private function VariantProductData()
    {
        $isDiscountActive = $this->variant->isDiscountActive();
        return array_merge($this->baseProductData(), [
            'variant_id'           => $this->variant->id,
            'features'             => FeatureResource::collection($this->variant->variantFeatures),
            'quantity'             => $this->quantity,
            'price'                => $this->variant->price,
            'price_after_discount' => $this->when($isDiscountActive, fn() => (float) $this->variant->price_after_discount),
            'current_discount'     => $this->when($isDiscountActive, fn() => (float) $this->variant->currentDiscount),
            'total'                => $this->total ?? ($this->variant->price * $this->quantity),
        ]);
    }
}
