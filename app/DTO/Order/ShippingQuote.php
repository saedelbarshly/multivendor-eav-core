<?php

namespace App\DTO\Order;

readonly class ShippingQuote
{
    /** @param float|null $distance In kilometers. Null for a pickup order or when the address is not known. */
    public function __construct(
        public float $cost,
        public ?float $distance = null,
    ) {}
}
