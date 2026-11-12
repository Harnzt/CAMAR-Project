<?php

namespace App\Policies;

use App\Models\User;

class ProjectPolicy
{
    public function manage(User $user): bool
    {
        return $user->isAdmin() || $user->isSuperAdmin();
    }

    public function verify(User $user): bool
    {
        return $user->hasPermission('projects.verify');
    }
}
