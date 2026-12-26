<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Brand;

use Illuminate\Http\Resources\Json\JsonResource;

class BrandResource extends JsonResource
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
            'id'      => (int) @$this->id,
            'name'    => (string) @$this->name,
            'name_en' => @$this->translate('en')->name,
            'image'   => @$this->image,
            'is_active' => (bool) @$this->is_active,
        ];
    }
}
