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

        $estimationPermissions = ['expenses.view', 'expenses.create', 'transfers.view', 'transfers.create'];
        $accountantPermissions = ['expenses.create'];

        foreach (array_unique(array_merge($estimationPermissions, $accountantPermissions)) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        if ($estimation = Role::where('name', 'estimation')->where('guard_name', 'web')->first()) {
            $estimation->givePermissionTo($estimationPermissions);
        }

        if ($accountant = Role::where('name', 'accountant')->where('guard_name', 'web')->first()) {
            $accountant->givePermissionTo($accountantPermissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        if ($estimation = Role::where('name', 'estimation')->where('guard_name', 'web')->first()) {
            $estimation->revokePermissionTo(['expenses.view', 'expenses.create', 'transfers.view', 'transfers.create']);
        }

        if ($accountant = Role::where('name', 'accountant')->where('guard_name', 'web')->first()) {
            $accountant->revokePermissionTo(['expenses.create']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
