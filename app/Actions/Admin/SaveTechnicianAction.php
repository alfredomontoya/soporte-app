<?php

namespace App\Actions\Admin;

use App\Models\Technician;
use App\Models\User;
use App\Role;
use Illuminate\Support\Facades\DB;

/** Creates the account when needed and keeps specialties and availability in sync. */
class SaveTechnicianAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Technician $technician = null): Technician
    {
        $specialtyIds = is_array($data['specialty_ids'] ?? null) ? array_values($data['specialty_ids']) : [];
        $availability = is_array($data['availability'] ?? null) ? $data['availability'] : [];
        $userId = isset($data['user_id']) ? (int) $data['user_id'] : null;

        unset($data['specialty_ids'], $data['availability'], $data['user_id']);

        $technician ??= new Technician;

        DB::transaction(function () use ($technician, $data, $specialtyIds, $availability, $userId): void {
            $user = $this->resolveUser($technician, $userId, $data);
            $technician->user()->associate($user);
            $technician->fill($data)->save();

            $technician->specialties()->delete();

            foreach (array_unique($specialtyIds) as $categoryId) {
                $technician->specialties()->create(['service_category_id' => $categoryId]);
            }

            $technician->availability()->delete();

            $seenSlots = [];

            foreach ($availability as $slot) {
                $key = $slot['day_of_week'].'|'.$slot['start_time'];

                if (isset($seenSlots[$key])) {
                    continue;
                }

                $seenSlots[$key] = true;
                $technician->availability()->create([
                    'day_of_week' => $slot['day_of_week'],
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'is_available' => (bool) ($slot['is_available'] ?? true),
                ]);
            }
        });

        return $technician->load([
            'user',
            'specialties.serviceCategory',
            'availability',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUser(Technician $technician, ?int $userId, array &$data): User
    {
        $user = $technician->exists
            ? $technician->user
            : ($userId !== null ? User::query()->findOrFail($userId) : null);

        $user ??= new User;

        if (array_key_exists('password', $data) && blank($data['password'])) {
            unset($data['password']);
        }

        $user->fill($data)->save();
        $user->syncRoles([Role::TECHNICIAN->value]);

        return $user;
    }
}
