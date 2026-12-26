<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;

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

        return [
            'id'               => $this->id,
            'order_group_id'   => $this->order_group_id,
            'number'           => $this->number,
            'status'           => $this->status,
            'cancel_by'        => $this->cancel_by,
            'cancel_reason'    => $this->cancel_reason,
            'vendor'           => VendorResource::make($this->resolved_vendor->load('profile')),

            // Vendor-specific invoice
            'invoice' => [
                'subtotal'              => round($this->sub_total, 2),
                'discount'              => round($this->discount, 2),
                'shipping_cost'         => round($this->shipping_cost, 2),
                'vat'                   => round($this->vat, 2),
                'gross_amount'          => round($this->total, 2),
                'platform_commission'   => round($this->commission, 2),
                'net_payout'            => round($this->vendor_payout, 2),
            ],

            'items' => ItemResource::collection($this->items),
        ];
    }
}
