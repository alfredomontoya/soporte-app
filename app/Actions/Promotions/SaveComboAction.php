<?php

namespace App\Actions\Promotions;

use App\Models\Combo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates or updates a combo with its services and modalities. */
class SaveComboAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Combo $combo = null): Combo
    {
        $combo ??= new Combo;
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $modalityIds = is_array($data['modality_ids'] ?? null) ? array_values($data['modality_ids']) : [];
        unset($data['items'], $data['modality_ids']);

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug((string) ($data['name'] ?? ''));
        }

        $individualPrice = (float) ($data['individual_price'] ?? 0);
        $promotionalPrice = (float) ($data['promotional_price'] ?? 0);
        $data['discount_amount'] = round(max(0.0, $individualPrice - $promotionalPrice), 2);

        $pivot = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['service_id'])) {
                continue;
            }

            $pivot[(int) $item['service_id']] = ['quantity' => (int) ($item['quantity'] ?? 1)];
        }

        DB::transaction(static function () use ($combo, $data, $pivot, $modalityIds): void {
            $combo->fill($data)->save();
            $combo->services()->sync($pivot);
            $combo->modalities()->sync($modalityIds);
        });

        return $combo->load(['items.service', 'modalities']);
    }
}
