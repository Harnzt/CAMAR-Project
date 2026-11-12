<?php

namespace App\Http\Controllers\Api;

use App\Events\DashboardUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChargeOrderRequest;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\OrderStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderController extends Controller
{
    private const SUCCESSFUL_STATUSES = ['paid', 'verified', 'completed'];

    public function __construct(
        private readonly OrderStockService $stock,
        private readonly OrderService $orders,
    ) {}

    /**
     * Membuat order dan langsung menandainya paid.
     *
     * Mode prototipe: pembayaran disimulasikan dan stok langsung dikurangi,
     * sama seperti alur checkout web.
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $user = $request->user();

        $calculation = $user->emissionCalculations()
            ->latest('created_at')
            ->latest('id')
            ->first();

        $validated = $request->validated();

        try {
            $orders = $this->orders->createOrders(
                $user,
                $calculation,
                $validated['items'],
                ['buyer_phone' => $validated['buyer_phone'] ?? null],
            );
        } catch (InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }

        DashboardUpdated::dispatch([
            'type' => 'new_order',
            'message' => 'Pesanan baru dibuat oleh: '.$user->name,
            'amount' => (float) $orders->sum('total_price'),
        ]);

        return response()->json([
            'message' => 'Pesanan berhasil dibuat.',
            'orders' => $orders->map(fn (Order $order) => $this->orderData($order))->values(),
            'order_ids' => $orders->pluck('id')->values(),
            'total_price' => (float) $orders->sum('total_price'),
        ], 201);
    }

    /**
     * Menyelesaikan pembayaran order pending dengan simulasi.
     *
     * Order yang sudah paid/verified/completed ditolak dengan 409 agar
     * stok tidak pernah berkurang dua kali.
     */
    public function charge(ChargeOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $orders = Order::query()
            ->with('project')
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $validated['order_ids'])
            ->get();

        if ($orders->isEmpty()) {
            return response()->json([
                'message' => 'Pesanan tidak ditemukan.',
            ], 404);
        }

        if ($orders->contains(fn (Order $order) => in_array($order->status, self::SUCCESSFUL_STATUSES, true))) {
            return response()->json([
                'message' => 'Pesanan sudah dibayar. Pembayaran ulang tidak diizinkan.',
            ], 409);
        }

        $notPayable = $orders->first(fn (Order $order) => $order->status !== 'pending');

        if ($notPayable) {
            return response()->json([
                'message' => "Pesanan dengan status \"{$notPayable->status}\" tidak dapat dibayar.",
            ], 422);
        }

        DB::transaction(function () use ($orders) {
            foreach ($orders as $order) {
                if (! $this->stock->decrement($order)) {
                    $projectName = $order->project?->name ?? 'Proyek';

                    abort(422, "Stok proyek \"{$projectName}\" tidak mencukupi.");
                }

                $order->update([
                    'status' => 'paid',
                    'status_updated_at' => now(),
                    'payment_method' => 'simulasi',
                ]);
            }
        });

        $orders->load('project');
        $grossAmount = (int) $orders->sum('total_price');

        return response()->json([
            'message' => 'Pembayaran berhasil disimulasikan.',
            'payment_info' => [
                'status_code' => '200',
                'order_id' => $orders->first()->order_number,
                'gross_amount' => $grossAmount,
                'payment_type' => 'simulasi',
            ],
            'orders' => $orders->map(fn (Order $order) => $this->orderData($order))->values(),
        ]);
    }

    public function buyerTransactions(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->with('project')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'transactions' => $orders->map(fn (Order $order) => $this->orderData($order))->values(),
        ]);
    }

    private function orderData(Order $order): array
    {
        return [
            'id' => (string) $order->id,
            'code' => $order->order_number,
            'project_id' => (string) $order->project_id,
            'project_name' => $order->project?->name ?? 'Proyek',
            'category' => $order->project?->category ?? '-',
            'quantity_ton' => (float) $order->quantity,
            'subtotal' => (float) $order->subtotal,
            'tax' => (float) $order->tax,
            'total_price' => (float) $order->total_price,
            'payment_method' => $order->payment_method,
            'status' => $order->status,
            'created_at' => $order->created_at?->toISOString(),
        ];
    }
}
