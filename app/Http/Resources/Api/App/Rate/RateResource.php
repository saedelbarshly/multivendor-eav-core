<?php

namespace App\Http\Resources\Api\App\Rate;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\ClientResource;

class RateResource extends JsonResource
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
            'client'        => $this->resolved_user ? ClientResource::make($this->resolved_user)->resolve() : null,
            'rating'        => (int) $this->rating,
            'review'        => (string) $this->review,
            'created_at'    => $this->created_at?->translatedFormat('d F Y'),
        ];
    }
}
