<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RolePolicy
{
    /**
     * Hanya permission admin dan auditor yang dapat diatur. Super admin
     * selalu memiliki akses penuh; role lain tidak memakai panel admin.
     */
    public const EDITABLE_ROLES = ['admin', 'auditor'];

    public function update(User $user, Role $role): Response|bool
    {
        if (! $user->isSuperAdmin()) {
            return false;
        }

        if ($role->slug === 'super_admin') {
            return Response::deny('Permission super admin tidak dapat dibatasi.');
        }

        if (! in_array($role->slug, self::EDITABLE_ROLES, true)) {
            return Response::denyAsNotFound();
        }

        return true;
    }
}
