<?php

namespace App\Http\Resources\Api\App\Return;

use App\Enums\ProductType;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $product = $this->product;
        if (!$product) {
            return $this->missingProductData();
        }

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
        ];
    }

    private function simpleProductData($product): array
    {
        return array_merge($this->baseProductData($product), [
            // 'quantity'             => (float) $this->quantity,
            // 'unit_price'           => (float) $this->unit_price,
        ]);
    }

    private function variantProductData($product): array
    {
        return array_merge($this->baseProductData($product), [
            'variant'      => FeatureResource::collection($this->variant?->variantFeatures ?? collect()),
            // 'quantity'     => (float) $this->quantity,
            // 'unit_price'   => (float) $this->unit_price,
        ]);
    }

    private function missingProductData(): array
    {
        return [
            'id'              => $this->id,
            'product_id'      => $this->product_id,
            'product_type'    => null,
            'main'            => null,
            'is_returnable'   => null,
            'is_exchangeable' => null,
            'name'            => null,
            'description'     => null,
        ];
    }

    public function isRated()
    {
        return $this->orders()->whereHas('rates')->exists();
    }
}
