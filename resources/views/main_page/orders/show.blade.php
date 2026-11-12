@extends('main_page.layout.app')

@section('title', 'Detail Pesanan')
@section('description', 'Detail pesanan kredit karbon Anda')

@section('content')
<main style="padding: 110px 0 70px; min-height: 70vh; background: #f7faf8;">
    <div class="container" style="max-width: 820px;">
        <a href="{{ route('orders.index') }}" style="display:inline-block; margin-bottom:18px; color:#64748b; text-decoration:none; font-weight:600;">
            ← Kembali ke Riwayat Pesanan
        </a>

        @if(session('info'))
            <div class="alert alert-info" style="border-radius:12px;">{{ session('info') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" style="border-radius:12px;">{{ session('error') }}</div>
        @endif
        @if(session('success'))
            <div class="alert alert-success" style="border-radius:12px;">{{ session('success') }}</div>
        @endif

        <div style="background:#fff; border:1px solid #e2e8f0; border-radius:18px; padding:28px;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:22px;">
                <div>
                    <div style="color:#94a3b8; font-size:.78rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; margin-bottom:4px;">Nomor Order</div>
                    <h1 style="font-family:var(--font-title); font-size:1.4rem; font-weight:800; color:var(--color-navy); margin:0;">
                        {{ $order->order_number }}
                    </h1>
                    <div style="color:#64748b; font-size:.85rem; margin-top:4px;">
                        Dibuat {{ $order->created_at?->format('d M Y H:i') ?? '-' }}
                    </div>
                </div>
                <span style="display:inline-block; padding:7px 14px; border-radius:999px; font-size:.8rem; font-weight:700; color:#fff; background:{{ $order->status_color }};">
                    {{ $order->status_label }}
                </span>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:24px;">
                <div style="background:#f8fafc; border-radius:12px; padding:16px;">
                    <div style="color:#94a3b8; font-size:.75rem; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Proyek</div>
                    <strong>{{ $order->project?->name ?? 'Proyek dihapus' }}</strong>
                    <div style="color:#64748b; font-size:.82rem; margin-top:2px;">
                        {{ $order->project?->company_name ?? '-' }}
                        @if($order->project?->location)
                            · {{ $order->project->location }}
                        @endif
                    </div>
                </div>
                <div style="background:#f8fafc; border-radius:12px; padding:16px;">
                    <div style="color:#94a3b8; font-size:.75rem; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Jumlah Offset</div>
                    <strong>{{ number_format($order->quantity, 0, ',', '.') }} ton CO₂</strong>
                    <div style="color:#64748b; font-size:.82rem; margin-top:2px;">
                        Rp {{ number_format($order->project?->price_per_ton ?? 0, 0, ',', '.') }} / ton
                    </div>
                </div>
                <div style="background:#f8fafc; border-radius:12px; padding:16px;">
                    <div style="color:#94a3b8; font-size:.75rem; font-weight:700; text-transform:uppercase; margin-bottom:4px;">Metode Pembayaran</div>
                    <strong>{{ $order->payment_method === 'simulasi' ? 'Simulasi (prototipe)' : ucfirst($order->payment_method ?? '-') }}</strong>
                </div>
            </div>

            <div style="border-top:1px solid #f1f5f9; padding-top:18px;">
                <div style="display:flex; justify-content:space-between; margin-bottom:8px; color:#475569;">
                    <span>Subtotal</span>
                    <span>Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span>
                </div>
                <div style="display:flex; justify-content:space-between; margin-bottom:12px; color:#475569;">
                    <span>PPN 11%</span>
                    <span>Rp {{ number_format($order->tax, 0, ',', '.') }}</span>
                </div>
                <div style="display:flex; justify-content:space-between; align-items:center; padding-top:12px; border-top:1px dashed #e2e8f0;">
                    <strong style="font-size:1rem;">Total Bayar</strong>
                    <strong style="font-size:1.15rem; color:var(--color-teal);">
                        Rp {{ number_format($order->total_price, 0, ',', '.') }}
                    </strong>
                </div>
            </div>

            @if($order->status === 'completed' && filled($order->certificate_number))
                <div style="margin-top:24px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:16px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                    <div>
                        <div style="color:#166534; font-size:.78rem; font-weight:700; text-transform:uppercase;">Sertifikat</div>
                        <strong>{{ $order->certificate_number }}</strong>
                    </div>
                    <a href="{{ route('buyer.certificates.show', $order) }}" class="btn btn-primary btn-sm">Lihat Sertifikat</a>
                </div>
            @endif
        </div>
    </div>
</main>
@endsection
