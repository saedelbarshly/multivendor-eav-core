<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Wallet;

use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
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
            'id'             => (int) $this->id,
            'user_id'        => (int) $this->user_id,
            'balance_before' => (float) $this->balance_before,
            'balance_after'  => (float) $this->balance_after,
            'amount'         => (float) $this->amount,
            'type'           => $this->type,
            // 'status'         => $this->status,
            'note'           => $this->note,
            'reference'      => $this->reference,
            'modelable_type' => class_basename($this->modelable_type),
            'modelable_id'   => $this->modelable_id,
            'created_at'     => $this->created_at?->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
