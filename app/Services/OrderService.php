<?php

namespace App\Services;

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrderService
{
    public const TAX_RATE = 0.11;

    /**
     * Buat satu atau beberapa order sekaligus dalam satu transaksi.
     * Semua proyek disetujui dianggap dapat dibeli (tanpa pembatasan stok).
     *
     * @param  array<int, array{project_id: int|string, quantity: int|string}>  $items
     * @param  array{buyer_phone?: string|null, status?: string, payment_method?: string|null}  $options
     * @return Collection<int, Order>
     *
     * @throws InvalidArgumentException ketika jumlah pesanan tidak valid.
     */
    public function createOrders(
        User $user,
        EmissionCalculation $calculation,
        array $items,
        array $options = [],
    ): Collection {
        $status = $options['status'] ?? 'paid';
        $paymentMethod = $options['payment_method'] ?? 'simulasi';

        return DB::transaction(function () use ($user, $calculation, $items, $options, $status, $paymentMethod): Collection {
            $items = array_values($items);

            $requestedIds = array_values(array_unique(
                array_map(static fn (array $item): int => (int) $item['project_id'], $items)
            ));

            $projects = Project::query()
                ->approved()
                ->lockForUpdate()
                ->whereIn('id', $requestedIds)
                ->get()
                ->keyBy('id');

            // Tidak ada satu pun proyek yang disetujui -> proyek "tidak ditemukan"
            // (API memetakan ke 404, web menangkapnya menjadi 422).
            if ($projects->isEmpty()) {
                throw (new ModelNotFoundException)->setModel(Project::class, $requestedIds);
            }

            // Sebagian item merujuk proyek yang tidak tersedia/belum disetujui -> tolak seluruhnya.
            $hasUnavailable = collect($items)->contains(
                static fn (array $item): bool => ! $projects->has((int) $item['project_id'])
            );
            if ($hasUnavailable) {
                throw new InvalidArgumentException('Proyek tidak tersedia atau belum disetujui.');
            }

            $baseTime = time();
            $orderIds = [];

            foreach ($items as $index => $item) {
                $project = $projects[(int) $item['project_id']];
                $quantity = (int) $item['quantity'];

                if ($quantity < 1) {
                    throw new InvalidArgumentException(
                        "Jumlah pesanan minimal 1 ton untuk proyek \"{$project->name}\"."
                    );
                }

                $subtotal = $quantity * (float) $project->price_per_ton;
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
                    'status' => $status,
                    'status_updated_at' => $status === 'pending' ? null : now(),
                    'payment_method' => $paymentMethod,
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
