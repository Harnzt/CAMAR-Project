<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateTransactionStatusRequest;
use App\Models\Order;
use App\Services\AdminAuditService;
use App\Services\OrderStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionManagementController extends Controller
{
    private const TRANSITIONS = [
        'pending' => ['paid', 'cancelled'],
        'paid' => ['verified', 'cancelled', 'refunded'],
        'verified' => ['completed', 'cancelled', 'refunded'],
        'completed' => ['cancelled', 'refunded'],
        'cancelled' => [],
        'refunded' => [],
        'failed' => [],
    ];

    private const MANAGED_TRANSITIONS = ['paid', 'cancelled', 'refunded'];

    private const CERTIFICATE_TRANSITIONS = ['verified', 'completed'];

    private const REVERSAL_STATUSES = ['cancelled', 'refunded'];

    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly OrderStockService $stock,
    ) {}

    public function index(Request $request)
    {
        $query = Order::with(['user', 'project', 'statusUpdater', 'certificateIssuer']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn ($q) => $q
                ->where('order_number', 'like', "%{$search}%")
                ->orWhere('buyer_name', 'like', "%{$search}%")
                ->orWhereHas('project', fn ($project) => $project->where('name', 'like', "%{$search}%")));
        }

        $orders = $query->latest()->paginate(15)->withQueryString();
        $user = $request->user();

        $orders->getCollection()->transform(function (Order $order) use ($user) {
            $order->allowed_statuses = $this->allowedStatuses($order, $user);

            return $order;
        });

        return view('main_page.admin-panel.transactions.index', compact('orders'));
    }

    public function update(UpdateTransactionStatusRequest $request, Order $order)
    {
        $this->authorize('updateStatus', $order);

        $user = $request->user();
        $validated = $request->validated();

        $newStatus = $validated['status'];

        if ($newStatus === $order->status) {
            return back()->with('success', 'Tidak ada perubahan status.');
        }

        if (! in_array($newStatus, $this->allowedStatuses($order, $user), true)) {
            return back()->withErrors([
                'status' => 'Transisi status ini tidak diizinkan.',
            ]);
        }

        if (in_array($newStatus, self::REVERSAL_STATUSES, true)
            && blank($validated['admin_notes'])) {
            return back()->withErrors(['admin_notes' => 'Catatan wajib diisi untuk pembatalan atau pengembalian dana.']);
        }

        $old = $order->only([
            'status',
            'status_updated_by',
            'status_updated_at',
            'admin_notes',
            'certificate_number',
            'certificate_issued_at',
            'certificate_issued_by',
        ]);

        DB::transaction(function () use ($order, $newStatus, $validated, $user): void {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status !== $order->status) {
                throw ValidationException::withMessages([
                    'status' => 'Status transaksi sudah berubah. Muat ulang halaman.',
                ]);
            }

            if ($lockedOrder->status === 'pending' && $newStatus === 'paid') {
                if (! $this->stock->decrement($lockedOrder)) {
                    throw ValidationException::withMessages([
                        'status' => 'Stok proyek tidak mencukupi untuk menandai transaksi sebagai paid.',
                    ]);
                }
            }

            if (in_array($lockedOrder->status, ['paid', 'verified', 'completed'], true)
                && in_array($newStatus, self::REVERSAL_STATUSES, true)) {
                $this->stock->restore($lockedOrder);
            }

            $updates = [
                'status' => $newStatus,
                'status_updated_by' => $user->id,
                'status_updated_at' => now(),
                'admin_notes' => $validated['admin_notes'] ?? null,
            ];

            if ($newStatus === 'completed') {
                $updates['certificate_number'] = $lockedOrder->certificate_number ?: $this->generateCertificateNumber($lockedOrder);
                $updates['certificate_issued_at'] = $lockedOrder->certificate_issued_at ?: now();
                $updates['certificate_issued_by'] = $user->id;
            }

            $lockedOrder->update($updates);
        });

        $order->refresh();

        $this->audit->log(
            $newStatus === 'completed' ? 'certificate.issued' : 'order.status.updated',
            $newStatus === 'completed'
                ? "Sertifikat {$order->certificate_number} diterbitkan untuk transaksi {$order->order_number}."
                : "Status transaksi {$order->order_number} diubah menjadi {$newStatus}.",
            $order,
            $old,
            $order->only(array_keys($old))
        );

        return back()->with(
            'success',
            $newStatus === 'completed'
                ? 'Sertifikat berhasil diterbitkan untuk transaksi ini.'
                : 'Status transaksi berhasil diperbarui.'
        );
    }

    /**
     * @return list<string>
     */
    private function allowedStatuses(Order $order, $user): array
    {
        $allowed = [$order->status];
        $transitions = self::TRANSITIONS[$order->status] ?? [];

        $canManageTransactions = $user?->hasPermission('transactions.manage') ?? false;
        $canIssueCertificates = $user?->hasPermission('certificates.issue') ?? false;

        foreach ($transitions as $status) {
            if (in_array($status, self::MANAGED_TRANSITIONS, true) && $canManageTransactions) {
                $allowed[] = $status;
            }

            if (in_array($status, self::CERTIFICATE_TRANSITIONS, true) && $canIssueCertificates) {
                $allowed[] = $status;
            }
        }

        return array_values(array_unique($allowed));
    }

    private function generateCertificateNumber(Order $order): string
    {
        do {
            $number = 'CAMAR-CERT-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Order::where('certificate_number', $number)->whereKeyNot($order->id)->exists());

        return $number;
    }
}
