{{--
    Gaya lembar sertifikat A4 landscape (297 x 210 mm). dompdf tidak mendukung
    box-sizing, jadi setiap lapisan diposisikan absolut dengan ukuran eksplisit:
    lembar 297x210 -> bingkai (margin 8, border 0.7) -> garis dalam (jarak 1.6, border 0.25).
--}}
<style>
    .cert-sheet {
        position: relative;
        width: 297mm;
        height: 210mm;
        overflow: hidden;
        background: #f4f8f5;
        color: #17322a;
        font-family: "DejaVu Sans", Arial, sans-serif;
        line-height: 1.3;
    }

    .cert-sheet * {
        box-sizing: content-box;
    }

    .cert-frame {
        position: absolute;
        top: 8mm;
        left: 8mm;
        width: 279.6mm;
        height: 192.6mm;
        border: 0.7mm solid #123f6d;
        background: #ffffff;
    }

    .cert-inner {
        position: absolute;
        top: 1.6mm;
        left: 1.6mm;
        width: 275.9mm;
        height: 188.9mm;
        border: 0.25mm solid #7fb99a;
    }

    .cert-content {
        position: absolute;
        top: 9mm;
        left: 14mm;
        width: 247.9mm;
    }

    .cert-stripe {
        position: absolute;
        top: 0;
        left: 14mm;
        width: 38mm;
        height: 2.4mm;
        background: #2f8f5b;
    }

    .cert-table {
        width: 100%;
        border-collapse: collapse;
    }

    .cert-table td {
        padding: 0;
        vertical-align: top;
    }

    .cert-brand img {
        width: 13mm;
        height: 13mm;
        vertical-align: middle;
    }

    .cert-brand-text {
        display: inline-block;
        vertical-align: middle;
        margin-left: 3mm;
    }

    .cert-brand-name {
        font-family: "DejaVu Serif", Georgia, serif;
        font-size: 17pt;
        font-weight: bold;
        color: #123f6d;
        letter-spacing: 1pt;
    }

    .cert-brand-tagline {
        font-size: 7.5pt;
        color: #4f6b62;
    }

    .cert-number {
        text-align: right;
        font-size: 7.5pt;
        color: #4f6b62;
    }

    .cert-number strong {
        display: block;
        margin-top: 1mm;
        font-size: 10.5pt;
        color: #123f6d;
        letter-spacing: 0.4pt;
    }

    .cert-heading {
        text-align: center;
        margin-top: 3mm;
    }

    .cert-kicker {
        font-size: 8.5pt;
        font-weight: bold;
        letter-spacing: 3pt;
        color: #2f8f5b;
    }

    .cert-title {
        margin-top: 1.5mm;
        font-family: "DejaVu Serif", Georgia, serif;
        font-size: 23pt;
        color: #123f6d;
    }

    .cert-lead {
        margin: 3.5mm 0 0;
        text-align: center;
        font-size: 9.5pt;
        color: #4f6b62;
    }

    .cert-recipient {
        margin: 2mm auto 0;
        width: 200mm;
        padding-bottom: 2mm;
        border-bottom: 0.35mm solid #2f8f5b;
        text-align: center;
        font-family: "DejaVu Serif", Georgia, serif;
        font-size: 21pt;
        font-weight: bold;
        color: #17322a;
    }

    .cert-recipient-long {
        font-size: 16pt;
    }

    .cert-amount {
        margin-top: 2mm;
        text-align: center;
        font-family: "DejaVu Serif", Georgia, serif;
        font-size: 22pt;
        font-weight: bold;
        color: #2f8f5b;
    }

    .cert-amount span {
        font-size: 12pt;
        color: #17322a;
    }

    .cert-project {
        margin: 2.5mm auto 0;
        width: 210mm;
        text-align: center;
        font-size: 9.5pt;
        line-height: 1.5;
        color: #4f6b62;
    }

    .cert-project strong {
        color: #17322a;
    }

    .cert-details {
        margin-top: 4mm;
        border-top: 0.25mm solid #d6e6dc;
    }

    .cert-details td {
        width: 25%;
        padding: 2.4mm 3mm 0 0;
    }

    .cert-detail-label {
        font-size: 6.8pt;
        font-weight: bold;
        letter-spacing: 0.6pt;
        color: #5d786e;
    }

    .cert-detail-value {
        margin-top: 0.8mm;
        font-size: 8.6pt;
        color: #17322a;
    }

    .cert-footer {
        position: absolute;
        top: 152mm;
        left: 14mm;
        width: 247.9mm;
    }

    .cert-footer td {
        vertical-align: bottom;
    }

    .cert-col-side {
        width: 40%;
    }

    .cert-col-middle {
        width: 20%;
    }

    .cert-qr img {
        width: 23mm;
        height: 23mm;
        vertical-align: bottom;
    }

    .cert-qr-text {
        display: inline-block;
        vertical-align: bottom;
        width: 70mm;
        margin-left: 3mm;
        font-size: 7pt;
        line-height: 1.45;
        color: #4f6b62;
    }

    .cert-qr-url {
        display: block;
        margin-top: 0.6mm;
        font-family: "DejaVu Sans Mono", Consolas, monospace;
        font-size: 6.3pt;
        color: #123f6d;
    }

    .cert-qr-text strong {
        display: block;
        font-size: 8pt;
        color: #17322a;
    }

    .cert-seal-cell {
        text-align: center;
    }

    .cert-seal {
        display: inline-block;
        width: 25mm;
        height: 25mm;
        border: 0.6mm solid #2f8f5b;
        border-radius: 50%;
        text-align: center;
        color: #2f8f5b;
    }

    .cert-seal-inner {
        margin: 1.2mm;
        height: 21.4mm;
        border: 0.25mm solid #2f8f5b;
        border-radius: 50%;
    }

    .cert-seal-check {
        padding-top: 4.6mm;
        font-family: "DejaVu Sans", Arial, sans-serif;
        font-size: 13pt;
        font-weight: bold;
    }

    .cert-seal-text {
        font-size: 5.6pt;
        font-weight: bold;
        letter-spacing: 0.8pt;
    }

    .cert-signature {
        text-align: right;
        font-size: 7.5pt;
        color: #4f6b62;
    }

    .cert-signature-line {
        display: inline-block;
        min-width: 62mm;
        margin-top: 8mm;
        padding-top: 1.6mm;
        border-top: 0.35mm solid #17322a;
        text-align: right;
    }

    .cert-signature-line strong {
        display: block;
        font-size: 9pt;
        color: #17322a;
    }
</style>
