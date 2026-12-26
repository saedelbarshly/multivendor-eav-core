<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Featuer;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleValueResource extends JsonResource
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
            $locales[$locale]['value']        = @$this->translate($locale)?->value;
        }
        return [
            'id'        => (int) $this->id,
            'value'     => $this->value,
            'is_active' => (bool) $this->is_active,
            'hex_color' => $this->when(!is_null($this->hex_color), $this->hex_color)
        ] + $locales;
    }
}
