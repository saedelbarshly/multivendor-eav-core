<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Resources\Json\JsonResource;

class DriverCashMovementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'type'            => $this->type,
            'type_translated' => $this->type->getLabel(),
            'amount'          => (float) $this->amount,
            'order_group_id'  => $this->order_group_id,
            'order_number'    => $this->orderGroup?->number,
            'recorded_by'     => $this->recordedBy?->name,
            'note'            => $this->note,
            'created_at'      => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
