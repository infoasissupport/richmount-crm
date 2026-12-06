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

        $permission = Permission::where('name', 'payments.create')->where('guard_name', 'web')->first();
        if (! $permission) {
            return;
        }

        $engineer = Role::where('name', 'engineer')->where('guard_name', 'web')->first();
        if ($engineer && $engineer->hasPermissionTo($permission)) {
            $engineer->revokePermissionTo($permission);
        }

        $accountant = Role::where('name', 'accountant')->where('guard_name', 'web')->first();
        if ($accountant && ! $accountant->hasPermissionTo($permission)) {
            $accountant->givePermissionTo($permission);
        }

        $superAdmin = Role::where('name', 'super_admin')->where('guard_name', 'web')->first();
        if ($superAdmin && ! $superAdmin->hasPermissionTo($permission)) {
            $superAdmin->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::where('name', 'payments.create')->where('guard_name', 'web')->first();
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
