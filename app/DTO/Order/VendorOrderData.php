<?php

namespace App\DTO\Order;

use Illuminate\Support\Collection;

readonly class VendorOrderData
{
    public function __construct(
        public int $vendorId,
        public Collection $items,
        public float $subTotal,
        public float $discount,
        public float $shipping,
        public float $vat,
        public float $commission,
        public float $total,
    ) {}

    public static function fromCalculation(
        int $vendorId,
        Collection $items,
        float $subTotal,
        float $discount,
        float $shipping,
        float $vat,
        float $commission,
        float $total
    ): self {
        return new self(
            vendorId: $vendorId,
            items: $items,
            subTotal: $subTotal,
            discount: $discount,
            shipping: $shipping,
            vat: $vat,
            commission: $commission,
            total: $total
        );
    }
}
