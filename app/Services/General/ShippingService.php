<?php

namespace App\Services\General;

use App\DTO\Order\ShippingQuote;
use App\Enums\DeliveryMethod;
use App\Models\Guest;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** The shipping price of a cart. The cart and the order both use it, so they show the same price. */
class ShippingService
{
    public function __construct(private readonly DistanceService $distances) {}

    /**
     * (distance * price_per_km) + (number of vendors * price_per_stop) + fixed_fee
     *
     * @param Collection $items Cart items
     * @param Location|null $address Where the client wants the order. The cart can be opened without one.
     * @param float|null $sentDistance The way on the road, measured by the app. Without it the
     *                                 distance is a straight line. Zero counts as not sent.
     */
    public function quote(
        Collection $items,
        User|Guest $user,
        ?Location $address,
        string $deliveryMethod,
        ?float $sentDistance = null
    ): ShippingQuote {
        if ($deliveryMethod === DeliveryMethod::RECEIVE->value) {
            return new ShippingQuote(cost: 0);
        }

        $distance = match (true) {
            $sentDistance > 0 => $sentDistance,
            $address && $this->hasCoordinates($address) => $this->distances->route($this->vendorLocations($items), $address),
            default => null,
        };

        if ($user instanceof User && $user->subscription()->active()->exists()) {
            return new ShippingQuote(cost: 0, distance: $distance);
        }

        $fixedFee = (float) setting('fixed_fee');

        if ($distance === null) {
            return new ShippingQuote(cost: $fixedFee);
        }

        $cost = $distance * (float) setting('price_per_km')
            + $items->unique('vendor_id')->count() * (float) setting('price_per_stop')
            + $fixedFee;

        return new ShippingQuote(cost: round($cost, 2), distance: $distance);
    }

    /**
     * The default location of each vendor. A vendor with no coordinates is left out.
     */
    private function vendorLocations(Collection $items): \Illuminate\Support\Collection
    {
        return $items->loadMissing('vendor.locations')
            ->pluck('vendor')
            ->filter()
            ->unique('id')
            ->map(fn (User $vendor) => $vendor->locations
                ->filter($this->hasCoordinates(...))
                ->sortByDesc('is_default')
                ->first())
            ->filter()
            ->values()
            ->toBase();
    }

    private function hasCoordinates(Location $location): bool
    {
        return $location->lat !== null && $location->lng !== null;
    }
}
