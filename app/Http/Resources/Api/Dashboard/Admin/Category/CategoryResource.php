<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Category;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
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
            'parent_id'     => $this->parent_id,
            'parent'        => ParentCategory::make($this->parentCategory),
            'name'          => $this->name,
            'name_en'       => @$this->translate('en')->name,
            'image'         => $this->image,
            'is_active'     => $this->is_active,
            'created_at'     => $this->created_at?->format('Y-m-d'),
            'num_of_product' => $this->level == 1
                ? $this->products_count ?? $this->products()->count()
                : $this->sub_products_count ?? $this->subProducts()->count(),
        ];
    }
}
