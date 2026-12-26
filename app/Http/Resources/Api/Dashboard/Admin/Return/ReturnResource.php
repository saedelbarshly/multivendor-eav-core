<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Return;

use App\Enums\UserType;
use App\Enums\ReturnType;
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
            'is_admin_approved' => $this->is_admin_approved,
            'type'              => $this->type,
            'number'            => $this->number,
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'reason'            => @$item?->reason,
            'return_images'     => $item?->return_images ?? [],
            'quantity'          => $item?->quantity ?? 0,
            'client'            => new ClientResource($this->resolved_client),
            'vendor'            => new VendorResource($this->resolved_vendor),
            'location'          => LocationResource::make($this->resolved_location),
            'product'           => ReturnItemResource::make($item?->orderItem),
            'vendor_note'       => $this->vendor_note,
            'admin_note'        => $this->admin_note,
            'status'            => $this->status,
            'status_times'      => $this->formattedStatusTimes,
            'shipping_cost'     => $this->total_shipping,
            'shipping_cost_by'  => $item?->shipping_cost_by,
        ];

        if ($this->type == ReturnType::RETURN) {

            $refundAmount = $this->refund_amount;
            $deductionAmount = $this->deduction_amount;

            if ($item && $item->shipping_cost_by == UserType::CLIENT) {
                $refundAmount -= $this->total_shipping;
            }

            if ($item && $item->shipping_cost_by == UserType::VENDOR) {
                $deductionAmount += $this->total_shipping;
            }
            $data['subtotal']           = $this->subtotal;
            $data['deduction_amount']   = $deductionAmount;
            $data['comission']          = $this->total_commission;
            $data['vat']                = $this->total_vat;
            $data['refund_amount']      = $refundAmount;
        }

        return $data;
    }
}
