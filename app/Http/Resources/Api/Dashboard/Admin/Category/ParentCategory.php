<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Category;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentCategory extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'level'         => $this->level,
            'image'         => $this->image,
            'name'          => $this->name,
            'name_en'       => @$this->translate('en')->name,
            'is_active'     => $this->is_active,
        ];
    }
}
