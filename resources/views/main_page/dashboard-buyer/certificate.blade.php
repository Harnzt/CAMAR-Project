<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat {{ $order->certificate_number }} - CAMAR</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    @include('main_page.dashboard-buyer.partials.certificate-styles')
    <style>
        @page {
            size: A4 landscape;
            margin: 0;
        }

        body {
            margin: 0;
            padding: 24px 16px 40px;
            background: #e6eee9;
            font-family: Arial, sans-serif;
            color: #17322a;
        }

        .certificate-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            max-width: 297mm;
            margin: 0 auto 16px;
        }

        .certificate-toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .certificate-toolbar a,
        .certificate-toolbar button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 40px;
            padding: 0 16px;
            border-radius: 8px;
            font: 700 14px Arial, sans-serif;
            text-decoration: none;
            cursor: pointer;
        }

        .certificate-back {
            padding-left: 0 !important;
            color: #1d6b45;
        }

        .certificate-back:hover {
            text-decoration: underline;
        }

        .certificate-button-primary {
            border: 0;
            background: #1d6b45;
            color: #fff;
        }

        .certificate-button-primary:hover {
            background: #155234;
        }

        .certificate-button-light {
            border: 1px solid #b9d3c3;
            background: #fff;
            color: #123f6d;
        }

        .certificate-button-light:hover {
            border-color: #1d6b45;
        }

        .certificate-toolbar a:focus-visible,
        .certificate-toolbar button:focus-visible {
            outline: 2px solid #123f6d;
            outline-offset: 2px;
        }

        .certificate-stage {
            overflow-x: auto;
        }

        .certificate-stage .cert-sheet {
            margin: 0 auto;
            box-shadow: 0 16px 48px rgba(18, 55, 42, .18);
        }

        .certificate-hint {
            max-width: 297mm;
            margin: 10px auto 0;
            font-size: 13px;
            color: #4f6b62;
        }

        @media print {
            body {
                padding: 0;
                background: #fff;
            }

            .certificate-toolbar,
            .certificate-hint {
                display: none;
            }

            .certificate-stage {
                overflow: visible;
            }

            .certificate-stage .cert-sheet {
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <nav class="certificate-toolbar" aria-label="Aksi sertifikat">
        <a href="{{ route('dashboard') }}" class="certificate-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> Kembali ke Dashboard</a>
        <div class="certificate-toolbar-actions">
            <a href="{{ $verificationUrl }}" class="certificate-button-light" target="_blank" rel="noopener">
                <i class="fas fa-shield-halved" aria-hidden="true"></i> Halaman verifikasi
            </a>
            <button type="button" class="certificate-button-light" onclick="window.print()">
                <i class="fas fa-print" aria-hidden="true"></i> Cetak
            </button>
            <a href="{{ route('buyer.certificates.download', $order) }}" class="certificate-button-primary">
                <i class="fas fa-file-pdf" aria-hidden="true"></i> Unduh PDF
            </a>
        </div>
    </nav>

    <main class="certificate-stage">
        @include('main_page.dashboard-buyer.partials.certificate-sheet')
    </main>

    <p class="certificate-hint">Bagikan tautan halaman verifikasi atau kode QR kepada pihak yang ingin memeriksa keaslian sertifikat ini.</p>
</body>
</html>
