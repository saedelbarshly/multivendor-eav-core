<?php

namespace App\Http\Resources\Api\App\Return;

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
        return [
            'id'                => $this->id,
            'media'             => $this->media,
            'type'              => $this->type,
            'number'            => $this->number,
            'status'            => $this->status,
            'status_translated' => $this->status->getLabel(),
            'order_at'          => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'last_status_time'  => $this->updated_at?->translatedFormat('l j F Y, h:iA'),        ];
    }
}
