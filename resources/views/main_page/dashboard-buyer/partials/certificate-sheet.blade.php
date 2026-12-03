{{-- Lembar sertifikat A4 landscape, dipakai halaman web dan PDF. --}}
<div class="cert-sheet">
    <div class="cert-frame">
        <div class="cert-inner">
            <div class="cert-stripe"></div>

            <div class="cert-content">

            <table class="cert-table">
                <tr>
                    <td class="cert-brand">
                        <img src="{{ $logo }}" alt="CAMAR">
                        <div class="cert-brand-text">
                            <div class="cert-brand-name">CAMAR</div>
                            <div class="cert-brand-tagline">Carbon Offset Marketplace Indonesia</div>
                        </div>
                    </td>
                    <td class="cert-number">
                        Nomor sertifikat
                        <strong>{{ $order->certificate_number }}</strong>
                    </td>
                </tr>
            </table>

            <div class="cert-heading">
                <div class="cert-kicker">SERTIFIKAT PENGIMBANGAN KARBON</div>
                <div class="cert-title">Carbon Offset Certificate</div>
            </div>

            <p class="cert-lead">Dengan ini menyatakan bahwa</p>
            <div class="cert-recipient {{ mb_strlen($recipientName) > 30 ? 'cert-recipient-long' : '' }}">{{ \Illuminate\Support\Str::limit($recipientName, 80) }}</div>

            <p class="cert-lead">telah mengimbangi emisi gas rumah kaca sebesar</p>
            <div class="cert-amount">{{ number_format($order->quantity, 0, ',', '.') }} <span>ton CO₂e</span></div>

            <div class="cert-project">
                melalui kredit karbon dari proyek <strong>{{ \Illuminate\Support\Str::limit($order->project?->name ?? '-', 70) }}</strong>
                @if($order->project?->company_name)
                    yang dikembangkan oleh <strong>{{ \Illuminate\Support\Str::limit($order->project->company_name, 50) }}</strong>
                @endif
            </div>

            <table class="cert-table cert-details">
                @foreach(array_chunk($details, 4, true) as $row)
                    <tr>
                        @foreach($row as $label => $value)
                            <td>
                                <div class="cert-detail-label">{{ strtoupper($label) }}</div>
                                <div class="cert-detail-value">{{ $value }}</div>
                            </td>
                        @endforeach
                        @for($empty = count($row); $empty < 4; $empty++)
                            <td></td>
                        @endfor
                    </tr>
                @endforeach
            </table>
            </div>

            <table class="cert-table cert-footer">
                <tr>
                    <td class="cert-qr cert-col-side">
                        <img src="{{ $qrCode }}" alt="Kode QR verifikasi sertifikat">
                        <div class="cert-qr-text">
                            <strong>Periksa keaslian sertifikat</strong>
                            Pindai kode QR atau buka:
                            <span class="cert-qr-url">{{ $verificationUrl }}</span>
                        </div>
                    </td>
                    <td class="cert-seal-cell cert-col-middle">
                        <div class="cert-seal">
                            <div class="cert-seal-inner">
                                <div class="cert-seal-check">✓</div>
                                <div class="cert-seal-text">TERVERIFIKASI</div>
                                <div class="cert-seal-text">CAMAR</div>
                            </div>
                        </div>
                    </td>
                    <td class="cert-signature cert-col-side">
                        Diterbitkan oleh
                        <br>
                        <span class="cert-signature-line">
                            <strong>{{ $order->certificate_issuer_name }}</strong>
                            Sertifikat elektronik, sah tanpa tanda tangan basah
                        </span>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>
