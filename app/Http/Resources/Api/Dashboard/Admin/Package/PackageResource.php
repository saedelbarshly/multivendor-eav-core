<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Package;

use Illuminate\Http\Resources\Json\JsonResource;

class PackageResource extends JsonResource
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
        foreach (config('translatable.locales') as $local) {
            $locales[$local]['name'] = isset($this->translate($local)?->name) ? $this->translate($local)?->name : null;
            $locales[$local]['description'] = isset($this->translate($local)?->description) ? $this->translate($local)?->description : null;
        }
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'description'   => $this->description,
            'price'         => $this->price,
            'duration'      => $this->duration,
        ]+$locales;
    }
}
