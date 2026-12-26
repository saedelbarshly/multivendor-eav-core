<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Rate;

use App\Models\Product;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\VendorResource;
use App\Http\Resources\Api\General\SimpleUserResource;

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
            'client'        => SimpleUserResource::make($this->resolved_user),
            'rateable_type' => class_basename($this->rateable_type),
            'rateable'      => $this->rateable_type == Product::class
                            ? ProductResource::make($this?->rateable)
                            : VendorResource::make($this?->rateable->load('profile')),
            'rating'        => $this->rating,
            'review'        => $this->review,
            'is_published'  => $this->is_published,
            'created_at'    => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
