<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Casts\Attribute;

trait HasOfferDiscounts
{
    /**
     * Get current discount from active offer
     */
    protected function currentDiscount(): Attribute
    {
        return Attribute::make(
            get: function () {
                if (!$this->currentOffer || !$this->currentOffer->is_active) {
                    return 0;
                }

                return (float) $this->currentOffer->discount;
            }
        );
    }

    /**
     * Get price after applying discount
     */
    protected function priceAfterDiscount(): Attribute
    {
        return Attribute::make(
            get: function () {
                $price = $this->price;
                $discount = $this->currentDiscount; // Uses the client-specific discount

                if ($discount > 0) {
                    return (float) ($price - ($price * ($discount / 100)));
                }

                return (float) $price;
            }
        );
    }

    /**
     * Check if the discount is currently active
     */
    public function isDiscountActive(): bool
    {
        return $this->currentOffer !== null;
    }
}
