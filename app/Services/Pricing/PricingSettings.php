<?php

namespace App\Services\Pricing;

use App\Models\PricingSetting;

/** Resolves administrable pricing parameters with a config fallback. */
class PricingSettings
{
    /** Keys an administrator may change from the pricing settings screen. */
    public const SETTABLE_KEYS = [
        'transport.rate_per_km',
        'transport.minimum',
        'transport.home_visit_charge',
        'transport.max_distance_km',
        'transport.billable_trips',
        'transport.return_included',
        'quotation.validity_days',
        'tax.rate',
        'discount.percent',
        'discount.fixed',
        'discount.max_percent',
        'discount.max_amount',
    ];

    /** @var array<string, mixed> */
    private array $cache = [];

    /** @return array<string, string> */
    private function configKeys(): array
    {
        return [
            'transport.rate_per_km' => 'support.pricing.rate_per_km',
            'transport.minimum' => 'support.pricing.minimum_transport',
            'transport.home_visit_charge' => 'support.pricing.home_visit_charge',
            'transport.max_distance_km' => 'support.pricing.max_distance_km',
            'transport.billable_trips' => 'support.pricing.billable_trips',
            'transport.return_included' => 'support.pricing.pickup_return_included',
            'quotation.validity_days' => 'support.pricing.quotation_validity_days',
            'tax.rate' => 'support.pricing.tax_rate',
            'discount.percent' => 'support.pricing.discount_percent',
            'discount.fixed' => 'support.pricing.discount_fixed',
            'discount.max_percent' => 'support.pricing.discount_max_percent',
            'discount.max_amount' => 'support.pricing.discount_max_amount',
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $setting = PricingSetting::query()->where('key', $key)->first();
        $stored = $setting?->value;
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;
        $value = is_array($decoded) && array_key_exists('value', $decoded)
            ? $decoded['value']
            : null;

        if ($value === null) {
            $configKeys = $this->configKeys();
            $value = isset($configKeys[$key]) ? config($configKeys[$key]) : $default;
        }

        return $this->cache[$key] = $value ?? $default;
    }

    public function float(string $key, float $default): float
    {
        return (float) $this->get($key, $default);
    }

    public function int(string $key, int $default): int
    {
        return (int) $this->get($key, $default);
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->get($key, $default);

        // Environment values arrive as strings: (bool) 'false' would be true.
        return is_string($value)
            ? filter_var($value, FILTER_VALIDATE_BOOLEAN)
            : (bool) $value;
    }

    /**
     * @param  array<string, int|float|bool|string>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            PricingSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => ['value' => $value], 'description' => 'Administrated from the pricing settings screen'],
            );
        }

        $this->cache = [];
    }
}
