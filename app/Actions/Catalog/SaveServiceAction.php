<?php

namespace App\Actions\Catalog;

use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates or updates a service together with its allowed modalities. */
class SaveServiceAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Service $service = null): Service
    {
        $service ??= new Service;
        $modalityIds = is_array($data['modality_ids'] ?? null) ? array_values($data['modality_ids']) : [];
        unset($data['modality_ids']);

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug((string) ($data['name'] ?? ''));
        }

        DB::transaction(static function () use ($service, $data, $modalityIds): void {
            $service->fill($data)->save();
            $service->modalities()->sync($modalityIds);
        });

        return $service->load(['category', 'modalities']);
    }
}
