<?php

namespace App\Http\Resources\Api\General;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SimpleBankResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'                   => $this->id,
            'bank_name'            => $this->bank_name,
            'iban'                 => $this->iban,
            'account_holder_name'  => $this->account_holder_name,
            // 'verification_status'  => $this->verification_status?->value,
            // 'verification_label'   => $this->verification_status?->getLabel(),
            // 'is_default'           => $this->is_default,
            // 'is_verified'          => $this->isVerified(),
            // 'rejection_reason'     => $this->when($this->isRejected(), $this->rejection_reason),
        ];
    }
}
