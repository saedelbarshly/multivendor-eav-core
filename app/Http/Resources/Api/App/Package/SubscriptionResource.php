<?php

namespace App\Http\Resources\Api\App\Package;

use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'start_at' => $this->start_at?->format('Y-m-d'),
            'end_at'   => $this->end_at?->format('Y-m-d'),
            'status'   => $this->status,
            'remaining_days' => $this->remaining_days,
        ];
    }
}
