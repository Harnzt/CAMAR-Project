<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\ConfirmOrderRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\MidtransStatusService;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class OrderController extends Controller
{
    private const SUCCESSFUL_STATUSES = ['paid', 'verified', 'completed'];

    public function __construct(
        private readonly OrderService $orders,
    ) {}

    /* ═══════════════════════════════════════════════════════════
     |  STORE — Membuat order (pending) lalu ke halaman pembayaran
     |  Midtrans Snap; fallback konfirmasi manual bila token gagal.
     ═══════════════════════════════════════════════════════════ */
    public function store(StoreOrderRequest $request)
    {
        /** @var User $user */
        $user = Auth::user();
        $calculation = $user->emissionCalculations()
            ->latest('created_at')
            ->latest('id')
            ->first();

        $checkoutFromCart = $request->has('items') && is_array($request->input('items'));

        if ($checkoutFromCart) {
            $items = $request->validated('items');
        } else {
            $validated = $request->validated();

            $items = [[
                'project_id' => $validated['proj_id'],
                'quantity' => $validated['qty_val'],
            ]];
        }

        try {
            $orders = $this->orders->createOrders($user, $calculation, $items, [
                'status' => 'pending',
                'payment_method' => 'midtrans',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Proyek tidak tersedia atau belum disetujui.',
            ], 422);
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        } catch (\Throwable $exception) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan transaksi: '.$exception->getMessage(),
            ], 500);
        }

        if ($checkoutFromCart) {
            $cart = session()->get('cart', []);

            foreach ($items as $item) {
                unset($cart[$item['project_id']]);
            }

            session()->put('cart', $cart);
        }

        // Simpan id pesanan agar halaman konfirmasi (Midtrans Snap) tahu
        // pesanan mana yang sedang dibayar. Token Snap lama (jika ada)
        // dihapus karena checkout ini merupakan transaksi baru.
        session()->forget('midtrans_snap_token');
        session()->put('pending_transaction_ids', $orders->pluck('id')->all());

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibuat. Silakan lanjutkan pembayaran.',
            'redirect_url' => route('orders.checkout.confirm'),
        ]);
    }

    /* ═══════════════════════════════════════════════════════════
     |  CHECKOUT CONFIRM PAGE — Halaman Ringkasan & Pemicu Snap Token
     ═══════════════════════════════════════════════════════════ */
    public function checkoutConfirm()
    {
        $ids = session()->get('pending_transaction_ids', []);

        if (empty($ids)) {
            return redirect()->route('cart.index')->with('error', 'Sesi checkout tidak valid. Silakan ulangi.');
        }

        $orders = Order::with('project')
            ->whereIn('id', $ids)
            ->where('user_id', Auth::id())
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Transaksi tidak ditemukan.');
        }

        if ($orders->every(fn (Order $order) => in_array($order->status, self::SUCCESSFUL_STATUSES, true))) {
            return redirect()->route('orders.success.multi', ['ids' => $orders->pluck('id')->implode(',')]);
        }

        $grandTotal = $orders->sum('total_price');
        $itemDetails = [];

        foreach ($orders as $order) {
            $itemDetails[] = [
                'id' => 'project-'.$order->id,
                'price' => (int) $order->project->price_per_ton,
                'quantity' => $order->quantity,
                'name' => substr($order->project->name, 0, 45),
            ];
            $itemDetails[] = [
                'id' => 'tax-'.$order->id,
                'price' => (int) $order->tax,
                'quantity' => 1,
                'name' => 'PPN 11% - '.substr($order->project->name, 0, 30),
            ];
        }

        // Token Snap di-cache di session agar refresh halaman tidak memicu
        // error "order_id sudah ada" dari API Midtrans.
        $snapToken = session('midtrans_snap_token');

        if (! is_string($snapToken) || $snapToken === '') {
            $snapToken = null;

            try {
                /** @var User $user */
                $user = Auth::user();
                // Gunakan order_number dari item pertama sebagai referensi pengenal utama di dashboard Midtrans
                $midtransOrderId = $orders->first()->order_number;
                $snapToken = $this->getMidtransSnapToken($midtransOrderId, (int) $grandTotal, $itemDetails, $user);

                if (is_string($snapToken) && $snapToken !== '') {
                    session()->put('midtrans_snap_token', $snapToken);
                }
            } catch (\Exception $e) {
                \Log::error('Midtrans snap token error: '.$e->getMessage());
                $snapToken = null;
            }
        }

        // Mapping ke array agar blade view yang lama tidak crash
        $transactions = $orders->map(function ($ord) {
            return [
                'id' => $ord->id,
                'name' => $ord->project->name ?? 'Proyek',
                'category' => $ord->project->category ?? '-',
                'quantity' => $ord->quantity,
                'price_per_ton' => $ord->project->price_per_ton ?? $ord->total_price,
                'subtotal' => $ord->subtotal,
                'tax' => $ord->tax,
                'total' => $ord->total_price,
            ];
        })->toArray();

        return view('main_page.projects.order', compact('transactions', 'snapToken'));
    }

    /* ─────────────────────────────────────────────────────────
     |  Helper Rest API: Request Snap Token ke Midtrans Endpoint
     |───────────────────────────────────────────────────────── */
    private function getMidtransSnapToken(string $orderId, int $grossAmount, array $itemDetails, $user): string
    {
        $serverKey = config('midtrans.server_key');
        $isProduction = config('midtrans.is_production', false);

        $snapUrl = $isProduction
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $grossAmount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
            ],
            'callbacks' => [
                'finish' => route('orders.midtrans.finish'),
                'error' => route('orders.midtrans.error'),
                'pending' => route('orders.midtrans.pending'),
            ],
        ];

        $response = \Http::withBasicAuth($serverKey, '')
            ->post($snapUrl, $payload);

        if (! $response->successful()) {
            throw new \Exception('Midtrans Rest API Error: '.$response->body());
        }

        return $response->json('token');
    }

    /* ═══════════════════════════════════════════════════════════
     |  CONFIRM — Form Fallback Manual jika Webhook/Snap bermasalah
     ═══════════════════════════════════════════════════════════ */
    public function confirm(ConfirmOrderRequest $request)
    {
        if (! $request->has('transaction_ids') || empty($request->transaction_ids)) {
            return redirect()->route('orders.index')->with('error', 'Aksi pemesanan tidak valid.');
        }

        $ids = array_values(array_unique(array_map('intval', $request->transaction_ids)));

        DB::transaction(function () use ($ids, $request): void {
            Order::whereIn('id', $ids)
                ->where('user_id', Auth::id())
                ->where('status', 'pending')
                ->update([
                    'payment_method' => $request->payment_method,
                    'status' => 'pending',
                ]);
        });

        session()->forget(['pending_transaction_ids', 'midtrans_snap_token']);

        $order = Order::query()
            ->whereIn('id', $ids)
            ->where('user_id', Auth::id())
            ->first();

        if (! $order) {
            return redirect()->route('orders.index')->with('error', 'Pesanan tidak ditemukan.');
        }

        return redirect()->route('orders.show', $order)
            ->with('info', 'Pesanan tercatat dan menunggu pembayaran.');
    }

    /* ═══════════════════════════════════════════════════════════
     |  MIDTRANS WEBHOOK — Mengubah status pesanan otomatis
     ═══════════════════════════════════════════════════════════ */
    public function midtransNotification(Request $request, CertificateService $certificates)
    {
        $payload = $request->all();
        $orderIdWebhook = $payload['order_id'] ?? null;
        $statusCode = $payload['status_code'] ?? null;
        $grossAmount = $payload['gross_amount'] ?? null;
        $signatureKey = $payload['signature_key'] ?? null;
        $transactionStatus = $payload['transaction_status'] ?? null;

        if (! $orderIdWebhook || ! $statusCode || ! $grossAmount || ! $signatureKey || ! $transactionStatus) {
            return response()->json(['message' => 'Missing required fields'], 400);
        }

        $serverKey = (string) config('midtrans.server_key');
        $expectedSignature = hash('sha512', $orderIdWebhook.$statusCode.$grossAmount.$serverKey);

        if (! hash_equals($expectedSignature, (string) $signatureKey)) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $targetStatus = match (true) {
            $transactionStatus === 'settlement' => 'paid',
            $transactionStatus === 'capture' => ($payload['fraud_status'] ?? 'accept') === 'accept' ? 'paid' : null,
            in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true) => 'failed',
            in_array($transactionStatus, ['refund', 'partial_refund'], true) => 'refunded',
            default => null,
        };

        if ($targetStatus === null) {
            return response()->json(['message' => 'OK']);
        }

        $mainOrder = Order::query()->where('order_number', $orderIdWebhook)->first();

        if (! $mainOrder) {
            return response()->json(['message' => 'OK']);
        }

        // Batasi ke order milik user yang sama agar timestamp yang sama tidak
        // mengubah pesanan pembeli lain.
        $ordersQuery = Order::query()->where('user_id', $mainOrder->user_id);

        if (str_contains($orderIdWebhook, 'ORDER-')) {
            $parts = explode('-', $orderIdWebhook);
            $baseTimestamp = $parts[1] ?? null;

            if ($baseTimestamp !== null) {
                $ordersQuery->where('order_number', 'LIKE', "ORDER-{$baseTimestamp}-%");
            } else {
                $ordersQuery->whereKey($mainOrder->id);
            }
        } else {
            $ordersQuery->whereKey($mainOrder->id);
        }

        foreach ($ordersQuery->get() as $order) {
            $this->applyMidtransStatus($order, $targetStatus, $payload['payment_type'] ?? null, $certificates);
        }

        return response()->json(['message' => 'OK']);
    }

    private function applyMidtransStatus(Order $order, string $targetStatus, ?string $paymentMethod, CertificateService $certificates): void
    {
        DB::transaction(function () use ($order, $targetStatus, $paymentMethod, $certificates): void {
            /** @var Order|null $lockedOrder */
            $lockedOrder = Order::query()->lockForUpdate()->find($order->id);

            if (! $lockedOrder) {
                return;
            }

            if ($targetStatus === 'paid') {
                if ($lockedOrder->status === 'pending') {
                    $lockedOrder->update([
                        'status' => 'paid',
                        'status_updated_at' => now(),
                        'payment_method' => $paymentMethod ?: $lockedOrder->payment_method,
                    ]);
                }

                // midtransFinish bisa menandai order 'paid' lebih dulu; webhook tetap menerbitkan sertifikatnya.
                if ($lockedOrder->status === 'paid') {
                    $this->issueCertificate($lockedOrder, $certificates);
                }

                return;
            }

            if ($targetStatus === 'failed') {
                if ($lockedOrder->status !== 'pending') {
                    return;
                }

                $lockedOrder->update([
                    'status' => 'failed',
                    'status_updated_at' => now(),
                ]);

                return;
            }

            if ($targetStatus === 'refunded'
                && in_array($lockedOrder->status, self::SUCCESSFUL_STATUSES, true)) {
                $lockedOrder->update([
                    'status' => 'refunded',
                    'status_updated_at' => now(),
                ]);
            }
        });
    }

    /**
     * Redirect finish dari browser belum membuktikan pembayaran. Status dicek
     * langsung ke Midtrans; bila sudah lunas, order diproses lewat jalur yang
     * sama dengan webhook sehingga sertifikat terbit tanpa menunggu webhook.
     * Snap memakai order_number order pertama sebagai order_id Midtrans.
     *
     * @param  Collection<int, Order>  $orders
     */
    private function confirmPaymentWithMidtrans(Collection $orders, MidtransStatusService $midtransStatus, CertificateService $certificates): void
    {
        $awaitingCertificate = $orders->filter(
            fn (Order $order) => in_array($order->status, ['pending', 'paid'], true) && blank($order->certificate_number)
        );

        if ($awaitingCertificate->isEmpty()) {
            return;
        }

        $status = $midtransStatus->transactionStatus($orders->first()->order_number);

        if (! $midtransStatus->isPaid($status)) {
            return;
        }

        foreach ($awaitingCertificate as $order) {
            $this->applyMidtransStatus($order, 'paid', $status['payment_type'] ?? null, $certificates);
        }
    }

    private function issueCertificate(Order $order, CertificateService $certificates): void
    {
        $order->load('project');

        if ($certificates->canIssueFor($order)) {
            $certificates->issueFor($order);

            return;
        }

        Log::warning('Sertifikat tidak diterbitkan otomatis karena proyek belum approved.', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'project_id' => $order->project_id,
            'verification_status' => $order->project?->verification_status,
        ]);
    }

    /* ═══════════════════════════════════════════════════════════
     |  REDIRECT CALLBACKS FROM POPUP MIDTRANS
     ═══════════════════════════════════════════════════════════ */
    public function midtransFinish(Request $request, MidtransStatusService $midtransStatus, CertificateService $certificates)
    {
        $ids = session()->get('pending_transaction_ids', []);

        if (empty($ids)) {
            return redirect()->route('orders.index');
        }

        $paidIds = [];

        DB::beginTransaction();
        try {
            $orders = Order::query()
                ->whereIn('id', $ids)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->get();

            foreach ($orders as $order) {
                if (in_array($order->status, self::SUCCESSFUL_STATUSES, true)) {
                    $paidIds[] = $order->id;

                    continue;
                }

                if ($order->status !== 'pending') {
                    continue;
                }

                $order->update([
                    'status' => 'paid',
                    'status_updated_at' => now(),
                ]);
                $paidIds[] = $order->id;
            }

            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            \Log::error('Midtrans finish error: '.$exception->getMessage());

            return redirect()->route('orders.index')->with('error', 'Gagal menyelesaikan pembayaran.');
        }

        $this->confirmPaymentWithMidtrans($orders, $midtransStatus, $certificates);

        session()->forget(['pending_transaction_ids', 'midtrans_snap_token']);

        if ($paidIds !== []) {
            return redirect()->route('orders.success.multi', ['ids' => implode(',', $paidIds)])
                ->with('success', 'Pembayaran sukses, terima kasih!');
        }

        return redirect()->route('orders.index')
            ->with('error', 'Tidak ada pesanan yang dapat diselesaikan.');
    }

    public function midtransError(Request $request)
    {
        // Order masih pending — beri kesempatan user mencoba lagi dari halaman
        // konfirmasi (token Snap lama masih bisa dipakai selama transaksi
        // di Midtrans belum expire/cancel).
        if (session()->has('pending_transaction_ids')) {
            return redirect()->route('orders.checkout.confirm')
                ->with('error', 'Pembayaran dibatalkan atau gagal. Silakan coba lagi.');
        }

        return redirect()->route('orders.index')->with('error', 'Pembayaran dibatalkan atau gagal.');
    }

    public function midtransPending(Request $request)
    {
        $ids = session()->get('pending_transaction_ids', []);

        $order = Order::query()
            ->whereIn('id', $ids)
            ->where('user_id', Auth::id())
            ->first();

        if ($order) {
            return redirect()->route('orders.show', $order)
                ->with('info', 'Pembayaran Anda sedang menunggu penyelesaian.');
        }

        return redirect()->route('orders.index')
            ->with('info', 'Pembayaran Anda sedang menunggu penyelesaian.');
    }

    /* ═══════════════════════════════════════════════════════════
     |  SUCCESS INTERFACES
     ═══════════════════════════════════════════════════════════ */
    public function success($id)
    {
        $order = Order::with('project')->findOrFail($id);

        $this->authorize('view', $order);

        if (! in_array($order->status, self::SUCCESSFUL_STATUSES, true)) {
            return redirect()->route('orders.show', $order)
                ->with('info', 'Pembayaran belum selesai.');
        }

        $transactions = collect([$order]);

        return view('main_page.projects.success', compact('transactions'));
    }

    public function successMulti(Request $request)
    {
        $ids = array_values(array_filter(
            explode(',', (string) $request->query('ids', '')),
            fn (string $id) => $id !== ''
        ));

        $transactions = Order::with('project')
            ->whereIn('id', $ids)
            ->where('user_id', Auth::id())
            ->whereIn('status', self::SUCCESSFUL_STATUSES)
            ->get();

        if ($transactions->isEmpty()) {
            return redirect()->route('orders.index');
        }

        return view('main_page.projects.success', compact('transactions'));
    }

    /* ═══════════════════════════════════════════════════════════
     |  RIWAYAT BELANJA
     ═══════════════════════════════════════════════════════════ */
    public function show($id)
    {
        $order = Order::with(['project', 'certificateIssuer'])->findOrFail($id);

        $this->authorize('view', $order);

        return view('main_page.orders.show', compact('order'));
    }

    public function index()
    {
        $orders = Order::with('project')
            ->where('user_id', Auth::id())
            ->latest()
            ->paginate(10);

        return view('main_page.orders.index', compact('orders'));
    }
}
