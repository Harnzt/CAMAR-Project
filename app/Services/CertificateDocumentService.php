<?php

namespace App\Services;

use App\Models\Order;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

/**
 * Menyiapkan data tampilan sertifikat yang sama untuk halaman web, file PDF,
 * dan halaman verifikasi publik.
 */
class CertificateDocumentService
{
    private const QR_SIZE_PX = 360;

    private const LOGO_PATH = 'images/logo.png';

    /**
     * Sertifikat sah hanya selama transaksinya tetap selesai; refund atau
     * pembatalan mencabutnya.
     */
    public function isValid(Order $order): bool
    {
        return $order->status === 'completed' && filled($order->certificate_number);
    }

    public function findByNumber(string $certificateNumber): ?Order
    {
        return Order::query()
            ->with('project')
            ->where('certificate_number', $certificateNumber)
            ->first();
    }

    public function verificationUrl(Order $order): string
    {
        return route('certificates.verify', ['certificateNumber' => $order->certificate_number]);
    }

    public function recipientName(Order $order): string
    {
        return $order->buyer_name ?: ($order->user?->name ?? '-');
    }

    /**
     * Nama penerima untuk halaman publik: huruf pertama tiap kata saja,
     * cukup untuk dicocokkan pemegang sertifikat tanpa membuka data pribadi.
     */
    public function maskedRecipientName(Order $order): string
    {
        return collect(preg_split('/\s+/u', trim($this->recipientName($order))) ?: [])
            ->filter()
            ->map(fn (string $word) => mb_substr($word, 0, 1).str_repeat('*', max(mb_strlen($word) - 1, 2)))
            ->implode(' ');
    }

    /**
     * Rincian proyek yang dicetak di sertifikat; baris tanpa data dilewati.
     *
     * @return array<string, string>
     */
    public function details(Order $order): array
    {
        $project = $order->project;

        return array_filter([
            'Kode proyek' => $project?->project_code,
            'Vintage' => $project?->vintage_year ? (string) $project->vintage_year : null,
            'Kategori' => $project?->category,
            'Lokasi' => $project?->location,
            'Registri' => $project?->registry,
            'Metodologi' => $project?->methodology ? Str::limit(Str::squish($project->methodology), 45) : null,
            'Nomor order' => $order->order_number,
            'Tanggal terbit' => $order->certificate_issued_at?->locale('id')->translatedFormat('d F Y'),
        ], fn (?string $value) => filled($value));
    }

    /**
     * PNG data URI so the same QR renders in the browser and in dompdf
     * without remote fetches.
     */
    public function qrCodeDataUri(Order $order): string
    {
        $png = (new Writer(new GDLibRenderer(self::QR_SIZE_PX, 1)))->writeString($this->verificationUrl($order));

        return 'data:image/png;base64,'.base64_encode($png);
    }

    public function logoDataUri(): string
    {
        return 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path(self::LOGO_PATH)));
    }

    /**
     * @return array{order: Order, recipientName: string, details: array<string, string>, verificationUrl: string, qrCode: string, logo: string}
     */
    public function viewData(Order $order): array
    {
        $order->loadMissing(['project', 'user', 'certificateIssuer']);

        return [
            'order' => $order,
            'recipientName' => $this->recipientName($order),
            'details' => $this->details($order),
            'verificationUrl' => $this->verificationUrl($order),
            'qrCode' => $this->qrCodeDataUri($order),
            'logo' => $this->logoDataUri(),
        ];
    }

    public function pdfFileName(Order $order): string
    {
        return 'Sertifikat-'.$order->certificate_number.'.pdf';
    }
}
