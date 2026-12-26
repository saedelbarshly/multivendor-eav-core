<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Return;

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
            'name'                 => (string) $product->name,
            'description'          => (string) $product->description,
        ];
    }

    private function simpleProductData($product): array
    {
        return array_merge($this->baseProductData($product), []);
    }

    private function variantProductData($product): array
    {
        return array_merge($this->baseProductData($product), [
            'variant'      => FeatureResource::collection($this->variant?->variantFeatures ?? collect()),
        ]);
    }

    private function missingProductData(): array
    {
        return [
            'id'           => $this->id,
            'product_id'   => $this->product_id,
            'product_type' => null,
            'main'         => null,
            'name'         => null,
            'description'  => null,
        ];
    }
}
