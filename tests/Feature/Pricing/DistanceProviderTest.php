<?php

use App\Contracts\DistanceProvider;
use App\Exceptions\DistanceProviderException;
use App\Services\Distance\OsrmDistanceProvider;
use App\Services\Distance\SimulatorDistanceProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

test('the default driver returns a deterministic distance without network calls', function () {
    config()->set('support.integrations.maps.driver', 'simulator');
    config()->set('support.integrations.maps.simulated_distance_km', 17);
    Http::preventStrayRequests();

    $provider = app(DistanceProvider::class);

    expect($provider)->toBeInstanceOf(SimulatorDistanceProvider::class)
        ->and($provider->distanceInKm(-17.78, -63.18, -17.82, -63.22))->toBe(17.0);
});

test('the OSRM driver uses road route distance returned by the provider', function () {
    config()->set('support.integrations.maps.driver', 'osrm');
    config()->set('support.integrations.maps.osrm_url', 'https://routing.example.test');

    Http::preventStrayRequests();
    Http::fake([
        'https://routing.example.test/route/v1/driving/*' => Http::response([
            'routes' => [['distance' => 15400]],
        ]),
    ]);

    $provider = app(DistanceProvider::class);

    expect($provider)->toBeInstanceOf(OsrmDistanceProvider::class)
        ->and($provider->distanceInKm(-17.7833, -63.1821, -17.8, -63.2))->toBe(15.4);

    Http::assertSent(fn (Request $request): bool => str_contains(
        $request->url(),
        '/route/v1/driving/-63.1821,-17.7833;-63.2,-17.8',
    ));
});

test('the OSRM driver fails explicitly when the provider returns an error', function () {
    config()->set('support.integrations.maps.osrm_url', 'https://routing.example.test');

    Http::preventStrayRequests();
    Http::fake([
        'https://routing.example.test/*' => Http::response([], 503),
    ]);

    expect(fn () => (new OsrmDistanceProvider)->distanceInKm(-17.78, -63.18, -17.8, -63.2))
        ->toThrow(DistanceProviderException::class);
});

test('the OSRM driver rejects a response without a route', function () {
    config()->set('support.integrations.maps.osrm_url', 'https://routing.example.test');

    Http::preventStrayRequests();
    Http::fake([
        'https://routing.example.test/*' => Http::response(['routes' => []]),
    ]);

    expect(fn () => (new OsrmDistanceProvider)->distanceInKm(-17.78, -63.18, -17.8, -63.2))
        ->toThrow(DistanceProviderException::class);
});
