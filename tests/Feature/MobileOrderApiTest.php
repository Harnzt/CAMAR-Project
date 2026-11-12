<?php

use App\Events\DashboardUpdated;
use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function mobileOrderBuyer(): User
{
    return User::factory()->create([
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function mobileOrderProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Order Mobile',
        'company_name' => 'PT Order Mobile',
        'category' => 'Blue Carbon',
        'location' => 'Banyuwangi',
        'duration_months' => 24,
        'price_per_ton' => 100000,
        'stock_available' => 10,
        'co2_per_year' => 500,
        'description' => 'Proyek untuk pengujian order API mobile.',
        'verification_status' => 'approved',
    ], $attributes));
}

function mobileOrderEmission(User $buyer): EmissionCalculation
{
    return EmissionCalculation::create([
        'user_id' => $buyer->id,
        'scope1_kg' => 60,
        'scope2_kg' => 25,
        'scope3_kg' => 15,
        'total_kg' => 100,
        'total_ton' => 0.1,
        'estimated_cost' => 10000,
        'price_per_ton' => 100000,
    ]);
}

function mobileOrderRecord(User $buyer, Project $project, array $attributes = []): Order
{
    $quantity = (int) ($attributes['quantity'] ?? 1);
    $subtotal = $quantity * $project->price_per_ton;
    $tax = round($subtotal * 0.11);

    return Order::create(array_merge([
        'user_id' => $buyer->id,
        'project_id' => $project->id,
        'order_number' => 'ORDER-'.fake()->unique()->numerify('######'),
        'quantity' => $quantity,
        'subtotal' => $subtotal,
        'tax' => $tax,
        'total_price' => $subtotal + $tax,
        'buyer_name' => $buyer->name,
        'buyer_email' => $buyer->email,
        'buyer_phone' => '-',
        'status' => 'pending',
        'payment_method' => 'qris',
    ], $attributes));
}

test('mobile order creates a paid order, simulates payment, and decrements stock', function () {
    Event::fake([DashboardUpdated::class]);

    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['stock_available' => 10]);
    mobileOrderEmission($buyer);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders', [
        'items' => [
            ['project_id' => $project->id, 'quantity' => 2],
        ],
        'payment_method' => 'qris',
    ])
        ->assertCreated()
        ->assertJsonPath('orders.0.status', 'paid')
        ->assertJsonPath('orders.0.payment_method', 'simulasi')
        ->assertJsonCount(1, 'order_ids');

    expect($project->fresh()->stock_available)->toBe(8);

    $order = Order::query()->sole();

    expect($order->status)->toBe('paid')
        ->and($order->payment_method)->toBe('simulasi')
        ->and($order->status_updated_at)->not->toBeNull()
        ->and($order->emission_calculation_id)->not->toBeNull();
});

test('mobile order rolls back all items when one project has insufficient stock', function () {
    Event::fake([DashboardUpdated::class]);

    $buyer = mobileOrderBuyer();
    $enough = mobileOrderProject(['name' => 'Proyek Cukup', 'stock_available' => 5]);
    $scarce = mobileOrderProject(['name' => 'Proyek Kecil', 'stock_available' => 1]);
    mobileOrderEmission($buyer);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders', [
        'items' => [
            ['project_id' => $enough->id, 'quantity' => 2],
            ['project_id' => $scarce->id, 'quantity' => 3],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Stok proyek "Proyek Kecil" tidak mencukupi.');

    expect(Order::count())->toBe(0)
        ->and($enough->fresh()->stock_available)->toBe(5)
        ->and($scarce->fresh()->stock_available)->toBe(1);
});

test('mobile order requires an emission calculation', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject();

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders', [
        'items' => [
            ['project_id' => $project->id, 'quantity' => 1],
        ],
    ])
        ->assertForbidden()
        ->assertJsonPath('message', 'Anda belum memiliki kalkulasi emisi karbon.');

    expect(Order::count())->toBe(0);
});

