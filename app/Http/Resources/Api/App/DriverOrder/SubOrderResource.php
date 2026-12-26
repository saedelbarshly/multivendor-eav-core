<?php

namespace App\Http\Resources\Api\App\DriverOrder;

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
        $vendorResource->order_id = $this->id;
        $location = new LocationResource($this->location);

        return [
            'id'                => $this->id,
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'cancel_reason'     => $this->cancel_reason,
            'vendor'            => $vendorResource,
            'location'          => $location,
            'items_count'       => $this->items->count(),
            'sub_total'         => round($this->sub_total ?? 0, 2),
            'shipping_cost'     => round($this->shipping_cost ?? 0, 2),
        ];
    }
}
