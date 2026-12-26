<?php

namespace App\Http\Resources\Api\App\Order;

use App\Http\Resources\Api\General\SimpleUserResource;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $payment = $this->payment;
        $driverResource = DriverResource::make($this->resolved_driver);
        $driverResource->order_group_id = $this->id;

        return [
            'id'                => $this->id,
            'number'            => $this->number,
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'client'            => array_merge(
                SimpleUserResource::make($this->client)->toArray($request),
                [
                    'phone_code' => $this->client->phone_code,
                    'phone'      => $this->client->phone,
                    'flag'       => $this->client?->country?->flag,
                ]
            ),
            'driver'            => $driverResource,
            'phone_code'        => $this->phone_code,
            'phone'             => $this->phone,
            'location'          => LocationResource::make($this->location),
            'delivery_method'   => $this->delivery_method,
            'delivery_method_translation'   => $this->delivery_method->getLabel(),
            'payment_method'    => $payment?->payment_method,
            'payment_method_translation'  => $payment?->payment_method?->getLabel(),
            'can_cancel'         => $this->can_cancel,
            'sub_orders'        => SubOrderResource::collection($this->orders->load('vendor', 'items')),
            'status_times'      => $this->formattedStatusTimes,
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'cancel_reason'     => $this->cancel_reason,
            'subtotal'          => round($payment?->subtotal ?? 0, 2),
            'shipping_cost'     => round($payment?->shipping_cost ?? 0, 2),
            'discount'          => round($payment?->discount ?? 0, 2),
            'vat_amount'        => round($payment?->vat_amount ?? 0, 2),
            'total'             => round($payment?->total ?? 0, 2),
        ];
    }
}
