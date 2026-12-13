<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Project engineers can only view leads: editing is left to estimation and super admins.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setEngineerCanEditLeads(false);
    }

    public function down(): void
    {
        $this->setEngineerCanEditLeads(true);
    }

    private function setEngineerCanEditLeads(bool $canEdit): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::where('name', 'leads.edit')->where('guard_name', 'web')->first();
        $engineer = Role::where('name', 'engineer')->where('guard_name', 'web')->first();

        if ($permission && $engineer) {
            if ($canEdit && ! $engineer->hasPermissionTo($permission)) {
                $engineer->givePermissionTo($permission);
            }

            if (! $canEdit && $engineer->hasPermissionTo($permission)) {
                $engineer->revokePermissionTo($permission);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
