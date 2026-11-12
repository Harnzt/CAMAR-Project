@extends('main_page.layout.app')

@section('title', 'Riwayat Pesanan')
@section('description', 'Riwayat pesanan kredit karbon Anda')

@section('content')
<main style="padding: 110px 0 70px; min-height: 70vh; background: #f7faf8;">
    <div class="container" style="max-width: 1100px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:24px;">
            <div>
                <h1 style="font-family:var(--font-title); font-weight:800; color:var(--color-navy); margin:0 0 6px;">Riwayat Pesanan</h1>
                <p style="color:#64748b; margin:0;">Semua pesanan kredit karbon yang pernah Anda buat.</p>
            </div>
            <a href="{{ route('projects.index') }}" class="btn btn-primary">Belanja Lagi</a>
        </div>

        @if(session('info'))
            <div class="alert alert-info" style="border-radius:12px;">{{ session('info') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" style="border-radius:12px;">{{ session('error') }}</div>
        @endif

        <div style="background:#fff; border:1px solid #e2e8f0; border-radius:16px; overflow:hidden;">
            @if($orders->isEmpty())
                <div style="text-align:center; padding:70px 24px;">
                    <div style="font-size:3rem; margin-bottom:12px;">🧾</div>
                    <h3 style="margin:0 0 6px; color:#333;">Belum ada pesanan</h3>
                    <p style="color:#888; margin-bottom:20px;">Pesanan kredit karbon Anda akan muncul di sini.</p>
                    <a href="{{ route('projects.index') }}" class="btn btn-primary">Jelajahi Proyek</a>
                </div>
            @else
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; text-align:left;">
                        <thead>
                            <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0;">
                                <th style="padding:14px 18px;">Nomor Order</th>
                                <th style="padding:14px 18px;">Tanggal</th>
                                <th style="padding:14px 18px;">Proyek</th>
                                <th style="padding:14px 18px;">Jumlah</th>
                                <th style="padding:14px 18px;">Total</th>
                                <th style="padding:14px 18px;">Status</th>
                                <th style="padding:14px 18px; text-align:center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($orders as $order)
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:14px 18px;"><strong>{{ $order->order_number }}</strong></td>
                                    <td style="padding:14px 18px; color:#475569;">{{ $order->created_at?->format('d M Y H:i') ?? '-' }}</td>
                                    <td style="padding:14px 18px;">
                                        <strong style="display:block;">{{ $order->project?->name ?? 'Proyek dihapus' }}</strong>
                                        <small style="color:#94a3b8;">{{ $order->project?->company_name ?? '-' }}</small>
                                    </td>
                                    <td style="padding:14px 18px;">{{ number_format($order->quantity, 0, ',', '.') }} ton CO₂</td>
                                    <td style="padding:14px 18px; font-weight:700; color:var(--color-teal);">
                                        Rp {{ number_format($order->total_price, 0, ',', '.') }}
                                    </td>
                                    <td style="padding:14px 18px;">
                                        <span style="display:inline-block; padding:5px 10px; border-radius:999px; font-size:.75rem; font-weight:700; color:#fff; background:{{ $order->status_color }};">
                                            {{ $order->status_label }}
                                        </span>
                                    </td>
                                    <td style="padding:14px 18px; text-align:center;">
                                        <a href="{{ route('orders.show', $order) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($orders->hasPages())
                    <div style="padding:18px; border-top:1px solid #f1f5f9;">
                        {{ $orders->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</main>
@endsection
