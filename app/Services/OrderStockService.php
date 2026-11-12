<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Project;

class OrderStockService
{
    /**
     * Kurangi stok proyek untuk order yang baru berubah menjadi paid.
     *
     * Pemanggil wajib berada di dalam transaksi database.
     */
    public function decrement(Order $order): bool
    {
        $project = Project::query()
            ->whereKey($order->project_id)
            ->lockForUpdate()
            ->first();

        if (! $project) {
            return false;
        }

        $quantity = (int) $order->quantity;

        if ($quantity < 1 || $project->stock_available < $quantity) {
            return false;
        }

        $project->decrement('stock_available', $quantity);

        return true;
    }

    /**
     * Kembalikan stok proyek saat order dibatalkan atau dikembalikan.
     *
     * Pemanggil wajib berada di dalam transaksi database.
     */
    public function restore(Order $order): void
    {
        $project = Project::query()
            ->whereKey($order->project_id)
            ->lockForUpdate()
            ->first();

        if (! $project) {
            return;
        }

        $project->increment('stock_available', max(0, (int) $order->quantity));
    }
}
