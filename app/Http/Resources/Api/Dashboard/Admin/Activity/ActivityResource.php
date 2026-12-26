<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Activity;

use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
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
            'id'         => $this->id,
            'dashboard'  => $this->dashboard,
            'event'      => strtoupper($this->event),
            'model'      => $this->model,
            'model_id'   => $this->model_id,
            'user'       => [
                'id'   => $this->user_id,
                'name' => $this->user_name,
                'type' => $this->user_type,
            ],
            'ip_address' => $this->ip_address,
            'changes'    => $this->changes,
            'created_at' => $this->created_at->format('Y-m-d H:i a'),
        ];
    }
}
