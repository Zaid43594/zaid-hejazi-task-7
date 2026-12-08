<?php

namespace App\Http\Controllers\Api\RBAC;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $roles = Role::with('permissions:id,name')
            ->where('guard_name', 'api')
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->search . '%');
            })->get();

        return ApiResponse::success($roles);
    }

    public function show(Role $role)
    {
        return ApiResponse::success($role->load('permissions:id,name'));
    }

    public function permissions(Request $request)
    {
        $permissions = Permission::query()
            ->where('guard_name', 'api')
            ->when($request->filled('search'), function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->search . '%');
            })->get(['id', 'name']);

        return ApiResponse::success($permissions);
    }

    public function rolePermission(Role $role)
    {
        return ApiResponse::success([
            'role'        => $role->only('id', 'name'),
            'permissions' => $role->permissions()->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:255|unique:roles,name',
            'permissions'   => 'required|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $role = Role::create([
            'name'       => $validated['name'],
            'guard_name' => 'api',
        ]);

        $role->syncPermissions($validated['permissions']);

        return ApiResponse::success($role->load('permissions:id,name'), 'Role created successfully', 201);
    }

    public function update(Request $request, Role $role)
    {
        $this->ensureNotSuperAdmin($role, 'Cannot update the super-admin role');

        $validated = $request->validate([
            'name'          => 'required|string|max:255|unique:roles,name,' . $role->id,
            'permissions'   => 'required|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $role->update(['name' => $validated['name']]);
        $role->syncPermissions($validated['permissions']);

        return ApiResponse::success($role->load('permissions:id,name'), 'Role updated successfully');
    }

    public function addPermission(Request $request, Role $role)
    {
        $validated = $request->validate([
            'permissions'   => 'required|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $role->givePermissionTo($validated['permissions']);

        return ApiResponse::success($role->load('permissions:id,name'), 'Permissions added successfully');
    }

    public function removePermission(Request $request, Role $role)
    {
        $this->ensureNotSuperAdmin($role, 'Cannot remove permissions from the super-admin role');

        $validated = $request->validate([
            'permissions'   => 'required|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $role->revokePermissionTo($validated['permissions']);

        return ApiResponse::success($role->load('permissions:id,name'), 'Permissions removed successfully');
    }

    public function destroy(Role $role)
    {
        $this->ensureNotSuperAdmin($role, 'Cannot delete the super-admin role');

        if ($role->users()->exists()) {
            throw new BusinessRuleException('Cannot delete a role that is assigned to users', 409);
        }

        $role->delete();

        return ApiResponse::success(null, 'Role deleted successfully');
    }

    public function assignRoleToUser(Request $request, Role $role)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::findOrFail($validated['user_id']);

        if ($user->isMainAdmin()) {
            throw new BusinessRuleException('The main admin account cannot be modified', 403);
        }

        // One role per user: replaces any previous role
        $user->syncRoles([$role]);

        return ApiResponse::success([
            'user_id' => $user->id,
            'roles'   => $user->getRoleNames(),
        ], 'Role assigned successfully');
    }

    private function ensureNotSuperAdmin(Role $role, string $message): void
    {
        if ($role->name === RoleName::SuperAdmin->value) {
            throw new BusinessRuleException($message, 403);
        }
    }
}
