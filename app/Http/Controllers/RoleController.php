<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\StoreRoleRequest;
use App\Http\Requests\User\UpdateRoleRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    /**
     * Create a new custom user type (role) and optionally assign its initial permissions.
     */
    public function store(StoreRoleRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $displayName = trim($validated['display_name']);
        $slug = Str::slug($displayName, '_');

        $role = Role::create([
            'name' => $slug,
            'display_name' => $displayName,
            'guard_name' => 'web',
        ]);

        $permissions = $validated['permissions'] ?? null;
        if ($permissions === null && ! empty($validated['copy_from'])) {
            $sourceRole = Role::findByName($validated['copy_from'], 'web');
            $permissions = $sourceRole->permissions->pluck('name')->all();
        }

        if (is_array($permissions) && count($permissions) > 0) {
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        User::clearRoleLabelCache();

        AuditService::log(
            'created',
            $role,
            "Created user type {$displayName} ({$role->name})",
            null,
            [
                'name' => $role->name,
                'display_name' => $displayName,
                'permissions' => $role->permissions()->pluck('name')->all(),
            ]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "User type {$displayName} created.",
                'role' => $role->load('permissions'),
            ], 201);
        }

        return redirect(route('users.index').'#matrix')
            ->with('toast_success', "User type {$displayName} created.");
    }

    /**
     * Rename a custom user type and/or sync its permissions.
     */
    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse|JsonResponse
    {
        if ($role->name === 'super_admin') {
            abort(403, 'Super Admin role cannot be modified.');
        }

        $validated = $request->validated();
        $oldDisplayName = User::labelForRole($role);
        $oldPermissions = $role->permissions()->pluck('name')->all();

        if (! in_array($role->name, User::SYSTEM_ROLES, true) && filled($validated['display_name'] ?? null)) {
            $role->display_name = trim($validated['display_name']);
            $role->save();
        }

        if (array_key_exists('permissions', $validated)) {
            $role->syncPermissions($validated['permissions'] ?? []);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        User::clearRoleLabelCache();

        $newDisplayName = User::labelForRole($role->fresh());
        $newPermissions = $role->permissions()->pluck('name')->all();

        AuditService::log(
            'updated',
            $role,
            "Updated user type {$newDisplayName}",
            ['display_name' => $oldDisplayName, 'permissions' => $oldPermissions],
            ['display_name' => $newDisplayName, 'permissions' => $newPermissions]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "User type {$newDisplayName} updated.",
                'role' => $role->fresh('permissions'),
            ]);
        }

        return redirect(route('users.index').'#matrix')
            ->with('toast_success', "User type {$newDisplayName} updated.");
    }

    /**
     * Delete an unused custom user type.
     */
    public function destroy(Request $request, Role $role): RedirectResponse|JsonResponse
    {
        if (! $request->user()?->can('roles.edit')) {
            abort(403);
        }

        if (in_array($role->name, User::SYSTEM_ROLES, true)) {
            $msg = 'Built-in system user types cannot be deleted.';

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect(route('users.index').'#matrix')->with('toast_error', $msg);
        }

        $assignedUsers = User::where('role_name', $role->name)->count();
        $label = User::labelForRole($role);

        if ($assignedUsers > 0) {
            $msg = "Cannot delete {$label} because {$assignedUsers} ".($assignedUsers === 1 ? 'user is' : 'users are').' still assigned to it.';

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : redirect(route('users.index').'#matrix')->with('toast_error', $msg);
        }

        $old = ['name' => $role->name, 'display_name' => $label];
        $role->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        User::clearRoleLabelCache();

        AuditService::log('deleted', $role, "Deleted user type {$label}", $old, null);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "User type {$label} deleted.",
            ]);
        }

        return redirect(route('users.index').'#matrix')
            ->with('toast_info', "User type {$label} deleted.");
    }
}
