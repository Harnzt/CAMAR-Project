<?php

use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Services\CertificateDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function certificateBuyer(string $email = 'buyer-sertifikat@example.test', string $name = 'Budi Santoso'): User
{
    return User::create([
        'name' => $name,
        'email' => $email,
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function certificateProject(array $attributes = []): Project
{
    return Project::create([
        'name' => 'Rehabilitasi Mangrove Demak',
        'company_name' => 'PT Mangrove Lestari',
        'category' => 'IDTBS-RE',
        'location' => 'Demak, Jawa Tengah',
        'project_code' => 'SPE-CERT-0001',
        'vintage_year' => 2022,
        'registry' => 'SRN-PPI',
        'methodology' => 'VM0033 Tidal Wetland Restoration',
        'price_per_ton' => 100000,
        'description' => 'Proyek uji sertifikat.',
        'verification_status' => 'approved',
        ...$attributes,
    ]);
}

function certificateOrder(User $buyer, Project $project, array $attributes = []): Order
{
    static $sequence = 0;
    $sequence++;

    return Order::create([
        'user_id' => $buyer->id,
        'project_id' => $project->id,
        'order_number' => 'ORDER-1764700000-'.$sequence.'-CERT',
        'quantity' => 12,
        'subtotal' => 1200000,
        'tax' => 132000,
        'total_price' => 1332000,
        'buyer_name' => $buyer->name,
        'buyer_email' => $buyer->email,
        'status' => 'completed',
        'certificate_number' => 'CAMAR-CERT-20261203-AB12C'.$sequence,
        'certificate_issued_at' => now(),
        'certificate_issued_by' => null,
        ...$attributes,
    ]);
}

// ---------------------------------------------------------------
// PDF
// ---------------------------------------------------------------

test('owner downloads the certificate as a single page PDF', function () {
    $buyer = certificateBuyer();
    $order = certificateOrder($buyer, certificateProject());

    $response = $this->actingAs($buyer)->get(route('buyer.certificates.download', $order));

    $response->assertOk();
    $pdf = $response->getContent();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->headers->get('content-disposition'))->toContain('attachment')
        ->and($response->headers->get('content-disposition'))->toContain("Sertifikat-{$order->certificate_number}.pdf")
        ->and($pdf)->toStartWith('%PDF')
        ->and(preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf))->toBe(1);
});

test('certificate PDF stays on one page with very long names', function () {
    $buyer = certificateBuyer(name: str_repeat('PT Contoh Industri Hijau Sejahtera ', 6));
    $project = certificateProject([
        'name' => str_repeat('Rehabilitasi Mangrove Pesisir Demak ', 6),
        'company_name' => str_repeat('PT Mangrove Lestari Nusantara ', 6),
        'methodology' => str_repeat('VM0033 Tidal Wetland and Seagrass Restoration ', 10),
    ]);
    $order = certificateOrder($buyer, $project, ['quantity' => 12345678]);

    $pdf = $this->actingAs($buyer)->get(route('buyer.certificates.download', $order))->assertOk()->getContent();

    expect(preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf))->toBe(1);
});

test('only the owner of a completed order can download the PDF', function () {
    $owner = certificateBuyer();
    $other = certificateBuyer('buyer-lain-sertifikat@example.test', 'Pembeli Lain');
    $project = certificateProject();
    $order = certificateOrder($owner, $project);
    $paidOrder = certificateOrder($owner, $project, [
        'status' => 'paid',
        'certificate_number' => null,
        'certificate_issued_at' => null,
    ]);
    $refundedOrder = certificateOrder($owner, $project, ['status' => 'refunded']);

    $this->get(route('buyer.certificates.download', $order))->assertRedirect(route('login'));
    $this->actingAs($other)->get(route('buyer.certificates.download', $order))->assertForbidden();
    $this->actingAs($owner)->get(route('buyer.certificates.download', $paidOrder))->assertNotFound();
    $this->actingAs($owner)->get(route('buyer.certificates.download', $refundedOrder))->assertNotFound();
});

// ---------------------------------------------------------------
// Halaman sertifikat pembeli
// ---------------------------------------------------------------

test('certificate page shows project details, QR code and verification links', function () {
    $buyer = certificateBuyer();
    $order = certificateOrder($buyer, certificateProject());
    $verificationUrl = route('certificates.verify', ['certificateNumber' => $order->certificate_number]);

    $this->actingAs($buyer)
        ->get(route('buyer.certificates.show', $order))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee('SPE-CERT-0001')
        ->assertSee('2022')
        ->assertSee('SRN-PPI')
        ->assertSee('Demak, Jawa Tengah')
        ->assertSee('VM0033 Tidal Wetland Restoration')
        ->assertSee('12 <span>ton CO₂e</span>', false)
        ->assertSee('data:image/png;base64,', false)
        ->assertSee($verificationUrl)
        ->assertSee(route('buyer.certificates.download', $order))
        ->assertSee('Sistem CAMAR (otomatis)');
});

