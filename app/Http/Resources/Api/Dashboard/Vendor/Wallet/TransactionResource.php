<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Wallet;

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
            'id'              => (int) $this->id,
            'balance_before'  => (float) $this->balance_before,
            'balance_after'   => (float) $this->balance_after,
            'amount'          => abs((float) $this->amount),
            'type'            => $this->type,
            'note'            => $this->note,
            'reference'       => $this->reference,
            'type_translation'=> $this->type->getLabel(),
            'modelable_type'  => class_basename($this->modelable_type),
            'modelable_id'    => $this->modelable_id,
            'created_at'      => $this->created_at?->timezone(config('app.timezone'))->translatedFormat('l j F Y, h:iA'),
        ];
    }
}
