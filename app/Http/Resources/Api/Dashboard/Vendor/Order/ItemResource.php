<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Order;

use App\Models\Rate;
use App\Models\Product;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\Dashboard\Vendor\Rate\RatingResource;

class ItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // Determine if this is a variant or simple product
        $isVariant = !is_null($this->variant_id);

        return [
            'id'       => $this->id,
            'quantity' => $this->quantity,

            'product' => array_merge([
                'id'          => $this->product?->id,
                'name'        => $this->product?->name,
                'image'       => $this->product?->main,
                'description' => $this->product?->description,
                'rate'        => $this->productRate() ? new RatingResource($this->productRate()) : null,
            ], $isVariant ? [
                'variant_id'  => $this->variant?->id,
                'features'    => $this->variant?->variantFeatures->map(fn($vf) => [
                    'name'    => $vf->feature?->name,
                    'value'   => $vf->featureValue?->value,
                ]),
            ] : []),


            'pricing' => [
                'actual_price'      =>  round($this->actual_price, 2),      // Original price at order time
                'unit_price'        =>  round($this->unit_price, 2),        // After offer discount
                'offer_discount'    =>  round($this->offer_discount, 2),    // Offer discount amount
                'total'             =>  round($this->total, 2),             // Final total
            ],

            'offer' => $this->when(!is_null($this->offer_id), function () {
                return [
                    'id'            => $this->offer->id,
                    'discount'      =>  round($this->offer_discount, 2),
                ];
            }),
        ];
    }

    private function productRate()
    {
        return Rate::where('rateable_id', $this->product_id)
            ->where('rateable_type', Product::class)
            ->where('order_id', $this->order_id)->first();
    }
}
