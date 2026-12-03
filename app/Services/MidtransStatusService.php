<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menanyakan status transaksi langsung ke Midtrans (server-to-server), sehingga
 * pembayaran bisa dikonfirmasi tanpa bergantung pada webhook. Berguna saat
 * aplikasi berjalan di localhost yang tidak bisa dihubungi webhook Midtrans.
 */
class MidtransStatusService
{
    /**
     * Resolusi DNS ke Midtrans bisa lambat di jaringan lokal; satu kali coba
     * ulang untuk gagal koneksi menghindari salah anggap "belum lunas".
     */
    private const CONNECT_TIMEOUT_SECONDS = 10;

    private const TIMEOUT_SECONDS = 15;

    /**
     * Status transaksi dari Midtrans, atau null bila tidak dapat dipastikan
     * (server key kosong, transaksi tidak ditemukan, atau Midtrans tidak merespons).
     *
     * @return array<string, mixed>|null
     */
    public function transactionStatus(string $orderId): ?array
    {
        $serverKey = (string) config('midtrans.server_key');

        if ($serverKey === '') {
            return null;
        }

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->retry(2, 300, fn (Throwable $exception) => $exception instanceof ConnectionException, throw: false)
                ->get($this->statusUrl($orderId));
        } catch (Throwable $exception) {
            Log::warning('Midtrans status API tidak dapat dihubungi.', [
                'order_id' => $orderId,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }

        $payload = $response->json();

        if (! $response->successful() || ! is_array($payload) || ($payload['order_id'] ?? null) !== $orderId) {
            return null;
        }

        return $payload;
    }

    /**
     * Pembayaran dianggap lunas dengan aturan yang sama seperti webhook:
     * settlement, atau capture yang lolos pemeriksaan fraud.
     *
     * @param  array<string, mixed>|null  $status
     */
    public function isPaid(?array $status): bool
    {
        if ($status === null || (string) ($status['status_code'] ?? '') !== '200') {
            return false;
        }

        return match ($status['transaction_status'] ?? null) {
            'settlement' => true,
            'capture' => ($status['fraud_status'] ?? 'accept') === 'accept',
            default => false,
        };
    }

    private function statusUrl(string $orderId): string
    {
        $baseUrl = config('midtrans.is_production', false)
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        return $baseUrl.'/v2/'.rawurlencode($orderId).'/status';
    }
}
