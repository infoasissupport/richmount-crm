<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UpdateRolePermissionRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;

class RolePermissionController extends Controller
{
    /**
     * Grant or revoke one permission for one role (a tick in the Roles & Permissions matrix).
     */
    public function __invoke(UpdateRolePermissionRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $role = Role::findByName($validated['role'], 'web');
        $permission = $validated['permission'];
        $granted = (bool) $validated['granted'];
        $hadPermission = $role->hasPermissionTo($permission);

        if ($granted !== $hadPermission) {
            $granted ? $role->givePermissionTo($permission) : $role->revokePermissionTo($permission);
            User::clearRoleLabelCache();

            AuditService::log(
                $granted ? 'permission_granted' : 'permission_revoked',
                $role,
                ($granted ? 'Granted ' : 'Revoked ')."{$permission} ".($granted ? 'to' : 'from').' role '.User::labelForRole($role),
                ['permission' => $permission, 'granted' => $hadPermission],
                ['permission' => $permission, 'granted' => $granted],
            );
        }

        $roleLabel = User::labelForRole($role);

        return response()->json([
            'success' => true,
            'role' => $role->name,
            'permission' => $permission,
            'granted' => $granted,
            'message' => ($granted ? 'Granted ' : 'Removed ')."{$permission} ".($granted ? 'for' : 'from')." {$roleLabel}.",
        ]);
    }
}
