<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderService
{
    public const TAX_RATE = 0.11;

    public function __construct(private readonly OrderStockService $stock) {}

    /**
     * Buat satu atau beberapa order sekaligus dalam satu transaksi.
     *
     * @param  array<int, array{project_id: int|string, quantity: int|string}>  $items
     * @param  array{buyer_phone?: string|null}  $options
     * @return Collection<int, Order>
     *
     * @throws InvalidArgumentException ketika stok proyek tidak mencukupi.
     */
    public function createOrders(
        User $user,
        EmissionCalculation $calculation,
        array $items,
        array $options = [],
    ): Collection {
        return DB::transaction(function () use ($user, $calculation, $items, $options): Collection {
            $baseTime = time();
            $orderIds = [];

            foreach (array_values($items) as $index => $item) {
                $project = Project::query()
                    ->approved()
                    ->lockForUpdate()
                    ->findOrFail($item['project_id']);

                $quantity = (int) $item['quantity'];

                if ($quantity < 1 || $quantity > (int) $project->stock_available) {
                    throw new InvalidArgumentException(
                        "Stok proyek \"{$project->name}\" tidak mencukupi."
                    );
                }

                $project->decrement('stock_available', $quantity);

                $subtotal = $quantity * $project->price_per_ton;
                $tax = round($subtotal * self::TAX_RATE);
                $total = $subtotal + $tax;

                $order = Order::create([
                    'user_id' => $user->id,
                    'emission_calculation_id' => $calculation->id,
                    'project_id' => $project->id,
                    'order_number' => 'ORDER-'.$baseTime.'-'.($index + 1).'-'.Str::upper(Str::random(4)),
                    'quantity' => $quantity,
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'total_price' => $total,
                    'buyer_name' => $user->name,
                    'buyer_email' => $user->email,
                    'buyer_phone' => $options['buyer_phone'] ?? $user->phone ?? '-',
                    'status' => 'paid',
                    'status_updated_at' => now(),
                    'payment_method' => 'simulasi',
                ]);

                $orderIds[] = $order->id;
            }

            return Order::query()
                ->with('project')
                ->whereIn('id', $orderIds)
                ->get();
        });
    }
}
