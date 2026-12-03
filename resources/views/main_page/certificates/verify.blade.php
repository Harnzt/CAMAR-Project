@extends('main_page.layout.app')

@section('title', 'Verifikasi Sertifikat')
@section('description', 'Periksa keaslian sertifikat carbon offset yang diterbitkan CAMAR.')

@section('head')
<meta name="robots" content="noindex">
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/certificate-verify.css') }}?v={{ filemtime(public_path('css/certificate-verify.css')) }}">
@endpush

@section('content')
<section class="cv-page">
    <div class="cv-container">
        <header class="cv-header">
            <h1>Verifikasi Sertifikat</h1>
            <p>Masukkan nomor sertifikat, atau pindai kode QR pada sertifikat, untuk memastikan sertifikat itu diterbitkan CAMAR dan masih berlaku.</p>
        </header>

        <form method="GET" action="{{ route('certificates.verify') }}" class="cv-form">
            <label for="cv-number">Nomor sertifikat</label>
            <div class="cv-form-row">
                <input
                    id="cv-number"
                    name="nomor"
                    value="{{ old('nomor', $certificateNumber ?? '') }}"
                    placeholder="CAMAR-CERT-20261203-AB12CD"
                    autocomplete="off"
                    spellcheck="false"
                    maxlength="64"
                    required
                    @error('nomor') aria-invalid="true" aria-describedby="cv-number-error" @enderror
                >
                <button type="submit"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> Periksa</button>
            </div>
            @error('nomor')
                <p class="cv-error" id="cv-number-error">{{ $message }}</p>
            @enderror
        </form>

        @if($searched)
            @if(! $order)
                <article class="cv-result cv-result-missing" role="status">
                    <div class="cv-status">
                        <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                        <div>
                            <strong>Sertifikat tidak ditemukan</strong>
                            <span>Tidak ada sertifikat CAMAR dengan nomor <code>{{ $certificateNumber }}</code>. Periksa kembali penulisan nomornya.</span>
                        </div>
                    </div>
                </article>
            @else
                <article class="cv-result {{ $isValid ? 'cv-result-valid' : 'cv-result-revoked' }}" role="status">
                    <div class="cv-status">
                        <i class="fas {{ $isValid ? 'fa-circle-check' : 'fa-ban' }}" aria-hidden="true"></i>
                        <div>
                            @if($isValid)
                                <strong>Sertifikat sah</strong>
                                <span>Sertifikat ini diterbitkan CAMAR dan masih berlaku.</span>
                            @else
                                <strong>Sertifikat dicabut</strong>
                                <span>Sertifikat ini pernah diterbitkan CAMAR, tetapi tidak berlaku lagi karena transaksinya dibatalkan atau dananya dikembalikan.</span>
                            @endif
                        </div>
                    </div>

                    <dl class="cv-details">
                        <div><dt>Nomor sertifikat</dt><dd><code>{{ $order->certificate_number }}</code></dd></div>
                        <div><dt>Penerima</dt><dd>{{ $recipientName }}</dd></div>
                        <div><dt>Jumlah offset</dt><dd>{{ number_format($order->quantity, 0, ',', '.') }} ton CO₂e</dd></div>
                        <div><dt>Proyek</dt><dd>{{ $order->project?->name ?? '-' }}</dd></div>
                        <div><dt>Kode proyek</dt><dd>{{ $order->project?->project_code ?? '-' }}</dd></div>
                        <div><dt>Vintage</dt><dd>{{ $order->project?->vintage_year ?? '-' }}</dd></div>
                        <div><dt>Tanggal terbit</dt><dd>{{ $order->certificate_issued_at?->locale('id')->translatedFormat('d F Y') ?? '-' }}</dd></div>
                        <div><dt>Diterbitkan oleh</dt><dd>{{ $order->certificate_issuer_name }}</dd></div>
                    </dl>

                    <p class="cv-note">Demi privasi, nama penerima hanya ditampilkan huruf awalnya. Cocokkan dengan nama pada sertifikat yang Anda terima.</p>
                </article>
            @endif
        @endif
    </div>
</section>
@endsection
