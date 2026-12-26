<?php

namespace App\Services\App;

use App\Models\User;
use App\Models\Guest;
use App\Models\Coupon;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use App\Enums\ClientCreditStatus;
use App\Enums\DeferredInvoiceStatus;
use Illuminate\Support\Collection;
use App\Http\Resources\Api\App\Cart\CartItemResource;

class CartService
{
    public function __construct(protected CouponService $couponService) {}

    public function calculate(
        Collection $items,
        User|Guest $user,
        $distance = null,
        $couponCode = null,
        $deliveryMethod = null,
        $paymentMethod = null
    ): array {

        $cartSubTotal = $this->calcCartItem($items);

        // Calculate shipping cost based on distance and number of vendors
        // If delivery method is 'receive', shipping cost is 0
        $totalShipping = $this->calculateShippingCost($items, $distance, $deliveryMethod);

        // 2️⃣ Coupon
        // Only authenticated Users can apply coupons, Guests cannot
        if ($user instanceof User && $couponCode) {
            [$coupon, $discountAmount, $couponMessage, $couponStatus] =
                $this->couponService->applyCoupon($couponCode, $user, $cartSubTotal, $items);
        } else {
            // Guest users or no coupon code provided
            $coupon = null;
            $discountAmount = 0;
            $couponMessage = $user instanceof Guest ? trans('Guests cannot apply coupons') : null;
            $couponStatus = $user instanceof Guest ? false : null;
        }

        // Suggest first-order coupon if user is eligible and no coupon applied
        $suggestedFirstOrderCoupon = null;
        if ($user instanceof User && !$couponCode) {
            $suggestedFirstOrderCoupon = $this->getSuggestedFirstOrderCoupon($user, $cartSubTotal, $items);
        }

        // 3️⃣ Totals
        $totalAfterDiscount = max(0, $cartSubTotal - $discountAmount);
        $vatAmount          = $this->vat($totalAfterDiscount);
        $total              = $totalAfterDiscount + $vatAmount + $totalShipping;

        $response = [
            'items'           => CartItemResource::collection($items),
            'sub_total'       => round($cartSubTotal, 2),
            'shipping_cost'   => round($totalShipping, 2),
            'vat'             => round($vatAmount, 2),
            'total'           => round($total, 2),
        ];

        if ($distance) {
            $response['distance'] = round($distance, 2);
        }

        if ($couponCode) {
            $response['discount']       = round($discountAmount, 2);
            $response['value']          = $coupon?->value;
            $response['coupon_type']    = $coupon?->type;
            $response['coupon_message'] = $couponMessage;
            $response['coupon_status']  = $couponStatus;
        }

        // Add suggested first-order coupon if available
        if ($suggestedFirstOrderCoupon) {
            $response['suggested_first_order_coupon'] = [
                'code' => $suggestedFirstOrderCoupon->code,
                'name' => $suggestedFirstOrderCoupon->name,
                'description' => $suggestedFirstOrderCoupon->description,
                'type' => $suggestedFirstOrderCoupon->type,
                'value' => $suggestedFirstOrderCoupon->value,
                'message' => trans('You are eligible for a first order discount! Apply code: :code', ['code' => $suggestedFirstOrderCoupon->code])
            ];
        }

        // 4️⃣ Deferred Payment Calculation
        if ($user instanceof User && $paymentMethod === 'deferred') {
            $deferredDetails = $this->calculateDeferredPayment($user, $items, $totalAfterDiscount, $vatAmount, $totalShipping);
            $response = array_merge($response, $deferredDetails);
        }

        return $response;
    }

    /**
     * Calculate shipping cost based on distance and number of vendors
     * Formula: (distance * price_per_km) + (number_of_vendors * price_per_stop) + fixed_fee
     * If delivery method is 'receive', shipping cost is 0
     */
    private function calculateShippingCost(Collection $items, ?float $distance = null, ?string $deliveryMethod = null): float
    {
        // If delivery method is 'receive', no shipping cost
        if ($deliveryMethod === 'receive') {
            return 0;
        }

        // Get shipping settings
        $pricePerKm = (float) setting('price_per_km') ?: 0;
        $pricePerStop = (float) setting('price_per_stop') ?: 0;
        $fixedFee = (float) setting('fixed_fee') ?: 0;

        // If no distance provided, return only fixed fee
        if (!$distance || $distance <= 0) {
            return $fixedFee;
        }

        // Count unique vendors in cart
        $numberOfVendors = $items->pluck('vendor_id')->unique()->count();

        // Calculate shipping cost
        $distanceCost = $distance * $pricePerKm;
        $stopsCost = $numberOfVendors * $pricePerStop;
        $totalShipping = $distanceCost + $stopsCost + $fixedFee;

        return max(0, $totalShipping); // Ensure non-negative
    }

