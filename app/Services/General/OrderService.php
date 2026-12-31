<?php

namespace App\Services\General;

use App\DTO\Order\OrderCalculationResult;
use App\DTO\Order\OrderData;
use App\DTO\Order\OrderGroupData;
use App\DTO\Order\OrderItemData;
use App\DTO\Order\PaymentData;
use App\DTO\Order\VendorOrderData;
use App\Enums\BillingType;
use App\Enums\ClientType;
use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\PaymentException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Rate;
use App\Models\User;
use App\Services\App\CouponService;
use App\Services\General\DeferredPaymentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class OrderService
{
    public function __construct(
        private readonly CouponService $coupon,
        private readonly DeferredPaymentService $deferredPaymentService,
        private readonly PaymentService $payments,
        private readonly ShippingService $shipping
    ) {}

    public function createOrder($user, $data): array
    {
        $paymentMethod = PaymentMethod::from($data['payment_method']);

        $order = DB::transaction(function () use ($user, $data, $paymentMethod) {
            // 1. Lock the cart. A second tap waits here and then finds it empty.
            $cart = Cart::where('user_id', $user->id)->lockForUpdate()->first();

            // The products are locked before anything else is read. MySQL would show
            // the stock as it was at the first normal read, not after the wait.
            $productIds = $cart?->items()->toBase()->lockForUpdate()->pluck('product_id');
            Product::whereKey($productIds ?? [])->orderBy('id')->toBase()->lockForUpdate()->pluck('id');

            // 2. Get Cart Items with variant support
            $cartItems = $cart?->items()->with(['product', 'variant', 'vendor'])->get();

            if (!$cartItems || $cartItems->isEmpty()) {
                throw new \Exception(trans('Cart is empty'));
            }

            // Validate quantity availability before processing
            $this->validateQuantityAvailability($cartItems);

            // 3. Calculate item details (like CartService)
            $this->calculateCartItemDetails($cartItems);

            // 4. Load location with relationships for snapshot
            $location = Location::find($data['location_id']);

            // 5. Group by Vendor
            $groupedItems = $cartItems->groupBy('vendor_id');

            // 6. Get settings
            $commissionPercentage = setting('commission');
            $vatPercentage = setting('vat');

            // 7. Coupon logic
            $cartSubTotalForCoupon = $cartItems->sum('total');
            $couponCode = $data['coupon_code'] ?? null;
            [$coupon, $totalDiscountAmount, $couponMessage, $couponStatus] =
                $this->coupon->applyCoupon($couponCode, $user, $cartSubTotalForCoupon, $cartItems);

            // 8. Calculate shipping cost, like the cart
            $deliveryMethod = $data['delivery_method'] ?? 'delivery';
            $totalShippingCost = $this->shipping->quote($cartItems, $user, $location, $deliveryMethod, $data['distance'] ?? null)->cost;

            $clientType = $user->subscription()->active()->exists()
                ? ClientType::PREMIUM->value
                : ClientType::NORMAL->value;

            // 9. Process Each Vendor Group and create VendorOrderData DTOs
            $vendorOrders = [];
            $grandTotals = [
                'subTotal'   => 0,
                'discount'   => 0,
                'shipping'   => 0,
                'vat'        => 0,
                'commission' => 0,
                'total'      => 0,
            ];

            // Calculate shipping per vendor (distribute total shipping proportionally)
            $numberOfVendors = $groupedItems->count();
            $shippingPerVendor = $numberOfVendors > 0 ? $totalShippingCost / $numberOfVendors : 0;

            foreach ($groupedItems as $vendorId => $items) {
                $vendorSubTotal = $items->sum('total');

                // Calculate Vendor Share of Discount
                $vendorDiscountShare = 0;
                if ($cartSubTotalForCoupon > 0) {
                    $vendorDiscountShare = ($vendorSubTotal / $cartSubTotalForCoupon) * $totalDiscountAmount;
                }

                $vendorShipping = $shippingPerVendor;
                $vendorTaxableAmount = max(0, $vendorSubTotal - $vendorDiscountShare);
                $vendorVat = $this->vat($vendorTaxableAmount);
                $vendorTotal = $vendorTaxableAmount + $vendorShipping + $vendorVat;

                // Get vendor's billing type to determine if commission should be calculated
                $vendor = $items->first()?->vendor;
                $vendor?->loadMissing('merchant');
                $billingType = $vendor?->merchant?->billing_type;

                // Only calculate commission if billing type is COMMISSION
                $vendorCommission = ($billingType === BillingType::COMMISSION)
                    ? $vendorSubTotal * ($commissionPercentage / 100)
                    : 0;

                // Create VendorOrderData DTO
                $vendorOrders[] = VendorOrderData::fromCalculation(
                    vendorId: $vendorId,
                    items: $items,
                    subTotal: $vendorSubTotal,
                    discount: $vendorDiscountShare,
                    shipping: $vendorShipping,
                    vat: $vendorVat,
                    commission: $vendorCommission,
                    total: $vendorTotal
                );

                // Accumulate grand totals
                $grandTotals['subTotal']   += $vendorSubTotal;
                $grandTotals['discount']   += $vendorDiscountShare;
                $grandTotals['shipping']   += $vendorShipping;
                $grandTotals['vat']        += $vendorVat;
                $grandTotals['commission'] += $vendorCommission;
                $grandTotals['total']      += $vendorTotal;
            }

            // 9.5. Validate deferred payment availability if payment method is deferred
            if ($paymentMethod === PaymentMethod::DEFERRED) {
                $vendorOrdersCollection = collect($vendorOrders);
                $this->deferredPaymentService->validateDeferredPaymentAvailability($user->id, $vendorOrdersCollection);
            }

            if ($paymentMethod === PaymentMethod::WALLET) {
                $walletService = WalletService::make($user);
                if ($walletService->getAvailableBalance() < $grandTotals['total']) {
                    throw new \Exception(trans('Insufficient wallet balance.'));
                }
            }

            // 11. Create Order Group
            $orderGroupData = OrderGroupData::create(
                number: 'ORDG-' . strtoupper(Str::random(10)),
                clientId: $user->id,
                locationId: $data['location_id'],
                client: $user,
                location: $location,
                phoneCode: $data['phone_code'] ?? null,
                phone: $data['phone'] ?? null,
                deliveryMethod: $deliveryMethod,
                route: $data['route'] ?? null
            );

            $orderGroup = OrderGroup::create($orderGroupData->toArray());

            // 12. Create Orders and Order Items using DTOs
            $orderCreatedAt = now(); // Capture timestamp once for all orders

            foreach ($vendorOrders as $vendorOrder) {
                // Get vendor model for snapshot
                $vendor = $vendorOrder->items->first()?->vendor;
                $vendor?->loadMissing('profile');

                // Create OrderData DTO
                $orderData = OrderData::fromVendorCalculation(
                    orderNumber: 'ORD-' . strtoupper(Str::random(10)),
                    orderGroupId: $orderGroup->id,
                    vendorId: $vendorOrder->vendorId,
                    locationId: $data['location_id'],
                    subTotal: $vendorOrder->subTotal,
                    discount: $vendorOrder->discount,
                    shipping: $vendorOrder->shipping,
                    vat: $vendorOrder->vat,
                    commission: $vendorOrder->commission,
                    vendorPayout: max(0, $vendorOrder->subTotal - $vendorOrder->commission),
                    total: $vendorOrder->total,
                    vendor: $vendor,
                    location: $location,
                );

                $orderArray = $orderData->toArray();
                $orderArray['created_at'] = $orderCreatedAt; // Set same timestamp
                $orderArray['updated_at'] = $orderCreatedAt;
                $orderArray['status_times'] = [OrderStatus::PENDING->value => $orderCreatedAt]; // Set status_times with same timestamp

                $order = Order::create($orderArray);

                // Create Order Items individually to trigger Observers (Inventory Deduction)
                foreach ($vendorOrder->items as $item) {
                    $orderItemData = OrderItemData::fromCartItem(
                        orderId: $order->id,
                        cartItem: $item,
                        clientType: $clientType,
                        vendorSubTotal: $vendorOrder->subTotal,
                        vendorDiscount: $vendorOrder->discount,
                        commissionPercentage: $commissionPercentage,
                        vatPercentage: $vatPercentage
                    );

                    OrderItem::create($orderItemData->toArray());
                }
            }

            // 13. Create the payment. It starts after this transaction ends.
            $details = PaymentData::create(
                vatPercentage: $vatPercentage,
                commissionPercentage: $commissionPercentage,
                subtotal: $grandTotals['subTotal'],
                discount: $grandTotals['discount'],
                discountPercentage: $coupon && $coupon->type === CouponType::PERCENTAGE ? $coupon->value : 0,
                shippingCost: $grandTotals['shipping'],
                vatAmount: $grandTotals['vat'],
                commissionAmount: $grandTotals['commission'],
                discountPaidBy: $coupon ? 'platform' : null
            )->toArray();

            if ($paymentMethod === PaymentMethod::DEFERRED) {
                $details += $this->deferTheRest($user, collect($vendorOrders), $orderGroup, $grandTotals);
            }

            $payment = $this->payments->create($orderGroup, $paymentMethod, $details);

            // 14. Track Coupon Usage
            if ($coupon && $totalDiscountAmount > 0) {
                $coupon->markAsUsed($user, $orderGroup);
            }

            // 15. Clear Cart. It is filled again if the payment fails.
            $cart->items()->delete();

            // 16. Return response using OrderCalculationResult DTO
            $calculationResult = OrderCalculationResult::fromGrandTotals(
                grandSubTotal: $grandTotals['subTotal'],
                grandDiscount: $grandTotals['discount'],
                grandShipping: $grandTotals['shipping'],
                grandVat: $grandTotals['vat'],
                grandCommission: $grandTotals['commission'],
                grandTotal: $grandTotals['total'],
                couponMessage: $couponMessage,
                couponStatus: $couponStatus
            );

            return array_merge(
                ['payment' => $payment],
                $calculationResult->toArray()
            );
        });

        $result = $this->payments->start($order['payment']);

        if ($result->isFailed()) {
            throw new PaymentException($result->reason);
        }

        return $order;
    }

    /**
     * Put everything but the shipping on the client's credit
     *
     * @return array The columns that a deferred payment adds
     */
    private function deferTheRest(User $user, Collection $vendorOrders, OrderGroup $orderGroup, array $totals): array
    {
        if ($totals['shipping'] <= 0) {
            throw new \Exception(trans('Deferred payment requires shipping cost to be paid online'));
        }

        $deferred = $this->deferredPaymentService->processDeferredPayment($user->id, $vendorOrders, $orderGroup);

        return [
            'deferred_invoice_id' => $deferred['deferred_invoice_id'],
            'metadata'            => [
                'original_total'        => $totals['total'],
                'online_payment_amount' => round($totals['shipping'], 2),
                'deferred_amount'       => round($totals['total'] - $totals['shipping'], 2),
            ],
        ];
    }


    /**
     * Calculate item details for cart items (matching CartService logic)
     * Sets base_price, discount, final_price, and total on each item
     */
    private function calculateCartItemDetails($items): void
    {
        foreach ($items as $item) {
            // Use variant pricing if variant_id exists, otherwise use product pricing
            if ($item->variant_id && $item->variant) {
                $basePrice  = (float) ($item->variant->price ?? 0);
                $finalPrice = (float) ($item->variant->price_after_discount ?? $basePrice);
            } else {
                $basePrice  = (float) ($item->product->price ?? 0);
                $finalPrice = (float) ($item->product->price_after_discount ?? $basePrice);
            }

            $discount = max(0, $basePrice - $finalPrice);
            $total = $finalPrice * $item->quantity;

            $item->base_price  = $basePrice;
            $item->discount    = $discount;
            $item->final_price = $finalPrice;
            $item->total       = $total;
        }
    }

    private function calculateSubTotal($items)
    {
        return $items->sum(function ($item) {
            // Use variant pricing if variant_id exists, otherwise use product pricing
            if ($item->variant_id && $item->variant) {
                $basePrice  = (float) ($item->variant->price ?? 0);
                $finalPrice = (float) ($item->variant->price_after_discount ?? $basePrice);
            } else {
                $basePrice  = (float) ($item->product->price ?? 0);
                $finalPrice = (float) ($item->product->price_after_discount ?? $basePrice);
            }
            return $finalPrice * $item->quantity;
        });
    }

    private function vat($amount): float
    {
        return $amount * (setting('vat') / 100);
    }



    public function rateOrder(User $user, array $data): void
    {
        $orderGroup = OrderGroup::findOrFail($data['order_group_id']);

        $map = [
            'product' => Product::class,
            'vendor'  => User::class,
            'driver'  => User::class,
        ];

        $rateableType = $map[$data['rateable_type']];

        $existingRating = Rate::where([
            'user_id'       => $user->id,
            'rateable_id'   => $data['rateable_id'],
            'rateable_type' => $rateableType,
            'order_group_id' => $orderGroup->id,
        ])->exists();

        if ($existingRating) {
            throw new \Exception(trans('You have already rated this item.'));
        }

        Rate::create([
            'user_id'       => $user->id,
            'rateable_id'   => $data['rateable_id'],
            'rateable_type' => $rateableType,
            'order_group_id' => $orderGroup->id,
            'rating'        => $data['rating'],
            'review'        => $data['review'] ?? null,
            'user_data'     => $user
        ]);
    }




    /**
     * Reorder - Copy order group items back to cart
     *
     * @param User $user
     * @param OrderGroup $orderGroup
     * @return void
     */
    public function reOrder(User $user, OrderGroup $orderGroup)
    {
        // Get or create user's cart
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        // Clear existing cart items
        $cart->items()->delete();

        $this->addToCart($cart, $orderGroup);

        // Mark order group as reordered
        $orderGroup->update(['re_order' => true]);
    }

    /**
     * Give the client the cart back after a failed payment, unless they
     * started a new one.
     */
    public function returnToCart(OrderGroup $orderGroup): void
    {
        $cart = Cart::firstOrCreate(['user_id' => $orderGroup->client_id]);

        if (!$cart->items()->exists()) {
            $this->addToCart($cart, $orderGroup);
        }
    }

    private function addToCart(Cart $cart, OrderGroup $orderGroup): void
    {
        // Get all order items from all orders in the order group
        $orderItems = $orderGroup->orders()
            ->with('items')
            ->get()
            ->pluck('items')
            ->flatten();

        // Create cart items from order items
        foreach ($orderItems as $orderItem) {
            CartItem::create([
                'cart_id'    => $cart->id,
                'vendor_id'  => $orderItem->order->vendor_id,
                'product_id' => $orderItem->product_id,
                'variant_id' => $orderItem->variant_id,
                'quantity'   => $orderItem->quantity,
            ]);
        }
    }

    /**
     * Validate that requested quantities are available in stock
     *
     * @param \Illuminate\Support\Collection $cartItems
     * @throws \Exception
     * @return void
     */
    private function validateQuantityAvailability($cartItems): void
    {
        foreach ($cartItems as $item) {
            // The same product can be on more than one line
            $requestedQty = $cartItems->where('product_id', $item->product_id)->where('variant_id', $item->variant_id)->sum('quantity');

            // Check if this is a variant product or simple product
            if ($item->variant_id && $item->variant) {
                // Variant product - check variant inventory
                $availableQty = $item->variant->available_quantity;
                $productName = $item->product->name . ' (' . $item->variant->variantFeatures->pluck('featureValue.value')->join(', ') . ')';
            } else {
                // Simple product - check product inventory
                $availableQty = $item->product->available_quantity;
                $productName = $item->product->name;
            }

            // Validate quantity
            if ($requestedQty > $availableQty) {
                throw new \Exception(
                    trans('Insufficient stock for :product. Requested: :requested, Available: :available', [
                        'product' => $productName,
                        'requested' => $requestedQty,
                        'available' => $availableQty
                    ])
                );
            }

            // Additional check: ensure available quantity is greater than 0
            if ($availableQty <= 0) {
                throw new \Exception(
                    trans('Product :product is out of stock', [
                        'product' => $productName
                    ])
                );
            }
        }
    }
}
