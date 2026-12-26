<?php

namespace App\Http\Resources\Api\App\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class SubOrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $vendorResource = new VendorResource($this->vendor->load('profile'));
        $vendorResource->order_group_id = $this->order_group_id;

        return [
            'id'                => $this->id,
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'cancel_reason'     => $this->cancel_reason,
            'vendor'            => $vendorResource,
            'items'             => OrderItemResource::collection($this->items->load('product', 'variant', 'order')),
        ];
    }
}
