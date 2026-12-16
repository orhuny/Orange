<?php

declare(strict_types=1);

use App\Support\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the report, wallet and audit permissions and gives the starter roles that
 * already exist the ones their definition now includes. Only adds: permissions admins
 * removed from a role stay removed, and custom roles are left alone.
 */
return new class extends Migration
{
    private const NEW = ['wallet.view', 'wallet.export', 'reports.view', 'reconciliation.view', 'audit.view'];

    public function up(): void
    {
        AccessControl::sync();

        foreach (AccessControl::starterRoles() as $name => ['permissions' => $permissions]) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
            $grant = array_values(array_intersect($permissions, self::NEW));
            if ($role instanceof Role && $grant !== []) {
                $role->givePermissionTo($grant);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::NEW)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
