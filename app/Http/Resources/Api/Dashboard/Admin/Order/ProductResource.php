<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Order;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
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
            'id'            => $this->id,
            'name'          => $this->orderItem?->product?->name,
            'reason'        => $this->reason,
            'retrun_image'  => $this->image,
            'image'         => $this->orderItem?->product?->main_url,
            'status'        => $this->status,
            'refund_amount' => $this->refund_amount,
            'created_at'    => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
