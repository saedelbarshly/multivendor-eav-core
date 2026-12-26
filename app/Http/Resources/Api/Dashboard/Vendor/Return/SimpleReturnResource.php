<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Return;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleReturnResource extends JsonResource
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
        return [
            'id'                => $this->id,
            'type'              => $this->type,
            'number'            => $this->number,
            'status'            => $this->status, 
            'product'           => ReturnItemResource::make($item?->orderItem),
            'client'            => new ClientResource($this->resolved_client),  
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'last_status_time'  => $this->updated_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
