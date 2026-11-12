<?php

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
        'category' => 'Forestry & Nature-Based',
        'location' => 'Kalimantan Tengah',
        'duration_months' => 24,
        'price_per_ton' => 100000,
        'stock_available' => 10,
        'co2_per_year' => 500,
        'description' => 'Proyek untuk pengujian checkout.',
        'verification_status' => 'approved',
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

test('web checkout creates paid order and decrements stock', function () {
    $buyer = createCheckoutBuyer();
    $project = createCheckoutProject(['stock_available' => 10]);
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 2,
            ]],
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $order = Order::query()->firstOrFail();

    expect($order->status)->toBe('paid')
        ->and($order->payment_method)->toBe('simulasi')
        ->and((int) $order->quantity)->toBe(2)
        ->and((float) $order->subtotal)->toBe(200000.0)
        ->and((float) $order->tax)->toBe(22000.0)
        ->and((float) $order->total_price)->toBe(222000.0)
        ->and($project->fresh()->stock_available)->toBe(8);

    $redirectUrl = route('orders.success.multi', ['ids' => $order->id]);

    $this->actingAs($buyer)
        ->get($redirectUrl)
        ->assertOk()
        ->assertSee('Pembayaran Berhasil');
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
                    'stock' => $project->stock_available,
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

test('web checkout rejects quantities above stock without creating an order', function () {
    $buyer = createCheckoutBuyer('buyer-stock@example.test');
    $project = createCheckoutProject(['stock_available' => 1]);
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 2,
            ]],
        ])
        ->assertStatus(422)
        ->assertJson(['success' => false]);

    expect(Order::query()->count())->toBe(0)
        ->and($project->fresh()->stock_available)->toBe(1);
});

test('web checkout validation errors return 422 instead of 500', function () {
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

test('midtrans finish is idempotent and never decrements stock twice', function () {
    $buyer = createCheckoutBuyer('buyer-midtrans-finish@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe('paid')
        ->and($project->fresh()->stock_available)->toBe(8);

    $this->actingAs($buyer)
        ->withSession(['pending_transaction_ids' => [$order->id]])
        ->get(route('orders.midtrans.finish'))
        ->assertRedirect();

    expect($project->fresh()->stock_available)->toBe(8);
});

test('midtrans webhook only updates orders belonging to the same buyer', function () {
    config(['midtrans.server_key' => 'test-server-key']);

    $buyerA = createCheckoutBuyer('buyer-webhook-a@example.test');
    $buyerB = createCheckoutBuyer('buyer-webhook-b@example.test');
    $projectA = createCheckoutProject(['name' => 'Proyek Webhook A', 'stock_available' => 10]);
    $projectB = createCheckoutProject(['name' => 'Proyek Webhook B', 'stock_available' => 10]);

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
        ->and($orderB->fresh()->status)->toBe('pending')
        ->and($projectA->fresh()->stock_available)->toBe(8)
        ->and($projectB->fresh()->stock_available)->toBe(10);

    $this->postJson(route('orders.midtrans.notification'), $payload)->assertOk();

    expect($projectA->fresh()->stock_available)->toBe(8);
});

test('super admin cancellation restores stock and later refund is rejected', function () {
    $buyer = createCheckoutBuyer('buyer-admin-restore@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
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
    expect($project->fresh()->stock_available)->toBe(7);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'cancelled',
            'admin_notes' => 'Dibatalkan untuk pengujian.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($project->fresh()->stock_available)->toBe(10);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'refunded',
            'admin_notes' => 'Percobaan pengembalian dana.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($project->fresh()->stock_available)->toBe(10);
});

test('super admin refund restores stock exactly once', function () {
    $buyer = createCheckoutBuyer('buyer-admin-refund@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
    $admin = createCheckoutAdmin('super_admin');
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'quantity' => 3,
    ]);
    $project->decrement('stock_available', 3);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'refunded',
            'admin_notes' => 'Dana dikembalikan ke pembeli.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('refunded')
        ->and($project->fresh()->stock_available)->toBe(10);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'refunded',
            'admin_notes' => 'Pengembalian dana ganda.',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($project->fresh()->stock_available)->toBe(10);
});

test('super admin cannot move a paid order back to pending', function () {
    $buyer = createCheckoutBuyer('buyer-admin-backward@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
    $admin = createCheckoutAdmin('super_admin');
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('orders.store'), [
            'items' => [[
                'project_id' => $project->id,
                'quantity' => 2,
            ]],
        ])
        ->assertOk();

    $order = Order::query()->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'pending',
            'admin_notes' => 'Coba mundur status.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('paid')
        ->and($project->fresh()->stock_available)->toBe(8);
});

test('super admin marking a pending order paid decrements stock', function () {
    $buyer = createCheckoutBuyer('buyer-admin-pay@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
    $admin = createCheckoutAdmin('super_admin');
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'paid',
        ])
        ->assertRedirect(route('admin.transactions.index'));

    expect($order->fresh()->status)->toBe('paid')
        ->and($project->fresh()->stock_available)->toBe(8);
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
    $project = createCheckoutProject(['stock_available' => 10]);
    $admin = createCheckoutAdmin('admin');
    $order = createCheckoutOrder($buyer, $project, ['quantity' => 2]);

    $this->actingAs($admin)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'paid',
        ])
        ->assertForbidden();

    expect($order->fresh()->status)->toBe('pending')
        ->and($project->fresh()->stock_available)->toBe(10);
});

test('auditor cannot cancel a paid order', function () {
    $buyer = createCheckoutBuyer('buyer-auditor-cancel@example.test');
    $project = createCheckoutProject(['stock_available' => 10]);
    $auditor = createCheckoutAdmin('auditor');
    $order = createCheckoutOrder($buyer, $project, [
        'status' => 'paid',
        'quantity' => 2,
    ]);
    $project->decrement('stock_available', 2);

    $this->actingAs($auditor)
        ->from(route('admin.transactions.index'))
        ->patch(route('admin.transactions.update', $order), [
            'status' => 'cancelled',
            'admin_notes' => 'Percobaan pembatalan oleh auditor.',
        ])
        ->assertSessionHasErrors('status');

    expect($order->fresh()->status)->toBe('paid')
        ->and($project->fresh()->stock_available)->toBe(8);
});

test('cart rejects quantities above the available stock', function () {
    $buyer = createCheckoutBuyer('buyer-cart-stock@example.test');
    $project = createCheckoutProject(['stock_available' => 2]);
    createCheckoutCalculation($buyer);

    $this->actingAs($buyer)
        ->postJson(route('cart.add'), [
            'project_id' => $project->id,
            'quantity' => 3,
        ])
        ->assertStatus(422)
        ->assertJson(['success' => false]);

    expect(session('cart', []))->toBeEmpty();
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
