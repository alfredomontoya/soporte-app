<?php

namespace App\Services\Distance;

use App\Contracts\DistanceProvider;

/** Deterministic driver used until real map credentials are configured. */
class SimulatorDistanceProvider implements DistanceProvider
{
    public function distanceInKm(float $originLat, float $originLng, float $destinationLat, float $destinationLng): float
    {
        return round((float) config('support.integrations.maps.simulated_distance_km', 12), 2);
    }
}
