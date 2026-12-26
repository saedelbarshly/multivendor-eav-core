<?php

namespace App\Http\Resources\Api\Dashboard\Vendor\Wallet;

use Illuminate\Http\Resources\Json\JsonResource;

class WalletResource extends JsonResource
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
            'id'           => (int) $this->id,
            'balance'      => (float) $this->balance - $this->hold_balance,
            'hold_balance' => (float) $this->hold_balance,
        ];
    }
}
