<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\BuyerDashboardService;
use App\Services\CertificateDocumentService;
use App\Services\ProjectRecommendationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BuyerDashboardController extends Controller
{
    public function __construct(
        private readonly ProjectRecommendationService $recommendationService,
        private readonly BuyerDashboardService $dashboard,
        private readonly CertificateDocumentService $certificates,
    ) {}

    public function index()
    {
        $user = Auth::user();

        $summary = $this->dashboard->summary($user);

        $emission = $summary['emission'];
        $totalOffsetTon = $summary['total_offset_ton'];
        $totalOffsetKg = $summary['total_offset_kg'];
        $offsetPercentage = $summary['offset_percentage'];
        $treeEquivalent = $summary['tree_equivalent'];
        $totalTransactions = $summary['total_transactions'];
        $totalSpent = $summary['total_spent'];

        // ── Riwayat Transaksi / Order (5 terbaru) ─────────────────────
        // Variabel sengaja dialias tetap bernama $transactions agar file Blade lama kamu tidak perlu diubah
        $transactions = Order::where('user_id', $user->id)
            ->with('project')
            ->latest()
            ->take(5)
            ->get();

        $certificateOrders = Order::where('user_id', $user->id)
            ->where('status', 'completed')
            ->whereNotNull('certificate_number')
            ->with('project')
            ->latest('certificate_issued_at')
            ->take(5)
            ->get();

        // ── Rekomendasi Proyek ────────────────────────────────
        $recommendedProjects = $this->recommendationService
            ->recommend($user, $emission, 3);

        return view('main_page.dashboard-buyer.dashboard-buyer', compact(
            'emission',
            'totalOffsetKg',
            'totalOffsetTon',
            'offsetPercentage',
            'treeEquivalent',
            'totalTransactions',
            'totalSpent',
            'transactions',
            'certificateOrders',
            'recommendedProjects',
        ));
    }

    public function transactions(Request $request)
    {
        $user = Auth::user();

        $query = Order::where('user_id', $user->id)->with('project');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);

            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'LIKE', "%{$search}%")
                    ->orWhereHas('project', function ($projectQuery) use ($search) {
                        $projectQuery->where('name', 'LIKE', "%{$search}%");
                    });
            });
        }

        $orders = $query->latest()->paginate(10)->withQueryString();

        $orders->getCollection()->transform(function (Order $order): Order {
            if (! $order->project) {
                $order->project_status_label = 'Proyek Terhapus';
                $order->project_status_class = 'deleted';

                return $order;
            }

            [$label, $class] = match ($order->status) {
                'pending' => ['Menunggu Pembayaran', 'pending'],
                'paid' => ['Masih Berjalan', 'running'],
                'verified' => ['Diverifikasi', 'verified'],
                'completed' => ['Selesai', 'completed'],
                'cancelled' => ['Dibatalkan', 'cancelled'],
                'refunded' => ['Dikembalikan', 'refunded'],
                'failed' => ['Gagal', 'failed'],
                default => [ucfirst((string) $order->status), 'pending'],
            };

            $order->project_status_label = $label;
            $order->project_status_class = $class;

            return $order;
        });

        $stats = $this->dashboard->transactionStats($user);

        return view('main_page.dashboard-buyer.transactions', compact('orders', 'stats'));
    }

    public function certificate(Order $order): View
    {
        $this->authorize('viewCertificate', $order);

        return view('main_page.dashboard-buyer.certificate', $this->certificates->viewData($order));
    }

    public function downloadCertificate(Order $order): Response
    {
        $this->authorize('viewCertificate', $order);

        return Pdf::loadView('main_page.dashboard-buyer.certificate-pdf', $this->certificates->viewData($order))
            ->setPaper('a4', 'landscape')
            ->download($this->certificates->pdfFileName($order));
    }
}
