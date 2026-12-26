<?php

namespace App\DTO\Order;

readonly class OrderItemData
{
    public function __construct(
        public int $orderId,
        public int $productId,
        public ?int $variantId,
        public ?int $priceId,
        public ?int $offerId,
        public int $quantity,
        public float $actualPrice,
        public float $unitPrice,
        public float $offerDiscount,
        public float $couponDiscount,
        public float $total,
        public float $vat,
        public float $commission,
        public ?array $productData,
        public ?array $variantData,
    ) {}

    public function toArray(): array
    {
        return [
            'order_id'         => $this->orderId,
            'product_id'       => $this->productId,
            'variant_id'       => $this->variantId,
            'price_id'         => $this->priceId,
            'offer_id'         => $this->offerId,
            'quantity'         => $this->quantity,
            'actual_price'     => $this->actualPrice,
            'unit_price'       => $this->unitPrice,
            'offer_discount'   => $this->offerDiscount,
            'coupon_discount'  => $this->couponDiscount,
            'total'            => $this->total,
            'vat'              => $this->vat,
            'commission'       => $this->commission,
            'product_data'     => $this->productData,
            'variant_data'     => $this->variantData,
        ];
    }

    public static function fromCartItem(
        int $orderId,
        object $cartItem,
        string $clientType,
        float $vendorSubTotal,
        float $vendorDiscount,
        float $commissionPercentage,
        float $vatPercentage
    ): self {
        // Calculate item coupon discount share
        $itemTotalCouponDiscount = 0;
        if ($vendorSubTotal > 0) {
            $itemTotalCouponDiscount = ($cartItem->total / $vendorSubTotal) * $vendorDiscount;
        }

        // Discount per single unit
        $unitCouponDiscount = $cartItem->quantity > 0
            ? $itemTotalCouponDiscount / $cartItem->quantity
            : 0;

        // Prepare product and variant data for storage without triggering lazy loads
        $productData = self::snapshotModel($cartItem->product);
        $variantData = self::snapshotModel($cartItem->variant);

        // Get price_id from variant or product
        $priceId = $cartItem->variant_id
            ? ($cartItem->variant?->currentPrice?->id ?? null)
            : ($cartItem->product?->currentPrice?->id ?? null);

        $offerId = self::resolveOfferId($cartItem);

        return new self(
            orderId: $orderId,
            productId: $cartItem->product_id,
            variantId: $cartItem->variant_id,
            priceId: $priceId,
            offerId: $offerId,
            quantity: $cartItem->quantity,
            actualPrice: $cartItem->base_price,
            unitPrice: $cartItem->final_price,
            offerDiscount: $cartItem->discount,
            couponDiscount: $unitCouponDiscount,
            total: $cartItem->total,
            vat: $cartItem->final_price * ($vatPercentage / 100),
            commission: $cartItem->final_price * ($commissionPercentage / 100),
            productData: $productData,
            variantData: $variantData
        );
    }

    private static function resolveOfferId(object $cartItem): ?int
    {
        $offer = $cartItem->variant_id
            ? $cartItem->variant?->currentOffer
            : $cartItem->product?->currentOffer;

        return $offer?->id;
    }

    private static function snapshotModel(?object $model): ?array
    {
        if (!$model) {
            return null;
        }

        $data = $model->getAttributes();

        if (method_exists($model, 'relationLoaded') && $model->relationLoaded('translations')) {
            $data['translations'] = $model->getRelation('translations')
                ->map(fn($translation) => $translation->getAttributes())
                ->all();
        }

        return $data;
    }
}
