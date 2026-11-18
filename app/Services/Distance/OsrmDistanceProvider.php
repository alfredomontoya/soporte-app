<?php

namespace App\Services\Distance;

use App\Contracts\DistanceProvider;
use App\Exceptions\DistanceProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/** Uses OSRM road routes; coordinates are sent as longitude,latitude pairs. */
class OsrmDistanceProvider implements DistanceProvider
{
    public function distanceInKm(float $originLat, float $originLng, float $destinationLat, float $destinationLng): float
    {
        $baseUrl = rtrim((string) config('support.integrations.maps.osrm_url'), '/');
        $route = sprintf('%s,%s;%s,%s', $originLng, $originLat, $destinationLng, $destinationLat);
        $url = "{$baseUrl}/route/v1/driving/{$route}";

        try {
            $response = Http::connectTimeout(3)
                ->timeout(5)
                ->get($url, ['overview' => 'false'])
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            throw new DistanceProviderException('No se pudo consultar el proveedor de distancias.', 0, $exception);
        }

        $meters = $response->json('routes.0.distance');

        if (! is_numeric($meters)) {
            throw new DistanceProviderException('El proveedor de distancias no devolvió una ruta válida.');
        }

        return round(((float) $meters) / 1000, 2);
    }
}
