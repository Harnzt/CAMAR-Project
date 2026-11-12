<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function viewCertificate(User $user, Order $order): Response|bool
    {
        if ($order->user_id !== $user->id) {
            return false;
        }

        if ($order->status !== 'completed' || blank($order->certificate_number)) {
            return Response::denyAsNotFound();
        }

        return true;
    }

    public function updateStatus(User $user, Order $order): bool
    {
        return $user->hasPermission('transactions.manage')
            || $user->hasPermission('certificates.issue');
    }
}
