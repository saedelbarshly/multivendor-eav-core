<?php

namespace App\DTO\Order;

readonly class OrderCalculationResult
{
    public function __construct(
        public float $subTotal,
        public float $discount,
        public float $shippingCost,
        public float $vat,
        public float $commission,
        public float $total,
        public ?string $couponMessage = null,
        public ?int $couponStatus = null,
    ) {}

    public function toArray(): array
    {
        return [
            'sub_total'      => round($this->subTotal, 2),
            'discount'       => round($this->discount, 2),
            'shipping_cost'  => round($this->shippingCost, 2),
            'vat'            => round($this->vat, 2),
            'commission'     => round($this->commission, 2),
            'total'          => round($this->total, 2),
            'coupon_message' => $this->couponMessage,
            'coupon_status'  => $this->couponStatus,
        ];
    }

    public static function fromGrandTotals(
        float $grandSubTotal,
        float $grandDiscount,
        float $grandShipping,
        float $grandVat,
        float $grandCommission,
        float $grandTotal,
        ?string $couponMessage = null,
        ?int $couponStatus = null
    ): self {
        return new self(
            subTotal: $grandSubTotal,
            discount: $grandDiscount,
            shippingCost: $grandShipping,
            vat: $grandVat,
            commission: $grandCommission,
            total: $grandTotal,
            couponMessage: $couponMessage,
            couponStatus: $couponStatus
        );
    }
}
