<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Package;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Api\General\SimpleUserResource;

class SubscriptionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'user' => SimpleUserResource::make($this->whenLoaded('user')),
            'start_at' => $this->start_at?->format('Y-m-d'),
            'end_at' => $this->end_at?->format('Y-m-d'),
            'status' => $this->status,
            'remaining_days' => $this->remaining_days,
            'created_at' => $this->created_at?->format('Y-m-d H:i'),
        ];
    }
}
