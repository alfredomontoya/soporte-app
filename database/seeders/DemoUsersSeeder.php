<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Technician;
use App\Models\User;
use App\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Local-only demo accounts. Never executed outside the local environment. */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['admin@example.com', 'Administrador', Role::ADMIN],
            ['technician@example.com', 'Técnico', Role::TECHNICIAN],
            ['customer@example.com', 'Cliente', Role::CUSTOMER],
        ];

        foreach ($accounts as [$email, $name, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                    'is_active' => true,
                ],
            );

            $user->syncRoles([$role->value]);

            if ($role === Role::TECHNICIAN) {
                Technician::firstOrCreate(['user_id' => $user->id], ['is_active' => true]);
            }

            if ($role === Role::CUSTOMER) {
                Customer::firstOrCreate(['user_id' => $user->id], ['name' => $name, 'email' => $email]);
            }
        }
    }
}
