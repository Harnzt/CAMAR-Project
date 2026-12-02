<?php

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function createCheckoutBuyer(string $email = 'buyer-checkout@example.test'): User
{
    return User::create([
        'name' => 'Buyer Checkout',
        'email' => $email,
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function createCheckoutAdmin(string $role = 'admin'): User
{
    return User::create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $role.'-checkout@example.test',
        'password' => 'password',
        'role' => $role,
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function createCheckoutProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Checkout Uji',
        'company_name' => 'PT Checkout Uji',
        'category' => 'IDTBS-RE',
        'location' => 'Jawa Barat',
        'duration_months' => 24,
        'price_per_ton' => 100000,
        'vintage_year' => 2021,
        'co2_per_year' => 500,
        'description' => 'Proyek untuk pengujian checkout.',
        'verification_status' => 'approved',
        'project_code' => 'CKO-'.strtoupper(fake()->unique()->bothify('????')),
    ], $attributes));
}

function createCheckoutCalculation(User $buyer): EmissionCalculation
{
    return EmissionCalculation::create([
        'user_id' => $buyer->id,
        'scope1_kg' => 100,
        'scope2_kg' => 50,
        'scope3_kg' => 25,
        'total_kg' => 175,
        'total_ton' => 0.175,
        'estimated_cost' => 26250,
        'price_per_ton' => 100000,
    ]);
}

function createCheckoutOrder(User $buyer, Project $project, array $attributes = []): Order
{
    $quantity = (int) ($attributes['quantity'] ?? 1);
    $subtotal = $quantity * $project->price_per_ton;
    $tax = round($subtotal * 0.11);

    return Order::create(array_merge([
        'user_id' => $buyer->id,
        'project_id' => $project->id,
        'order_number' => 'ORDER-'.time().'-1-'.strtoupper(fake()->bothify('????')),
        'quantity' => $quantity,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'total_price' => $subtotal + $tax,
        'buyer_name' => $buyer->name,
        'buyer_email' => $buyer->email,
        'buyer_phone' => '-',
        'status' => 'pending',
        'payment_method' => 'simulasi',
    ], $attributes));
}

test('web checkout creates a pending order and redirects to the payment page', function () {
    $buyer = createCheckoutBuyer();
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    Http::fake([
        'app.sandbox.midtrans.com/*' => Http::response(['token' => 'fake-snap-token'], 201),
    ]);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 2,
            ]],
        ])
        ->assertOk()
        ->assertJson(['success' => true, 'redirect_url' => route('orders.checkout.confirm')]);

    $order = Order::query()->firstOrFail();

    expect($order->status)->toBe('pending')
        ->and($order->payment_method)->toBe('midtrans')
        ->and($order->status_updated_at)->toBeNull()
        ->and((int) $order->quantity)->toBe(2)
        ->and((float) $order->subtotal)->toBe(200000.0)
        ->and((float) $order->tax)->toBe(22000.0)
        ->and((float) $order->total_price)->toBe(222000.0)
        ->and(session('pending_transaction_ids'))->toBe([$order->id]);

    // Halaman konfirmasi menampilkan ringkasan + token Snap dari Midtrans,
    // tanpa menampilkan gambar proyek (sesuai keputusan desain).
    $this->actingAs($buyer)
        ->get(route('orders.checkout.confirm'))
        ->assertOk()
        ->assertSee('Konfirmasi Pembayaran')
        ->assertSee($project->name)
        ->assertSee('fake-snap-token')
        ->assertDontSee('item-img');

    // Refresh halaman konfirmasi memakai token dari session (API Midtrans tidak dipanggil ulang).
    Http::fake([
        'app.sandbox.midtrans.com/*' => Http::response(['token' => 'other-token'], 201),
    ]);

    $this->actingAs($buyer)
        ->get(route('orders.checkout.confirm'))
        ->assertOk()
        ->assertSee('fake-snap-token')
        ->assertDontSee('other-token');

    // Selesaikan pembayaran via callback finish (dipanggil Snap setelah popup sukses).
    $this->actingAs($buyer)
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect(route('orders.success.multi', ['ids' => $order->id]));

    expect($order->fresh()->status)->toBe('paid')
        ->and(session('pending_transaction_ids'))->toBeNull();

    $this->actingAs($buyer)
        ->get(route('orders.success.multi', ['ids' => $order->id]))
        ->assertOk()
        ->assertSee('Pembayaran Berhasil');
});

test('web checkout accepts any whole quantity without a stock cap', function () {
    $buyer = createCheckoutBuyer('buyer-large-qty@example.test');
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 50,
            ]],
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect(Order::query()->firstOrFail()->quantity)->toBe(50);
});

