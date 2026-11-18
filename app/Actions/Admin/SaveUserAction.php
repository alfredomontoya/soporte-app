<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates and updates accounts while protecting the last active administrator. */
class SaveUserAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?User $user = null, ?User $actor = null): User
    {
        $role = isset($data['role']) ? (string) $data['role'] : null;
        unset($data['role']);

        if (array_key_exists('password', $data) && blank($data['password'])) {
            unset($data['password']);
        }

        $user ??= new User;
        $isNew = ! $user->exists;

        $this->guardAdministrator($user, $data, $role, $actor, $isNew);

        DB::transaction(function () use ($user, $data, $role): void {
            $user->fill($data)->save();

            if ($role !== null) {
                $user->syncRoles([$role]);
            }
        });

        return $user->load('roles', 'customer', 'technician');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardAdministrator(
        User $user,
        array $data,
        ?string $role,
        ?User $actor,
        bool $isNew,
    ): void {
        if ($isNew) {
            return;
        }

        $wasAdmin = $user->hasRole(Role::ADMIN->value);
        $willBeActiveAdmin = $wasAdmin
            && ($role === null || $role === Role::ADMIN->value)
            && (bool) ($data['is_active'] ?? $user->is_active);

        if ($actor !== null && $actor->id === $user->id) {
            if (array_key_exists('is_active', $data) && ! (bool) $data['is_active']) {
                throw ValidationException::withMessages([
                    'is_active' => 'No puede desactivar su propia cuenta.',
                ]);
            }

            if ($role !== null && $role !== Role::ADMIN->value) {
                throw ValidationException::withMessages([
                    'role' => 'No puede quitarse el rol de administrador.',
                ]);
            }
        }

        if ($wasAdmin && ! $willBeActiveAdmin && $this->activeAdministrators() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'Debe existir al menos un administrador activo.',
            ]);
        }
    }

    private function activeAdministrators(): int
    {
        return User::query()
            ->where('is_active', true)
            ->role(Role::ADMIN->value)
            ->count();
    }
}
