<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleSliderResource extends JsonResource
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
            'id'          => (int) $this->id,
            // 'title'       => (string) $this->title,
            // 'description' => (string) $this->description,
            // 'discount'    => (int) $this->discount,
            'order'       => (int) $this->order,
            // 'type'        =>  $this->type,
            'image'       => $this->image,
        ];
    }
}
