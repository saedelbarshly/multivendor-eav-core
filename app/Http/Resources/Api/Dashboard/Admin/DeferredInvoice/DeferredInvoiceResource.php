<?php

namespace App\Http\Resources\Api\Dashboard\Admin\DeferredInvoice;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeferredInvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => ClientResource::make($this->user),
            'phone_code' => $this->phone_code,
            'phone' => $this->phone,
            'status' => $this->status,
            'status_translation' => $this->status->getLabel(),
            'notes' => $this->notes,
            'identity' => $this->identity,
            'created_at' => $this->created_at?->format('Y-m-d'),
        ];
    }
}