    /**
     * Get suggested first-order coupon for eligible users
     */
    private function getSuggestedFirstOrderCoupon(User $user, float $cartSubTotal, Collection $items): ?Coupon
    {
        // Check if user has any completed orders
        $hasCompletedOrder = $user->clientOrders()->exists();

        // If user already has orders, don't suggest first-order coupon
        if ($hasCompletedOrder) {
            return null;
        }

        $now = now();

        // Find the best first-order coupon that is valid for this user and cart
        // We use a simpler query here and validate in the loop
        $allFirstOrderCoupons = Coupon::query()
            ->with(['applicable'])
            ->where('is_active', true)
            ->where('is_first_order', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            })
            ->get();

        $firstOrderCoupon = $allFirstOrderCoupons->first(function ($coupon) use ($user, $cartSubTotal, $items) {
            // Check if coupon is valid for this user (includes all validation logic)
            if (!$coupon->isValid($user)) {
                return false;
            }

            // Check if coupon is applicable to cart items
            [$isApplicable, ] = $coupon->isApplicableToCart($items);
            if (!$isApplicable) {
                return false;
            }

            // Check min/max order totals
            if ($coupon->min_order_total && $cartSubTotal < $coupon->min_order_total) {
                return false;
            }

            if ($coupon->max_order_total && $cartSubTotal > $coupon->max_order_total) {
                return false;
            }

            return true;
        });

        return $firstOrderCoupon;
    }

    private function calcCartItem(Collection $items): float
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

        return $items->sum('total');
    }

    private function vat($amount): float
    {
        return $amount * (setting('vat') / 100);
    }

    /**
     * Calculate deferred payment breakdown per vendor
     * Shipping cost is paid online, product subtotal + VAT goes to credit
     */
    private function calculateDeferredPayment(User $user, Collection $items, float $totalAfterDiscount, float $vatAmount, float $shippingCost): array
    {
        // Get user's accepted deferred invoice
        $deferredInvoice = DeferredInvoice::where('user_id', $user->id)
            ->where('status', DeferredInvoiceStatus::ACCEPTED)
            ->first();

        if (!$deferredInvoice) {
            return [
                'deferred_payment_available' => false,
                'deferred_payment_message' => trans('No accepted deferred invoice found'),
            ];
        }

        // Group items by vendor
        $vendorGroups = $items->groupBy('vendor_id');

        $deferredVendors = [];
        $totalDeferredAmount = 0;
        $unavailableVendors = [];

        foreach ($vendorGroups as $vendorId => $vendorItems) {
            // Calculate vendor subtotal (products only, no shipping)
            $vendorSubtotal = $vendorItems->sum('total');

            // Calculate VAT for this vendor's subtotal
            $vendorVat = $this->vat($vendorSubtotal);

            // Total amount to be deferred for this vendor (subtotal + VAT)
            $vendorDeferredAmount = $vendorSubtotal + $vendorVat;

            // Always add to total deferred amount (regardless of credit availability)
            $totalDeferredAmount += $vendorDeferredAmount;

            // Get active credit for this vendor
            $credit = ClientCredit::where('deferred_invoice_id', $deferredInvoice->id)
                ->where('vendor_id', $vendorId)
                ->where('is_active', 1)
                ->where('status', ClientCreditStatus::ACTIVE)
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->first();

            if (!$credit) {
                $unavailableVendors[] = [
                    'vendor_id' => $vendorId,
                    'vendor_name' => $vendorItems->first()->product->user->merchant->name ?? 'Unknown',
                    'deferred_amount' => number_format($vendorDeferredAmount, 2, '.', ','),
                    'reason' => trans('No active credit found for this vendor'),
                ];
                continue;
            }

            // Check available credit
            $availableCredit = $credit->credit_limit - $credit->used_credit;

            if ($availableCredit < $vendorDeferredAmount) {
                $unavailableVendors[] = [
                    'vendor_id' => $vendorId,
                    'vendor_name' => $vendorItems->first()->product->user->merchant->name ?? 'Unknown',
                    'deferred_amount' => number_format($vendorDeferredAmount, 2, '.', ','),
                    'available_credit' => number_format($availableCredit, 2, '.', ','),
                    'reason' => trans('Insufficient credit balance'),
                ];
                continue;
            }

            // Vendor has sufficient credit
            $deferredVendors[] = [
                'vendor_id' => $vendorId,
                'vendor_name' => $vendorItems->first()->product->user->merchant->name ?? 'Unknown',
                'deferred_amount' => number_format($vendorDeferredAmount, 2, '.', ','),
                'remaining_credit_after' => number_format($availableCredit - $vendorDeferredAmount, 2, '.', ','),
            ];
        }

        // If any vendor doesn't have sufficient credit, deferred payment is not fully available
        $isFullyAvailable = empty($unavailableVendors);

        $response = [
            'deferred_payment_available' => $isFullyAvailable,
            'deferred_payment' => [
                'total_deferred_amount' => number_format($totalDeferredAmount, 2, '.', ','),
                'online_payment_amount' => number_format($shippingCost, 2, '.', ','), // Only shipping is paid online
                'vendors' => $deferredVendors,
            ],
        ];

        if (!$isFullyAvailable) {
            $response['deferred_payment']['unavailable_vendors'] = $unavailableVendors;
            $response['deferred_payment_message'] = trans('Deferred payment is not available for all vendors in your cart');
        }

        return $response;
    }
}
