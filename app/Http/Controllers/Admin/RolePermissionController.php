<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateRolePermissionsRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Policies\RolePolicy;
use App\Services\AdminAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RolePermissionController extends Controller
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /**
     * Only administrator roles use panel permissions; buyers never reach the
     * admin panel, so they are not shown or editable here.
     */
    public function index(): View
    {
        $roles = Role::with('permissions')
            ->whereIn('slug', RolePolicy::EDITABLE_ROLES)
            ->orderBy('id')
            ->get();
        $superAdminRole = Role::where('slug', 'super_admin')->first();
        $permissions = Permission::orderBy('name')->get();

        return view('main_page.admin-panel.roles.index', compact('roles', 'superAdminRole', 'permissions'));
    }

    public function update(UpdateRolePermissionsRequest $request, Role $role): RedirectResponse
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
