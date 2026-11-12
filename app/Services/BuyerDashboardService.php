<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\User;

class BuyerDashboardService
{
    public const SUCCESSFUL_STATUSES = ['paid', 'verified', 'completed'];

    private const RUNNING_STATUSES = ['paid', 'verified'];

    private const CANCELLED_STATUSES = ['cancelled', 'refunded', 'failed'];

    private const KG_PER_TREE_PER_YEAR = 21.77;

    /**
     * Ringkasan emisi dan offset milik seorang buyer.
     *
     * @return array{
     *     emission: EmissionCalculation|null,
     *     total_offset_ton: float,
     *     total_offset_kg: float,
     *     offset_percentage: float,
     *     tree_equivalent: int,
     *     total_transactions: int,
     *     total_spent: float
     * }
     */
    public function summary(User $user): array
    {
        $emission = EmissionCalculation::query()
            ->where('user_id', $user->id)
            ->latest()
            ->first();

        $totalOffsetTon = (float) Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', self::SUCCESSFUL_STATUSES)
            ->sum('quantity');

        $totalOffsetKg = $totalOffsetTon * 1000;

        $offsetPercentage = $emission && $emission->total_kg > 0
            ? min(100, ($totalOffsetKg / $emission->total_kg) * 100)
            : 0.0;

        $treeEquivalent = $totalOffsetKg > 0
            ? (int) ceil($totalOffsetKg / self::KG_PER_TREE_PER_YEAR)
            : 0;

        return [
            'emission' => $emission,
            'total_offset_ton' => $totalOffsetTon,
            'total_offset_kg' => $totalOffsetKg,
            'offset_percentage' => $offsetPercentage,
            'tree_equivalent' => $treeEquivalent,
            'total_transactions' => Order::query()->where('user_id', $user->id)->count(),
            'total_spent' => (float) Order::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::SUCCESSFUL_STATUSES)
                ->sum('total_price'),
        ];
    }

    /**
     * Statistik transaksi untuk halaman riwayat buyer.
     *
     * @return array{
     *     total_transactions: int,
     *     total_offset_ton: float,
     *     total_spent: float,
     *     proj_running: int,
     *     proj_completed: int,
     *     proj_cancelled: int
     * }
     */
    public function transactionStats(User $user): array
    {
        return [
            'total_transactions' => Order::query()->where('user_id', $user->id)->count(),
            'total_offset_ton' => (float) Order::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::SUCCESSFUL_STATUSES)
                ->sum('quantity'),
            'total_spent' => (float) Order::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::SUCCESSFUL_STATUSES)
                ->sum('total_price'),
            'proj_running' => Order::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::RUNNING_STATUSES)
                ->count(),
            'proj_completed' => Order::query()
                ->where('user_id', $user->id)
                ->where('status', 'completed')
                ->count(),
            'proj_cancelled' => Order::query()
                ->where('user_id', $user->id)
                ->whereIn('status', self::CANCELLED_STATUSES)
                ->count(),
        ];
    }
}
