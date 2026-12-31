<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Site in charge users do not work with leads or quotations: without these permissions both menus,
 * their pages and their dashboard cards are no longer available to them.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['leads.view', 'quotes.view', 'quotes.create', 'quotes.edit', 'quotes.submit'];

    public function up(): void
    {
        $this->updateRole(fn (Role $role, Permission $permission) => $role->revokePermissionTo($permission));
    }

    public function down(): void
    {
        $this->updateRole(fn (Role $role, Permission $permission) => $role->givePermissionTo($permission));
    }

    private function updateRole(callable $change): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::where('name', 'site_in_charge')->where('guard_name', 'web')->first();

        if ($role) {
            Permission::whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->get()
                ->each(fn (Permission $permission) => $change($role, $permission));
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
