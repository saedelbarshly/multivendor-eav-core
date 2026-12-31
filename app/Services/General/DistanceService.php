<?php

namespace App\Services\General;

use App\Models\Location;
use Illuminate\Support\Collection;

/**
 * Measures in straight lines. A maps service can replace this class without a
 * change anywhere else.
 */
class DistanceService
{
    /**
     * The way of a driver who collects from every stop and ends at the client.
     * It starts at the stop farthest from the client and goes to the nearest
     * stop left each time.
     *
     * @param Collection<int, Location> $stops
     * @return float In kilometers
     */
    public function route(Collection $stops, Location $client): float
    {
        $current = $stops->sortByDesc(fn (Location $stop) => $this->between($stop, $client))->first();

        if (!$current) {
            return 0;
        }

        $length = 0;
        $left = $stops->reject(fn (Location $stop) => $stop->is($current));

        while ($left->isNotEmpty()) {
            $next = $left->sortBy(fn (Location $stop) => $this->between($current, $stop))->first();
            $length += $this->between($current, $next);
            $left = $left->reject(fn (Location $stop) => $stop->is($next));
            $current = $next;
        }

        return $length + $this->between($current, $client);
    }

    private function between(Location $from, Location $to): float
    {
        return distance($from->lat, $from->lng, $to->lat, $to->lng);
    }
}
