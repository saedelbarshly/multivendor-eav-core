<?php

namespace App\DTO\Order;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Support\Str;

readonly class PaymentData
{
    public function __construct(
        public string $uuid,
        public int $userId,
        public string $payable_type,
        public int $payable_id,
        public float $vat,
        public float $commissionPercentage,
        public PaymentMethod $paymentMethod,
        public PaymentStatus $paymentStatus,
        public string $currency,
        public float $subtotal,
        public float $discount,
        public ?string $discountPaidBy,
        public float $shippingCost,
        public float $vatAmount,
        public float $commissionAmount,
        public float $vendorGross,
        public float $vendorPayout,
        public float $total,
        public float $paidAmount = 0,
        public float $discountPercentage = 0,
    ) {}

    public function toArray(): array
    {
        return [
            'uuid'                  => $this->uuid,
            'user_id'               => $this->userId,
            'payable_type'          => $this->payable_type,
            'payable_id'            => $this->payable_id,
            'vat'                   => $this->vat,
            'commission_percentage' => $this->commissionPercentage,
            'payment_method'        => $this->paymentMethod,
            'payment_status'        => $this->paymentStatus,
            'currency'              => $this->currency,
            'subtotal'              => $this->subtotal,
            'discount'              => $this->discount,
            'discount_paid_by'      => $this->discountPaidBy,
            'shipping_cost'         => $this->shippingCost,
            'vat_amount'            => $this->vatAmount,
            'commission_amount'     => $this->commissionAmount,
            'vendor_gross'          => $this->vendorGross,
            'vendor_payout'         => $this->vendorPayout,
            'total'                 => $this->total,
            'paid_amount'           => $this->paidAmount,
            'discount_percentage'   => $this->discountPercentage,
        ];
    }

    public static function create(
        int $userId,
        string $payable_type,
        int $payable_id,
        PaymentMethod $paymentMethod,
        float $vatPercentage,
        float $commissionPercentage,
        float $subtotal,
        float $discount,
        float $shippingCost,
        float $vatAmount,
        float $commissionAmount,
        float $total,
        ?string $discountPaidBy = null,
        float $discountPercentage = 0,
        string $currency = 'SAR'
    ): self {
        $paymentStatus = $paymentMethod === PaymentMethod::COD
            ? PaymentStatus::NOT_PAID
            : PaymentStatus::PAID;

        return new self(
            uuid: (string) Str::uuid(),
            userId: $userId,
            payable_type: $payable_type,
            payable_id: $payable_id,
            vat: $vatPercentage,
            commissionPercentage: $commissionPercentage,
            paymentMethod: $paymentMethod,
            paymentStatus: $paymentStatus,
            currency: $currency,
            subtotal: $subtotal,
            discount: $discount,
            discountPaidBy: $discountPaidBy,
            shippingCost: $shippingCost,
            vatAmount: $vatAmount,
            commissionAmount: $commissionAmount,
            vendorGross: $subtotal,
            vendorPayout: $subtotal - $commissionAmount,
            total: $total,
            paidAmount: $total,
            discountPercentage: $discountPercentage
        );
    }
}