test('web checkout clears purchased items from the cart', function () {
    $buyer = createCheckoutBuyer('buyer-cart-clear@example.test');
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->withSession([
            'cart' => [
                $project->id => [
                    'project_id' => $project->id,
                    'name' => $project->name,
                    'image' => $project->image,
                    'price' => $project->price_per_ton,
                    'quantity' => 1,
                ],
            ],
        ])
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 1,
            ]],
        ])
        ->assertOk();

    expect(session('cart'))->toBeEmpty();
});

test('web checkout rejects quantities below one ton', function () {
    $buyer = createCheckoutBuyer('buyer-validation@example.test');
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 0,
            ]],
        ])
        ->assertStatus(422);

    expect(Order::query()->count())->toBe(0);
});

test('order history and detail pages render for the owner', function () {
    $buyer = createCheckoutBuyer('buyer-history@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'order_number' => 'ORDER-HISTORY-1',
    ]);

    $this->actingAs($buyer)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('ORDER-HISTORY-1')
        ->assertSee($project->name);

    $this->actingAs($buyer)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('ORDER-HISTORY-1')
        ->assertSee('Detail Pesanan');
});

test('buyers cannot view another buyers order detail', function () {
    $owner = createCheckoutBuyer('buyer-owner@example.test');
    $other = createCheckoutBuyer('buyer-other@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($owner, $project);

    $this->actingAs($other)
        ->get(route('orders.show', $order))
        ->assertForbidden();
});

test('administrators cannot access buyer order routes', function () {
    $admin = createCheckoutAdmin('admin');
    $buyer = createCheckoutBuyer('buyer-order-admin-block@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project);

    $this->actingAs($admin)->get(route('orders.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('orders.show', $order))->assertForbidden();
    $this->actingAs($admin)->get(route('orders.checkout.confirm'))->assertForbidden();
    $this->actingAs($admin)->get(route('orders.midtrans.finish'))->assertForbidden();
});

test('success page rejects orders that are not paid yet', function () {
    $buyer = createCheckoutBuyer('buyer-pending-success@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project);

    $this->actingAs($buyer)
        ->get(route('orders.success', $order))
        ->assertRedirect(route('orders.show', $order));

    $this->actingAs($buyer)
        ->get(route('orders.success.multi', ['ids' => $order->id]))
        ->assertRedirect(route('orders.index'));
});

test('checkout confirm page falls back to manual form when snap token unavailable', function () {
    $buyer = createCheckoutBuyer('buyer-snap-fail@example.test');
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    Http::fake([
        'app.sandbox.midtrans.com/*' => Http::response(['message' => 'internal error'], 500),
    ]);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [
                ['project_id' => $project->id, 'quantity' => 1],
            ],
        ])
        ->assertOk();

    $this->actingAs($buyer)
        ->get(route('orders.checkout.confirm'))
        ->assertOk()
        ->assertSee('Konfirmasi Pembayaran')
        ->assertSee('Token Midtrans kosong');
});

test('checkout confirm page redirects to cart when there is no pending session', function () {
    $buyer = createCheckoutBuyer('buyer-no-session@example.test');

    $this->actingAs($buyer)
        ->get(route('orders.checkout.confirm'))
        ->assertRedirect(route('cart.index'));
});

test('checkout confirm page redirects to success when orders are already paid', function () {
    $buyer = createCheckoutBuyer('buyer-reload-paid@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project, ['status' => 'paid']);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.checkout.confirm'))
        ->assertRedirect(route('orders.success.multi', ['ids' => $order->id]));
});

test('midtrans error keeps the pending session so the buyer can retry', function () {
    $buyer = createCheckoutBuyer('buyer-midtrans-error@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.error'))
        ->assertRedirect(route('orders.checkout.confirm'));

    expect($order->fresh()->status)->toBe('pending')
        ->and(session('pending_transaction_ids'))->toBe([$order->id]);
});

test('midtrans finish is idempotent and only pays once', function () {
    $buyer = createCheckoutBuyer('buyer-midtrans-finish@example.test');
    $project = createCheckoutProject();
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid');

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid');
});

test('midtrans webhook only updates orders belonging to the same buyer', function () {
    config(['midtrans.server_key' => 'test-server-key']);

    $buyerA = createCheckoutBuyer('buyer-webhook-a@example.test');
    $buyerB = createCheckoutBuyer('buyer-webhook-b@example.test');
    $projectA = createCheckoutProject(['name' => 'Proyek Webhook A']);
    $projectB = createCheckoutProject(['name' => 'Proyek Webhook B']);

    $timestamp = time();
    $suffixA = strtoupper(fake()->bothify('????'));
    $orderA1 = createCheckoutOrder($buyerA, $projectA, [
        'order_number' => "ORDER-{$timestamp}-1-{$suffixA}",
    ]);
    $orderA2 = createCheckoutOrder($buyerA, $projectA, [
        'order_number' => "ORDER-{$timestamp}-2-{$suffixA}",
    ]);
    $orderB = createCheckoutOrder($buyerB, $projectB, [
        'order_number' => 'ORDER-'.$timestamp.'-1-'.strtoupper(fake()->bothify('????')),
    ]);

    $payload = [
        'order_id' => $orderA1->order_number,
        'status_code' => '200',
        'gross_amount' => '222000.00',
        'transaction_status' => 'settlement',
        'payment_type' => 'bank_transfer',
    ];
    $payload['signature_key'] = hash(
        'sha512',
        $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'test-server-key'
    );

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    expect($orderA1->fresh()->status)->toBe('paid')
        ->and($orderA2->fresh()->status)->toBe('paid')
        ->and($orderB->fresh()->status)->toBe('pending');

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    expect($orderA1->fresh()->status)->toBe('paid');
});

test('super admin cancellation blocks a later refund', function () {
    $buyer = createCheckoutBuyer('buyer-admin-restore@example.test');
    $project = createCheckoutProject();
    $admin = createCheckoutAdmin('super_admin');
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 3,
            ]],
        ])
        ->assertOk();

    $order = Order::query()->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'cancelled',
            'admin_notes' => 'Dibatalkan untuk pengujian.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('cancelled');

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'refunded',
            'admin_notes' => 'Percobaan pengembalian dana.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('cancelled');
});

