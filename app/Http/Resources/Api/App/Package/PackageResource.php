<?php

namespace App\Http\Resources\Api\App\Package;

use App\Models\Subscription;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\ClientResource;
use Astrotomic\Translatable\Traits\Scopes;

class PackageResource extends JsonResource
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
            'id'        => $this->id,
            'name'      => $this->name,
            'description' => $this->description,
            'price'     => $this->price,
            'duration'  => $this->duration,
        ];
    }
}
