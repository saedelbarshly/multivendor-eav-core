<?php

namespace App\Http\Resources\Api\Dashboard\Admin\DriverCash;

use App\Http\Resources\Api\Dashboard\Admin\Wallet\SimpleUserResource;
use Illuminate\Http\Resources\Json\JsonResource;

/** A driver from DriverCashService::drivers */
class DriverCashResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'driver'  => SimpleUserResource::make($this->resource),
            'balance' => (float) $this->cash_balance,
        ];
    }
}
