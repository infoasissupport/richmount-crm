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

        $engineer = Role::where('name', 'engineer')->where('guard_name', 'web')->first();
        if ($engineer && $engineer->hasPermissionTo($permission)) {
            $engineer->revokePermissionTo($permission);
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

        $engineer = Role::where('name', 'engineer')->where('guard_name', 'web')->first();
        if ($engineer && ! $engineer->hasPermissionTo($permission)) {
            $engineer->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
