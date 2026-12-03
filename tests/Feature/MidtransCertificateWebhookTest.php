<?php

use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['midtrans.server_key' => 'SB-Mid-server-test-key']);
    Http::preventStrayRequests();
});

/**
 * Jawaban Status API Midtrans untuk satu order_id.
 *
 * @return array<string, mixed>
 */
function midtransStatusResponse(string $orderId, string $transactionStatus = 'settlement', string $fraudStatus = 'accept'): array
{
    return [
        'status_code' => $transactionStatus === 'settlement' || $transactionStatus === 'capture' ? '200' : '201',
        'order_id' => $orderId,
        'transaction_status' => $transactionStatus,
        'fraud_status' => $fraudStatus,
        'payment_type' => 'qris',
        'gross_amount' => '333000.00',
    ];
}

function webhookBuyer(string $email = 'buyer-webhook@example.test'): User
{
    return User::create([
        'name' => 'Buyer Webhook',
        'email' => $email,
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function webhookProject(array $attributes = []): Project
{
    return Project::create([
        'name' => 'Proyek Webhook',
        'company_name' => 'PT Webhook Lestari',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Tengah',
        'price_per_ton' => 100000,
        'description' => 'Proyek uji webhook Midtrans.',
        'verification_status' => 'approved',
        ...$attributes,
    ]);
}

function webhookOrder(User $buyer, Project $project, string $orderNumber, int $quantity = 3): Order
{
    $subtotal = $quantity * 100000;
    $tax = $subtotal * 0.11;

    return Order::create([
        'user_id' => $buyer->id,
        'project_id' => $project->id,
        'order_number' => $orderNumber,
        'quantity' => $quantity,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'total_price' => $subtotal + $tax,
        'buyer_name' => $buyer->name,
        'buyer_email' => $buyer->email,
        'status' => 'pending',
        'payment_method' => 'midtrans',
    ]);
}

/**
 * @return array<string, string>
 */
function webhookPayload(string $orderId, string $grossAmount, string $transactionStatus = 'settlement'): array
{
    $statusCode = $transactionStatus === 'settlement' ? '200' : '202';

    return [
        'order_id' => $orderId,
        'status_code' => $statusCode,
        'gross_amount' => $grossAmount,
        'transaction_status' => $transactionStatus,
        'payment_type' => 'bank_transfer',
        'signature_key' => hash('sha512', $orderId.$statusCode.$grossAmount.config('midtrans.server_key')),
    ];
}

test('settlement webhook sent twice issues one certificate', function () {
    $order = webhookOrder(webhookBuyer(), webhookProject(), 'ORDER-1763800000-ABCD');
    $payload = webhookPayload($order->order_number, '333000.00');

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    $order->refresh();
    $firstCertificateNumber = $order->certificate_number;

    expect($order->status)->toBe('completed')
        ->and($firstCertificateNumber)->toStartWith('CAMAR-CERT-')
        ->and($order->certificate_issued_at)->not->toBeNull()
        ->and($order->certificate_issued_by)->toBeNull()
        ->and($order->payment_method)->toBe('bank_transfer')
        ->and($order->certificate_issuer_name)->toBe('Sistem CAMAR (otomatis)');

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    $order->refresh();

    expect($order->status)->toBe('completed')
        ->and($order->certificate_number)->toBe($firstCertificateNumber)
        ->and(Order::whereNotNull('certificate_number')->count())->toBe(1);
});

test('order paid through the finish redirect gets its certificate once the webhook arrives', function () {
    $buyer = webhookBuyer();
    $order = webhookOrder($buyer, webhookProject(), 'ORDER-1763800010-ABCD');

    // Midtrans belum mencatat pelunasan saat redirect finish terjadi.
    Http::fake(['api.sandbox.midtrans.com/*' => Http::response(midtransStatusResponse($order->order_number, 'pending'))]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->certificate_number)->toBeNull();

    $payload = webhookPayload($order->order_number, '333000.00');

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    $order->refresh();
    $certificateNumber = $order->certificate_number;

    expect($order->status)->toBe('completed')
        ->and($certificateNumber)->toStartWith('CAMAR-CERT-')
        ->and($order->certificate_issued_by)->toBeNull();

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    expect($order->fresh()->certificate_number)->toBe($certificateNumber)
        ->and(Order::whereNotNull('certificate_number')->count())->toBe(1);
});

test('cart checkout webhook settles every order of the same payment and only those', function () {
    $buyer = webhookBuyer();
    $otherBuyer = webhookBuyer('buyer-lain@example.test');
    $mangrove = webhookProject();
    $peatland = webhookProject(['name' => 'Proyek Gambut']);

    $first = webhookOrder($buyer, $mangrove, 'ORDER-1763800020-1-AAA', 2);
    $second = webhookOrder($buyer, $peatland, 'ORDER-1763800020-2-BBB', 5);
    $otherUsersOrder = webhookOrder($otherBuyer, $mangrove, 'ORDER-1763800020-1-ZZZ', 1);
    $grossAmount = (string) ((int) $first->total_price + (int) $second->total_price);

    $this->postJson(route('orders.midtrans.notification'), webhookPayload($first->order_number, $grossAmount))
        ->assertOk();

    expect($first->fresh()->status)->toBe('completed')
        ->and($second->fresh()->status)->toBe('completed')
        ->and($first->fresh()->certificate_number)->not->toBe($second->fresh()->certificate_number)
        ->and($otherUsersOrder->fresh()->status)->toBe('pending');
});

test('webhook for a project that is not approved marks the order paid without a certificate', function () {
    Log::spy();

    $project = webhookProject(['verification_status' => 'pending']);
    $order = webhookOrder(webhookBuyer(), $project, 'ORDER-1763800030-ABCD');

    $this->postJson(route('orders.midtrans.notification'), webhookPayload($order->order_number, '333000.00'))
        ->assertOk();

    $order->refresh();

    expect($order->status)->toBe('paid')
        ->and($order->certificate_number)->toBeNull()
        ->and($order->certificate_issued_at)->toBeNull();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message) => str_contains($message, 'belum approved'))
        ->once();
});

test('expired payment webhook marks pending orders failed without a certificate', function () {
    $order = webhookOrder(webhookBuyer(), webhookProject(), 'ORDER-1763800040-ABCD');

    $this->postJson(route('orders.midtrans.notification'), webhookPayload($order->order_number, '333000.00', 'expire'))
        ->assertOk();

    expect($order->fresh()->status)->toBe('failed')
        ->and($order->fresh()->certificate_number)->toBeNull();
});

test('refund webhook still refunds an order whose certificate was issued', function () {
    $order = webhookOrder(webhookBuyer(), webhookProject(), 'ORDER-1763800050-ABCD');

    $this->postJson(route('orders.midtrans.notification'), webhookPayload($order->order_number, '333000.00'))
        ->assertOk();
    $this->postJson(route('orders.midtrans.notification'), webhookPayload($order->order_number, '333000.00', 'refund'))
        ->assertOk();

    expect($order->fresh()->status)->toBe('refunded');
});

test('webhook with an invalid signature changes nothing', function () {
    $order = webhookOrder(webhookBuyer(), webhookProject(), 'ORDER-1763800060-ABCD');
    $payload = [
        ...webhookPayload($order->order_number, '333000.00'),
        'signature_key' => str_repeat('0', 128),
    ];

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertForbidden();

    expect($order->fresh()->status)->toBe('pending')
        ->and($order->fresh()->certificate_number)->toBeNull();
});

test('buyer certificate page names the system as issuer for automatic certificates', function () {
    $buyer = webhookBuyer();
    $order = webhookOrder($buyer, webhookProject(), 'ORDER-1763800070-ABCD');
    $order->forceFill([
        'status' => 'completed',
        'certificate_number' => 'CAMAR-CERT-20261122-AUTO01',
        'certificate_issued_at' => now(),
        'certificate_issued_by' => null,
    ])->save();

    $this->actingAs($buyer)
        ->get(route('buyer.certificates.show', $order))
        ->assertOk()
        ->assertSee('CAMAR-CERT-20261122-AUTO01')
        ->assertSee('Sistem CAMAR (otomatis)');
});

// ---------------------------------------------------------------
// Konfirmasi lewat Status API saat redirect finish (tanpa webhook)
// ---------------------------------------------------------------

test('finish confirms a settled payment with Midtrans and issues the certificate immediately', function () {
    $buyer = webhookBuyer();
    $project = webhookProject();
    $first = webhookOrder($buyer, $project, 'ORDER-1763800080-1-AAA', 2);
    $second = webhookOrder($buyer, $project, 'ORDER-1763800080-2-BBB', 1);

    Http::fake(['api.sandbox.midtrans.com/v2/*' => Http::response(midtransStatusResponse($first->order_number))]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$first->id, $second->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect(route('orders.success.multi', ['ids' => "{$first->id},{$second->id}"]));

    $first->refresh();
    $second->refresh();

    expect($first->status)->toBe('completed')
        ->and($first->certificate_number)->toStartWith('CAMAR-CERT-')
        ->and($second->status)->toBe('completed')
        ->and($second->certificate_number)->not->toBe($first->certificate_number);

    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $request) => $request->url() === "https://api.sandbox.midtrans.com/v2/{$first->order_number}/status"
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-test-key:')));

    // Webhook yang datang belakangan tidak menerbitkan sertifikat kedua.
    $certificateNumber = $first->certificate_number;
    $this->postJson(route('orders.midtrans.notification'), webhookPayload($first->order_number, '333000.00'))->assertOk();

    expect($first->fresh()->certificate_number)->toBe($certificateNumber)
        ->and(Order::whereNotNull('certificate_number')->count())->toBe(2);
});

test('finish keeps the order waiting for the webhook when Midtrans does not confirm settlement', function (Closure $response) {
    $buyer = webhookBuyer();
    $order = webhookOrder($buyer, webhookProject(), 'ORDER-1763800090-ABCD');

    Http::fake(['api.sandbox.midtrans.com/*' => $response($order->order_number)]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->certificate_number)->toBeNull();
})->with([
    'masih pending' => [fn (string $orderId) => Http::response(midtransStatusResponse($orderId, 'pending'))],
    'capture dicurigai fraud' => [fn (string $orderId) => Http::response(midtransStatusResponse($orderId, 'capture', 'challenge'))],
    'Midtrans error' => [fn (string $orderId) => Http::response(['message' => 'internal error'], 500)],
    'transaksi tidak dikenal' => [fn (string $orderId) => Http::response(['status_code' => '404', 'status_message' => 'Transaction doesn\'t exist.'], 404)],
    'order_id berbeda' => [fn (string $orderId) => Http::response(midtransStatusResponse('ORDER-LAIN-0001'))],
    'koneksi gagal' => [fn (string $orderId) => Http::failedConnection()],
]);

test('finish skips the Midtrans check when no server key is configured', function () {
    config(['midtrans.server_key' => '']);
    Http::fake();

    $buyer = webhookBuyer();
    $order = webhookOrder($buyer, webhookProject(), 'ORDER-1763800100-ABCD');

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid');
    Http::assertNothingSent();
});

test('finish confirmation for a project that is not approved keeps the order paid without a certificate', function () {
    $buyer = webhookBuyer();
    $order = webhookOrder($buyer, webhookProject(['verification_status' => 'pending']), 'ORDER-1763800110-ABCD');

    Http::fake(['api.sandbox.midtrans.com/*' => Http::response(midtransStatusResponse($order->order_number))]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->certificate_number)->toBeNull();
});
