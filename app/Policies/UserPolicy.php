<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function manageAdministrator(User $actor, User $target): Response|bool
    {
        if (! $actor->isSuperAdmin()) {
            return false;
        }

        if (! in_array($target->role, ['admin', 'auditor'], true)) {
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
