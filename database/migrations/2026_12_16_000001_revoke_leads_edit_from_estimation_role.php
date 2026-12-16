<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::where('name', 'leads.edit')->where('guard_name', 'web')->first();
        if (! $permission) {
            return;
        }

        $estimation = Role::where('name', 'estimation')->where('guard_name', 'web')->first();
        if ($estimation && $estimation->hasPermissionTo($permission)) {
            $estimation->revokePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::where('name', 'leads.edit')->where('guard_name', 'web')->first();
        if (! $permission) {
            return;
        }

        $estimation = Role::where('name', 'estimation')->where('guard_name', 'web')->first();
        if ($estimation && ! $estimation->hasPermissionTo($permission)) {
            $estimation->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
