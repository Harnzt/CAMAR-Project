<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function update(User $user, Role $role): bool
    {
        return $user->isSuperAdmin() && $role->slug !== 'super_admin';
    }
}