test('mobile order cannot buy an unapproved project', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['verification_status' => 'pending']);
    mobileOrderEmission($buyer);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders', [
        'items' => [
            ['project_id' => $project->id, 'quantity' => 1],
        ],
    ])->assertNotFound();

    expect(Order::count())->toBe(0);
});

test('mobile charge pays pending orders and decrements stock once', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['stock_available' => 10]);
    $order = mobileOrderRecord($buyer, $project, ['quantity' => 2]);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders/charge', [
        'order_ids' => [$order->id],
        'payment_method' => 'qris',
    ])
        ->assertOk()
        ->assertJsonPath('payment_info.payment_type', 'simulasi')
        ->assertJsonPath('orders.0.status', 'paid')
        ->assertJsonPath('orders.0.payment_method', 'simulasi');

    expect($project->fresh()->stock_available)->toBe(8)
        ->and($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->payment_method)->toBe('simulasi');
});

test('mobile charge rejects an already paid order with conflict', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['stock_available' => 8]);
    $order = mobileOrderRecord($buyer, $project, [
        'quantity' => 2,
        'status' => 'paid',
        'payment_method' => 'simulasi',
    ]);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders/charge', [
        'order_ids' => [$order->id],
        'payment_method' => 'qris',
    ])
        ->assertConflict()
        ->assertJsonPath('message', 'Pesanan sudah dibayar. Pembayaran ulang tidak diizinkan.');

    expect($project->fresh()->stock_available)->toBe(8)
        ->and($order->fresh()->status)->toBe('paid');
});

test('mobile charge rejects a cancelled order without touching stock', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['stock_available' => 10]);
    $order = mobileOrderRecord($buyer, $project, ['status' => 'cancelled']);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders/charge', [
        'order_ids' => [$order->id],
        'payment_method' => 'qris',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Pesanan dengan status "cancelled" tidak dapat dibayar.');

    expect($project->fresh()->stock_available)->toBe(10)
        ->and($order->fresh()->status)->toBe('cancelled');
});

test('mobile charge cannot pay another buyers order', function () {
    $buyer = mobileOrderBuyer();
    $otherBuyer = mobileOrderBuyer();
    $project = mobileOrderProject();
    $order = mobileOrderRecord($otherBuyer, $project);

    Sanctum::actingAs($buyer);

    $this->postJson('/api/v1/orders/charge', [
        'order_ids' => [$order->id],
        'payment_method' => 'qris',
    ])->assertNotFound();

    expect($order->fresh()->status)->toBe('pending');
});

test('mobile transaction history only returns the authenticated buyers orders', function () {
    $buyer = mobileOrderBuyer();
    $otherBuyer = mobileOrderBuyer();
    $project = mobileOrderProject();

    mobileOrderRecord($buyer, $project, ['order_number' => 'ORDER-OWN-MOBILE']);
    mobileOrderRecord($otherBuyer, $project, ['order_number' => 'ORDER-OTHER-MOBILE']);

    Sanctum::actingAs($buyer);

    $this->getJson('/api/v1/buyer/transactions')
        ->assertOk()
        ->assertJsonCount(1, 'transactions')
        ->assertJsonPath('transactions.0.code', 'ORDER-OWN-MOBILE');
});

test('mobile dashboard computes tree equivalent from total offset', function () {
    $buyer = mobileOrderBuyer();
    $project = mobileOrderProject(['stock_available' => 10]);
    mobileOrderEmission($buyer);
    mobileOrderRecord($buyer, $project, ['quantity' => 1, 'status' => 'paid']);

    Sanctum::actingAs($buyer);

    $response = $this->getJson('/api/v1/buyer/dashboard')->assertOk();

    expect((float) $response->json('summary.total_offset_kg'))->toBe(1000.0)
        ->and((int) $response->json('summary.tree_equivalent'))->toBe(46)
        ->and((int) $response->json('summary.total_transactions'))->toBe(1);
});
