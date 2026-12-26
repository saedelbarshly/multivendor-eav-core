<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Slider;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;

class SliderResource extends JsonResource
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
            'is_active'   => (bool) $this->is_active,
            'start_at'    => Carbon::parse($this->start_at)->format('Y-m-d'),
            'end_at'      => Carbon::parse($this->end_at)->format('Y-m-d'),
            'order'       => (int) $this->order,
            'image'       => $this->image,
            'vendor'      => $this->when($this->vendor_id, function () {
                return [
                    'id'   => $this->vendor->id,
                    'name' => $this->vendor->name,
                ];
            }),
            // 'category_id' => $this->category_id,
            // 'category'    => $this->when($this->category_id, function () {
            //     return new SimpleCategoryResource($this->category);
            // }),
        ];
    }
}
