<?php

namespace App\Http\Resources\Api\App\Return;

use App\Enums\UserType;
use App\Enums\ReturnType;
use App\Http\Resources\Api\General\SimpleUserResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ReturnResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $item = $this->items->first();

        $data = [
            'id'                => $this->id,
            'type'              => $this->type,
            'number'            => $this->number,
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'reason'            => $item?->reason,
            'return_images'     => $item?->return_images ?? [],
            'quantity'          => $item?->quantity ?? 0,
            'client'            => array_merge(
                SimpleUserResource::make($this->client)->toArray($request),
                [
                    'phone_code' => $this->client->phone_code,
                    'phone'      => $this->client->phone,
                    'flag'       => $this->client?->country?->flag,
                ]
            ),
            'vendor'            => new VendorResource($this->vendor->load('profile')),
            'location'          => LocationResource::make($this->resolved_location),
            'product'           => ReturnItemResource::make($item?->orderItem),
            'status'            => $this->status?->value ?? 'pending',
            'status_translated' => $this->status?->getLabel() ?? __('Pending'),
            'status_times'      => $this->formattedStatusTimes,
            'vendor_note'       => $this->vendor_note,
            'platform_note'     => $this->admin_note,
            'shipping_cost'     => $this->total_shipping,
            'shipping_cost_by'  => $item?->shipping_cost_by,
        ];

        // Add type-specific data
        if ($this->type == ReturnType::RETURN) {
            $refundAmount = $this->refund_amount;

            // Subtract shipping cost if client is responsible for it
            if ($item && $item->shipping_cost_by == UserType::CLIENT) {
                $refundAmount -= $this->total_shipping;
            }

            $data['subtotal']          = $this->subtotal;
            $data['vat']               = $this->total_vat;
            $data['refund_amount']     = round($refundAmount, 2);
        }

        return $data;
    }
}
