<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleCategoryResource extends JsonResource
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
            'id'      => @$this->id,
            'level'   => @$this->level,
            'name'    => @$this->name,
            'name_en' => @$this->translate('en')->name,
            'image'   => $this->image,
        ];
    }
}
