<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Slider;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleCategoryResource;

class SliderDetailsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $locales = [];

        foreach (config('translatable.locales') as $locale) {
            $locales[$locale]['title'] = $this->translate($locale)?->title;
            $locales[$locale]['description'] = $this->translate($locale)?->description;
        }

        return array_merge([
            'id'          => (int) $this->id,
            // 'discount'    => (int) $this->discount,
            'is_active'   => (bool) $this->is_active,
            'start_at'    => Carbon::parse($this->start_at)->format('Y-m-d'),
            'end_at'      => Carbon::parse($this->end_at)->format('Y-m-d'),
            'order'       => (int) $this->order,
            // 'type'        => $this->type,
            'image'       => $this->image,
            'vendor_id'   => $this->vendor_id,
            'vendor'      => $this->when($this->vendor_id, function () {
                return [
                    'id'     => $this->vendor->id,
                    'name'   => $this->vendor->name,
                    'email'  => $this->vendor->email,
                    'phone'  => $this->vendor->phone,
                    'avatar' => $this->vendor->avatar,
                ];
            }),
            // 'category_id' => $this->category_id,
            // 'category'    => $this->when($this->category_id, function () {
            //     return new SimpleCategoryResource($this->category);
            // }),
        ]);
    }
}
