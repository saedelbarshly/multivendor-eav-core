<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class VendorResource extends JsonResource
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
            'id'          => @$this->id,
            'name'        => @$this->merchant?->name,
            'description' => @$this->merchant?->description,
            'logo'        => @$this->merchant?->logo,
            'banner'      => @$this->merchant?->banner,
            'rate'        => @$this->avg_rate,
            'location'    => LocationResource::make($this->location),
        ];
    }
}
