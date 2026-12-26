<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Return;

use Illuminate\Http\Resources\Json\JsonResource;

class FeatureResource extends JsonResource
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
            'name'      => (string) $this->feature?->name,
            'value'     => $this->featureValue?->value,
            'hex_color' => $this->when($this->featureValue?->hex_color,$this->featureValue?->hex_color),
        ];
    }
}
