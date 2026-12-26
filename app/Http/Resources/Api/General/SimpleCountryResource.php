<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class SimpleCountryResource extends JsonResource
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
            'id'                 => (int) $this->id,
            'name'               => (string) $this->name,
            'nationality'        => (string) $this->nationality,
            'phone_code'         => (string) $this->phone_code,
            'phone_length'       => (int) $this->phone_length,
            'national_id_length' => (int) $this->national_id_length,
            'flag'               => $this->flag,
        ];
    }
}
