<?php

namespace App\Http\Resources\Api\App\Order;

use App\Enums\ProductType;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $product = $this->product_resolved;
        return match ($product->product_type) {
            ProductType::SIMPLE   => $this->simpleProductData($product),
            ProductType::VARIANT  => $this->variantProductData($product),
            default               => $this->baseProductData($product),
        };
    }

    private function baseProductData($product): array
    {
        return [
            'id'                   => $this->id,
            'product_id'           => $product->id,
            'product_type'         => $product->product_type,
            'main'                 => $product->main,
            'is_returnable'        => $product->is_returnable,
            'is_exchangeable'      => $product->is_exchangeable,
            'name'                 => (string) $product->name,
            'description'          => (string) $product->description,
            'brand'                => $product?->brand?->name, 
            'is_rated'             => $this->isRated(),
            'has_return'           => $this->hasReturn(),
        ];
    }

    private function simpleProductData($product): array
    {
        return array_merge($this->baseProductData($product), [
            'quantity'             => (float) $this->quantity,
            'unit_price'           => (float) $this->actual_price,
            'price_after_discount' => $this->when($this->discount_percentage > 0, fn() => (float) $this->price_after_discount),
            'discount'             => $this->when($this->discount_percentage > 0, fn() => (float) $this->discount),
        ]);
    }

    private function variantProductData($product): array
    {
        return array_merge($this->baseProductData($product), [
            'variant'      => FeatureResource::collection($this->variant_resolved->variantFeatures),
            'quantity'     => (float) $this->quantity,
            'unit_price'   => (float) $this->actual_price,
            'price_after_discount' => $this->when($this->discount_percentage > 0, fn() => (float) $this->price_after_discount),
            'discount'   => $this->when($this->discount_percentage > 0, fn() => (float) $this->discount),
        ]);
    }

    public function isRated()
    {
        // Only check if product still exists (not deleted)
        if ($this->product) {
            return $this->product->ratings()
                ->where('order_group_id', $this->order->order_group_id)
                ->exists();
        }
        return false;
    }

    private function hasReturn()
    {
        return $this->returnOrderItem()->exists();
    }
}
