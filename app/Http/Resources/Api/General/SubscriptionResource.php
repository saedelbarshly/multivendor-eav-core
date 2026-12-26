<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'start_at'       => $this->start_at?->format('Y-m-d H:i:s'),
            'end_at'         => $this->end_at?->format('Y-m-d H:i:s'),
            'status'         => $this->status?->value,
            'status_label'   => $this->status?->getLabel(),
            'renewal_count'  => $this->renewal_count,
            'amount'         => $this->amount ? round($this->amount, 2) : null,
            'remaining_days' => $this->remaining_days,
            'is_active'      => $this->status?->value === 'active' && $this->end_at?->isFuture(),
        ];
    }
}
