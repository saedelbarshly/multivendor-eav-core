<?php

namespace App\Http\Resources\Api\App\DriverOrder;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleCityResource;

class LocationResource extends JsonResource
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
            'id'              => (int) $this->id,
            'lat'             => (float) $this->lat,
            'lng'             => (float) $this->lng,
            'name'            => (string) $this->name,
            'property_number' => (string) $this->property_number,
            'details'         => (string) $this->details,
            'is_default'      => (bool) $this->is_default,
            'city'            => new SimpleCityResource($this->city),
        ];
    }
}
