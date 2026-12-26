<?php

namespace App\Http\Resources\Api\Dashboard\Admin\Wallet;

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
            'id'                => (int) $this->id,
            'user'              => new SimpleUserResource($this->user),
            'balance'           => (float) $this->balance,
            'hold_balance'      => (float) $this->hold_balance,
            'available_balance' => (float) ($this->balance - $this->hold_balance),
        ];
    }
}
