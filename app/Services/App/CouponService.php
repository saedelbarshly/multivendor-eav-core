<?php

namespace App\Services\App;

use App\Models\User;
use App\Models\Coupon;
use App\Enums\CouponType;

class CouponService
{
    /**
     * @param string|null $code
     * @param User $user
     * @param float $amount
     * @param \Illuminate\Support\Collection|null $cartItems
     * @return array{0: ?Coupon, 1: float, 2: ?string, 3: int}
     */
    public function applyCoupon(?string $code, User $user, float $amount, $cartItems = null): array
    {
        if (!$code) {
            return [null, 0, null, 400];
        }

        $coupon = Coupon::with(['applicable'])
            ->where('code', $code)
            ->first();

        if (!$coupon) {
            return [null, 0, trans('Invalid Coupon code'), 400];
        }

        if (!$coupon->isValid($user)) {
            return [$coupon, 0, trans('Coupon is not valid or expired'), 400];
        }

        // Check if coupon is applicable to cart items
        if ($cartItems && $cartItems->isNotEmpty()) {
            [$isApplicable, $errorMessage] = $coupon->isApplicableToCart($cartItems);
            if (!$isApplicable) {
                return [$coupon, 0, $errorMessage, 400];
            }
        }

        $limitError = $this->checkLimits($amount, $coupon);

        if ($limitError) {
            return [$coupon, 0, $limitError, 400];
        }

        $discount = $this->calculateDiscount($amount, $coupon);

        return [$coupon, $discount, trans('Coupon applied successfully'), 200]; // Successful application
    }

    private function checkLimits(float $amount, Coupon $coupon): ?string
    {
        // Check Min Order Total
        if ($coupon->min_order_total && $amount < $coupon->min_order_total) {
            return trans('The minimum order total for this coupon is :min', [
                'min' => $coupon->min_order_total
            ]);
        }

        // Check Max Order Total (usually for max discount, but if it implies max cart value for eligibility)
        if ($coupon->max_order_total && $amount > $coupon->max_order_total) {
            return trans('The maximum order total for this coupon is :max', [
                'max' => $coupon->max_order_total
            ]);
        }

        return null;
    }

    private function calculateDiscount(float $amount, Coupon $coupon): float
    {
        if ($coupon->type == CouponType::PERCENTAGE) {
            $discount = ($amount * $coupon->value) / 100;
        } else { // Fixed Amount
            $discount = $coupon->value;
        }

        // Optional: Ensure discount doesn't exceed total amount
        return min($discount, $amount);
    }
}
