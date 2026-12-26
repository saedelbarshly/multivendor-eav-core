<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Featuer;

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
            'id'      => $this->feature->id,
            'feature' => $this->feature->name,
            'value'   => ValueResource::make($this->featureValue),
        ];
    }
}
