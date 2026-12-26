<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\ProfileUpdateRequest;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileUpdateRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'status'     => $this->status->value,
            'admin_note' => $this->admin_note,
            'created_at' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
