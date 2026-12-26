<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Rate;

use Illuminate\Http\Resources\Json\JsonResource;

class RatingResource extends JsonResource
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
            'rating'        => $this->rating,
            'review'        => $this->review,
            'is_published'  => $this->is_published,
            'created_at'    => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
