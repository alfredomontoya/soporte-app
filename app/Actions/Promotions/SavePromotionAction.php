<?php

namespace App\Actions\Promotions;

use App\Models\Promotion;
use Illuminate\Support\Facades\DB;

/** Creates or updates a promotion together with its services and modalities. */
class SavePromotionAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Promotion $promotion = null): Promotion
    {
        $promotion ??= new Promotion;
        $serviceIds = is_array($data['service_ids'] ?? null) ? array_values($data['service_ids']) : [];
        $modalityIds = is_array($data['modality_ids'] ?? null) ? array_values($data['modality_ids']) : [];
        unset($data['service_ids'], $data['modality_ids']);

        if (array_key_exists('code', $data)) {
            $data['code'] = is_string($data['code']) && trim($data['code']) !== ''
                ? strtoupper(trim($data['code']))
                : null;
        }

        DB::transaction(static function () use ($promotion, $data, $serviceIds, $modalityIds): void {
            $promotion->fill($data)->save();
            $promotion->services()->sync($serviceIds);
            $promotion->modalities()->sync($modalityIds);
        });

        return $promotion->load(['services', 'modalities', 'category', 'customer']);
    }
}
