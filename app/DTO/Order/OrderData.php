<?php

namespace App\DTO\Order;

use App\Enums\OrderStatus;

readonly class OrderData
{
    public function __construct(
        public string $number,
        public int $orderGroupId,
        public int $vendorId,
        public int $locationId,
        public OrderStatus $status,
        public float $subTotal,
        public float $discount,
        public float $shippingCost,
        public float $vat,
        public float $commission,
        public float $vendorPayout,
        public float $total,
        public ?object $vendorData = null,
        public ?object $locationData = null,
    ) {}

    public function toArray(): array
    {
        return [
            'number'        => $this->number,
            'order_group_id' => $this->orderGroupId,
            'vendor_id'     => $this->vendorId,
            'location_id'   => $this->locationId,
            'status'        => $this->status,
            'sub_total'     => $this->subTotal,
            'discount'      => $this->discount,
            'shipping_cost' => $this->shippingCost,
            'vat'           => $this->vat,
            'commission'    => $this->commission,
            'vendor_payout' => $this->vendorPayout,
            'total'         => $this->total,
            'vendor_data'   => $this->vendorData,
            'location_data' => $this->locationData,
        ];
    }

    public static function fromVendorCalculation(
        string $orderNumber,
        int $orderGroupId,
        int $vendorId,
        int $locationId,
        float $subTotal,
        float $discount,
        float $shipping,
        float $vat,
        float $commission,
        float $vendorPayout,
        float $total,
        ?object $vendor = null,
        ?object $location = null,
    ): self {
        return new self(
            number: $orderNumber,
            orderGroupId: $orderGroupId,
            vendorId: $vendorId,
            locationId: $locationId,
            status: OrderStatus::PENDING,
            subTotal: $subTotal,
            discount: $discount,
            shippingCost: $shipping,
            vat: $vat,
            commission: $commission,
            vendorPayout: $vendorPayout,
            total: $total,
            vendorData: $vendor ?? null,
            locationData: $location ?? null,
        );
    }
}
