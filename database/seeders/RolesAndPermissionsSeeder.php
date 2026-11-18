<?php

namespace Database\Seeders;

use App\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Grants the backend-side permissions described in the master specification. */
class RolesAndPermissionsSeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const PERMISSIONS = [
        RoleEnum::ADMIN->value => [
            'manage users',
            'manage technicians',
            'manage customers',
            'manage branches',
            'manage categories',
            'manage services',
            'manage prices',
            'manage promotions',
            'manage combos',
            'view conversations',
            'respond conversations',
            'manage requests',
            'approve quotations',
            'schedule visits',
            'assign technicians',
            'view reports',
            'manage backups',
            'restore backups',
            'configure integrations',
        ],
        RoleEnum::TECHNICIAN->value => [
            'view schedule',
            'view assigned requests',
            'view assigned customers',
            'respond assigned conversations',
            'request conversation access',
            'update job status',
            'register diagnostics',
            'register observations',
            'attach photos',
            'register materials',
            'propose additional work',
            'request extra authorization',
            'finish work',
        ],
        RoleEnum::CUSTOMER->value => [
            'view catalog',
            'request services',
            'view prices',
            'request quotations',
            'respond quotations',
            'view own requests',
            'view own history',
            'chat with bot',
            'request human support',
            'view service status',
            'view promotions',
        ],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $roleName => $permissionNames) {
            $role = Role::findOrCreate($roleName, 'web');

            foreach ($permissionNames as $permissionName) {
                $permission = Permission::findOrCreate($permissionName, 'web');
                $role->givePermissionTo($permission);
            }
        }
    }
}
