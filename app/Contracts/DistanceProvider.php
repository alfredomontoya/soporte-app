<?php

namespace App\Contracts;

interface DistanceProvider
{
    /**
     * Return the real route distance, never a straight line between coordinates.
     */
    public function distanceInKm(float $originLat, float $originLng, float $destinationLat, float $destinationLng): float;
}
