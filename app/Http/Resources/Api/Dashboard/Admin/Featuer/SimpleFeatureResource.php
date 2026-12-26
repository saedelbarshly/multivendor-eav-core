<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Featuer;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleFeatureResource extends JsonResource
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
            $locales[$locale]['name']        = @$this->translate($locale)?->name;
        }

        return [
            'id'        => (int) $this->id,
            'name'      => $this->name,
            'values'    => SimpleValueResource::collection($this->featureValues),
        ] + $locales;
    }
}
