<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent and production-safe: creates the core roles and permissions and
 * gives Super Admin every core permission. The deploy script runs it on every deploy.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    public const PERMISSIONS = [
        'manage-users',
        'manage-suppliers',
        'manage-medicines',
        'manage-manufacturers',
        'manage-purchases',
        'manage-roles-permission',
        'manage-settings',
        'manage-branches',
        'manage-pos',
        'manage-sales',
        'manage-customers',
        'edit-stock-transactions',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        Role::firstOrCreate(['name' => 'User']);
        Role::firstOrCreate(['name' => 'Super Admin'])->givePermissionTo(self::PERMISSIONS);
    }
}
