<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Wallet;

use App\Http\Resources\Api\General\SimpleBankResource;
use Illuminate\Http\Resources\Json\JsonResource;

class WithdrawalResource extends JsonResource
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
            'id'          => (int) $this->id,
            'amount'      => (float) $this->amount,
            'bank'        => $this->when($this->bank_id, SimpleBankResource::make($this->bank)),
            'iban'        => $this->iban,
            'status'      => $this->status->value,
            'admin_note'  => $this->admin_note,
            'created_at'  => $this->created_at?->translatedFormat('l j F Y, h:iA'),
            'approved_at' => $this->approved_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