test('certificate details skip empty project fields', function () {
    $order = certificateOrder(certificateBuyer(), certificateProject([
        'project_code' => null,
        'registry' => null,
        'methodology' => null,
    ]));

    $details = app(CertificateDocumentService::class)->details($order->load('project'));

    expect($details)->not->toHaveKeys(['Kode proyek', 'Registri', 'Metodologi'])
        ->and($details)->toHaveKeys(['Vintage', 'Kategori', 'Lokasi', 'Nomor order', 'Tanggal terbit']);
});

// ---------------------------------------------------------------
// Verifikasi publik
// ---------------------------------------------------------------

test('anyone can verify a valid certificate without seeing the full recipient name', function () {
    $order = certificateOrder(certificateBuyer(), certificateProject());

    $this->get(route('certificates.verify', ['certificateNumber' => $order->certificate_number]))
        ->assertOk()
        ->assertSee('Sertifikat sah')
        ->assertSee('B*** S******')
        ->assertDontSee('Budi Santoso')
        ->assertSee('Rehabilitasi Mangrove Demak')
        ->assertSee('SPE-CERT-0001')
        ->assertSee('12 ton CO₂e')
        ->assertSee('noindex', false);
});

test('a refunded order shows its certificate as revoked', function () {
    $order = certificateOrder(certificateBuyer(), certificateProject(), ['status' => 'refunded']);

    $this->get(route('certificates.verify', ['certificateNumber' => $order->certificate_number]))
        ->assertOk()
        ->assertSee('Sertifikat dicabut')
        ->assertDontSee('Sertifikat sah');
});

test('an unknown certificate number is reported as not found', function () {
    $this->get(route('certificates.verify', ['certificateNumber' => 'CAMAR-CERT-20990101-XXXXXX']))
        ->assertNotFound()
        ->assertSee('Sertifikat tidak ditemukan')
        ->assertSee('CAMAR-CERT-20990101-XXXXXX');
});

test('the lookup form normalises the number and redirects to the certificate', function () {
    $order = certificateOrder(certificateBuyer(), certificateProject());

    $this->get(route('certificates.verify', ['nomor' => '  '.strtolower($order->certificate_number).' ']))
        ->assertRedirect(route('certificates.verify', ['certificateNumber' => $order->certificate_number]));

    $this->get(route('certificates.verify', ['certificateNumber' => strtolower($order->certificate_number)]))
        ->assertOk()
        ->assertSee('Sertifikat sah');
});

test('the lookup form rejects malformed numbers and shows an empty form', function () {
    $this->get(route('certificates.verify'))
        ->assertOk()
        ->assertSee('Nomor sertifikat')
        ->assertDontSee('Sertifikat sah');

    $this->from(route('certificates.verify'))
        ->get(route('certificates.verify', ['nomor' => '<script>alert(1)</script>']))
        ->assertRedirect(route('certificates.verify'))
        ->assertSessionHasErrors('nomor');
});

test('recipient names are masked word by word', function (string $name, string $masked) {
    $order = new Order(['buyer_name' => $name]);

    expect(app(CertificateDocumentService::class)->maskedRecipientName($order))->toBe($masked);
})->with([
    'dua kata' => ['Budi Santoso', 'B*** S******'],
    'kata pendek' => ['PT Al', 'P** A**'],
    'spasi ganda' => ['  Siti   Aminah ', 'S*** A*****'],
]);

// ---------------------------------------------------------------
// Tautan di dashboard dan riwayat transaksi
// ---------------------------------------------------------------

test('transaction history links certificates only for completed orders', function () {
    $buyer = certificateBuyer();
    $project = certificateProject();
    $completed = certificateOrder($buyer, $project);
    $paid = certificateOrder($buyer, $project, [
        'status' => 'paid',
        'certificate_number' => null,
        'certificate_issued_at' => null,
    ]);

    $this->actingAs($buyer)
        ->get(route('buyer.transactions'))
        ->assertOk()
        ->assertSee(route('buyer.certificates.show', $completed), false)
        ->assertDontSee(route('buyer.certificates.show', $paid), false);
});

test('dashboard certificate panel offers the PDF and a link to every certificate', function () {
    $buyer = certificateBuyer();
    $order = certificateOrder($buyer, certificateProject());

    $this->actingAs($buyer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('buyer.certificates.download', $order), false)
        ->assertSee(route('buyer.transactions', ['status' => 'completed']), false)
        ->assertSee('Lihat semua sertifikat');
});
