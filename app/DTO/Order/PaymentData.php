<?php

namespace App\DTO\Order;

/** The price breakdown of an order. PaymentService fills in the rest of the payment. */
readonly class PaymentData
{
    public function __construct(
        public float $vat,
        public float $commissionPercentage,
        public string $currency,
        public float $subtotal,
        public float $discount,
        public ?string $discountPaidBy,
        public float $shippingCost,
        public float $vatAmount,
        public float $commissionAmount,
        public float $vendorGross,
        public float $vendorPayout,
        public float $discountPercentage = 0,
    ) {}

    public function toArray(): array
    {
        return [
            'vat'                   => $this->vat,
            'commission_percentage' => $this->commissionPercentage,
            'currency'              => $this->currency,
            'subtotal'              => $this->subtotal,
            'discount'              => $this->discount,
            'discount_paid_by'      => $this->discountPaidBy,
            'shipping_cost'         => $this->shippingCost,
            'vat_amount'            => $this->vatAmount,
            'commission_amount'     => $this->commissionAmount,
            'vendor_gross'          => $this->vendorGross,
            'vendor_payout'         => $this->vendorPayout,
            'discount_percentage'   => $this->discountPercentage,
        ];
    }

    public static function create(
        float $vatPercentage,
        float $commissionPercentage,
        float $subtotal,
        float $discount,
        float $shippingCost,
        float $vatAmount,
        float $commissionAmount,
        ?string $discountPaidBy = null,
        float $discountPercentage = 0,
        string $currency = 'SAR'
    ): self {
        return new self(
            vat: $vatPercentage,
            commissionPercentage: $commissionPercentage,
            currency: $currency,
            subtotal: $subtotal,
            discount: $discount,
            discountPaidBy: $discountPaidBy,
            shippingCost: $shippingCost,
            vatAmount: $vatAmount,
            commissionAmount: $commissionAmount,
            vendorGross: $subtotal,
            vendorPayout: $subtotal - $commissionAmount,
            discountPercentage: $discountPercentage
        );
    }
}
