<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRolePermissionsRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AdminAuditService;

class RolePermissionController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    public function index()
    {
        $roles = Role::with('permissions')->orderBy('id')->get();
        $permissions = Permission::orderBy('name')->get();

        return view('main_page.admin-panel.roles.index', compact('roles', 'permissions'));
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role)
    {
        $validated = $request->validated();

        $old = $role->permissions()->pluck('slug')->all();
        $role->permissions()->sync($validated['permissions'] ?? []);
        $new = $role->permissions()->pluck('slug')->all();

        $this->audit->log(
            'role.permissions.updated',
            "Permission role {$role->name} diperbarui.",
            $role,
            ['permissions' => $old],
            ['permissions' => $new]
        );

        return back()->with('success', 'Permission role berhasil diperbarui.');
    }
}
