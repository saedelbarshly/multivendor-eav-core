<?php

namespace App\Http\Resources\Api\Dashboard\Admin\ProfileUpdateRequest;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileUpdateRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'vendor'     => [
                'id'    => $this->vendor?->id,
                'name'  => $this->vendor?->name,
                'email' => $this->vendor?->email,
                'logo'  => $this->vendor?->merchant?->logo,
            ],
            'status'     => $this->status->value,
            'created_at' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