test('super admin refund makes the order terminal', function () {
    $buyer = createCheckoutBuyer('buyer-admin-refund@example.test');
    $project = createCheckoutProject();
    $admin = createCheckoutAdmin('super_admin');
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'quantity' => 3,
    ]);

    // paid -> refunded (diperbolehkan, wajib dicatat).
    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'refunded',
            'admin_notes' => 'Dana dikembalikan ke pembeli.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('refunded');

    // refunded adalah status terminal: transisi ke status lain ditolak.
    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'completed',
            'admin_notes' => 'Coba menerbitkan sertifikat setelah refund.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('refunded');
});

test('super admin cannot move a paid order back to pending', function () {
    $buyer = createCheckoutBuyer('buyer-admin-backward@example.test');
    $project = createCheckoutProject();
    $admin = createCheckoutAdmin('super_admin');
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'quantity' => 2,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'pending',
            'admin_notes' => 'Coba mundur status.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('paid');
});

test('super admin marking a pending order paid keeps it paid', function () {
    $buyer = createCheckoutBuyer('buyer-admin-pay@example.test');
    $project = createCheckoutProject();
    $admin = createCheckoutAdmin('super_admin');
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'paid',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('paid');
});

test('auditor can verify and complete a paid order', function () {
    $buyer = createCheckoutBuyer('buyer-auditor@example.test');
    $project = createCheckoutProject();
    $auditor = createCheckoutAdmin('auditor');
    $order = createCheckoutOrder($buyer, $project, ['status' => 'paid']);

    $this->actingAs($auditor)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'verified',
            'admin_notes' => 'Dokumen sesuai.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    $this->actingAs($auditor)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'completed',
            'admin_notes' => 'Sertifikat diterbitkan.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('completed')
        ->and($order->fresh()->certificate_number)->not->toBeNull();
});

test('plain admin without transaction permission cannot update order status', function () {
    $buyer = createCheckoutBuyer('buyer-admin-forbidden@example.test');
    $project = createCheckoutProject();
    $admin = createCheckoutAdmin('admin');
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'paid',
        ])
        ->assertForbidden();

    expect($order->fresh()->status)->toBe('pending');
});

test('auditor cannot cancel a paid order', function () {
    $buyer = createCheckoutBuyer('buyer-auditor-cancel@example.test');
    $project = createCheckoutProject();
    $auditor = createCheckoutAdmin('auditor');
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'quantity' => 2,
    ]);

    $this->actingAs($auditor)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'cancelled',
            'admin_notes' => 'Percobaan pembatalan oleh auditor.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('paid');
});

test('cart accepts a large quantity without a stock cap', function () {
    $buyer = createCheckoutBuyer('buyer-cart-qty@example.test');
    $project = createCheckoutProject();
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('cart.add'), [
            'project_id' => $project->id,
            'quantity' => 25,
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect(session('cart.'.(string) $project->id.'.quantity'))->toBe(25);
});

test('cart count endpoint returns the number of cart items', function () {
    $project = createCheckoutProject();

    $this->withSession([
        'cart' => [
            $project->id => ['quantity' => 2],
        ],
    ])->getJson(route('cart.count'))
        ->assertOk()
        ->assertJson(['count' => 1]);
});

test('buyer can view cart with items and no project image is rendered', function () {
    $buyer = createCheckoutBuyer('buyer-cart-view@example.test');
    $project = createCheckoutProject();

    $response = $this->actingAs($buyer)->withSession([
        'cart' => [
            $project->id => [
                'name' => $project->name,
                'price' => $project->price_per_ton,
                'quantity' => 2,
            ],
        ],
    ])->get(route('cart.index'));

    $response->assertOk()
        ->assertSee('Keranjang Belanja')
        ->assertSee($project->name)
        ->assertDontSee('project-card__image');
});
