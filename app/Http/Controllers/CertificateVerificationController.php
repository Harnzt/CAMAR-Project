<?php

namespace App\Http\Controllers;

use App\Http\Requests\Certificate\LookupCertificateRequest;
use App\Services\CertificateDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Halaman publik untuk memeriksa keaslian sertifikat dari nomornya atau kode QR.
 */
class CertificateVerificationController extends Controller
{
    public function __construct(private readonly CertificateDocumentService $certificates) {}

    public function show(LookupCertificateRequest $request, ?string $certificateNumber = null): Response|RedirectResponse
    {
        $lookupNumber = $request->validated('nomor');

        if (filled($lookupNumber)) {
            return redirect()->route('certificates.verify', ['certificateNumber' => $lookupNumber]);
        }

        if ($certificateNumber === null) {
            return response()->view('main_page.certificates.verify', ['searched' => false]);
        }

        $certificateNumber = strtoupper($certificateNumber);
        $order = $this->certificates->findByNumber($certificateNumber);

        return response()->view('main_page.certificates.verify', [
            'searched' => true,
            'certificateNumber' => $certificateNumber,
            'order' => $order,
            'isValid' => $order !== null && $this->certificates->isValid($order),
            'recipientName' => $order ? $this->certificates->maskedRecipientName($order) : null,
        ], $order ? 200 : 404);
    }
}
