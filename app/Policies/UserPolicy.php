<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    /**
     * Super admin mengelola admin, admin mengelola auditor. Akun di luar
     * hierarki pelaku diperlakukan seolah tidak ada.
     */
    public function manageAdministrator(User $actor, User $target): Response|bool
    {
        $manageableRoles = $actor->manageableAdministratorRoles();

        if ($manageableRoles === []) {
            return false;
        }

        if (! in_array($target->role, $manageableRoles, true)) {
            return Response::denyAsNotFound();
        }

        return true;
    }

    public function viewBuyer(User $actor, User $target): Response|bool
    {
        if ($target->isAdministrator()) {
            return Response::denyAsNotFound();
        }

        return true;
    }

    public function updateBuyerStatus(User $actor, User $target): bool
    {
        return ! $target->isAdministrator();
    }
}
