<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UpdatePricingSettingsRequest;
use App\Models\PricingSetting;
use App\Services\Pricing\PricingSettings;
use Illuminate\Http\JsonResponse;

class PricingSettingsController extends Controller
{
    public function __construct(private PricingSettings $settings) {}

    public function index(): JsonResponse
    {
        return response()->json($this->currentSettings());
    }

    public function update(UpdatePricingSettingsRequest $request): JsonResponse
    {
        $values = [];
        $submitted = $request->validated()['settings'] ?? [];
        $submitted = is_array($submitted) ? $submitted : [];

        foreach ($submitted as $setting) {
            if (is_array($setting) && is_string($setting['key'] ?? null) && is_numeric($setting['value'] ?? null)) {
                $values[$setting['key']] = (float) $setting['value'];
            }
        }

        $this->settings->setMany($values);

        return response()->json($this->currentSettings());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function currentSettings(): array
    {
        return PricingSetting::query()
            ->orderBy('key')
            ->get()
            ->map(static function (PricingSetting $setting): array {
                $rawValue = $setting->getRawOriginal('value');
                $decoded = is_string($rawValue) ? json_decode($rawValue, true) : null;

                return [
                    'key' => $setting->key,
                    'value' => is_array($decoded) ? ($decoded['value'] ?? null) : $decoded,
                    'description' => $setting->description,
                ];
            })
            ->values()
            ->all();
    }
}
