<?php

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createBuyerDashboardUser(string $email = 'buyer-dashboard@example.test'): User
{
    return User::create([
        'name' => 'Buyer Dashboard',
        'email' => $email,
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function createBuyerDashboardProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Dashboard Uji',
        'company_name' => 'PT Dashboard Uji',
        'category' => 'Forestry & Nature-Based',
        'location' => 'Kalimantan Tengah',
        'duration_months' => 24,
        'price_per_ton' => 100000,
        'stock_available' => 100,
        'co2_per_year' => 500,
        'description' => 'Proyek untuk pengujian dashboard buyer.',
        'verification_status' => 'approved',
    ], $attributes));
}

function createBuyerDashboardEmission(User $buyer, array $attributes = []): EmissionCalculation
{
    return EmissionCalculation::create(array_merge([
        'user_id' => $buyer->id,
        'scope1_kg' => 60,
        'scope2_kg' => 25,
        'scope3_kg' => 15,
        'total_kg' => 100,
        'total_ton' => 0.1,
        'estimated_cost' => 10000,
        'price_per_ton' => 100000,
    ], $attributes));
}

function createBuyerDashboardOrder(User $buyer, Project $project, array $attributes = []): Order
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
        'status' => 'paid',
        'payment_method' => 'simulasi',
    ], $attributes));
}

test('buyer dashboard shows offset totals and tree equivalent from offset credit', function () {
    $buyer = createBuyerDashboardUser();
    $project = createBuyerDashboardProject();
    createBuyerDashboardEmission($buyer, ['total_kg' => 100, 'total_ton' => 0.1]);
    createBuyerDashboardOrder($buyer, $project, ['quantity' => 1]);

    $this->actingAs($buyer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee($project->name)
        ->assertSee('46 pohon')
        ->assertSee(route('projects.index'), false);
});

test('buyer dashboard without emission still renders empty state', function () {
    $buyer = createBuyerDashboardUser('buyer-dashboard-empty@example.test');

    $this->actingAs($buyer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Belum ada data kalkulasi emisi')
        ->assertSee('0 pohon');
});

test('transaction history searches by order number and project name', function () {
    $buyer = createBuyerDashboardUser('buyer-history-search@example.test');
    $alpha = createBuyerDashboardProject(['name' => 'Proyek Alpha']);
    $beta = createBuyerDashboardProject(['name' => 'Proyek Beta']);

    createBuyerDashboardOrder($buyer, $alpha, ['order_number' => 'ORDER-ALPHA-1']);
    createBuyerDashboardOrder($buyer, $beta, ['order_number' => 'ORDER-BETA-1']);

    $this->actingAs($buyer)
        ->get(route('buyer.transactions', ['search' => 'ALPHA-1']))
        ->assertOk()
        ->assertSee('ORDER-ALPHA-1')
        ->assertDontSee('ORDER-BETA-1');

    $this->actingAs($buyer)
        ->get(route('buyer.transactions', ['search' => 'Proyek Beta']))
        ->assertOk()
        ->assertSee('ORDER-BETA-1')
        ->assertDontSee('ORDER-ALPHA-1');
});

test('transaction history follows order status for project status and stats', function () {
    $buyer = createBuyerDashboardUser('buyer-history-status@example.test');
    $project = createBuyerDashboardProject();

    createBuyerDashboardOrder($buyer, $project, [
        'order_number' => 'ORDER-RUNNING-1',
        'status' => 'paid',
    ]);
    createBuyerDashboardOrder($buyer, $project, [
        'order_number' => 'ORDER-DONE-1',
        'status' => 'completed',
    ]);
    createBuyerDashboardOrder($buyer, $project, [
        'order_number' => 'ORDER-CANCELLED-1',
        'status' => 'cancelled',
    ]);

    $this->actingAs($buyer)
        ->get(route('buyer.transactions'))
        ->assertOk()
        ->assertSeeText('Masih Berjalan')
        ->assertSeeText('Selesai')
        ->assertSeeText('Dibatalkan')
        ->assertSeeText('Berjalan: 1')
        ->assertSeeText('Selesai: 1')
        ->assertSeeText('Dibatalkan: 1')
        ->assertSee('project-badge-status running', false)
        ->assertSee('project-badge-status completed', false)
        ->assertSee('project-badge-status cancelled', false);

    $this->actingAs($buyer)
        ->get(route('buyer.transactions', ['status' => 'cancelled']))
        ->assertOk()
        ->assertSee('ORDER-CANCELLED-1')
        ->assertDontSee('ORDER-RUNNING-1')
        ->assertDontSee('ORDER-DONE-1');
});

test('transaction history links detail to the order page and loads the real stylesheet', function () {
    $buyer = createBuyerDashboardUser('buyer-history-link@example.test');
    $project = createBuyerDashboardProject();
    $order = createBuyerDashboardOrder($buyer, $project, ['order_number' => 'ORDER-LINK-1']);

    $this->actingAs($buyer)
        ->get(route('buyer.transactions'))
        ->assertOk()
        ->assertSee(route('orders.show', $order), false)
        ->assertSee('transactions.buyer.css', false)
        ->assertDontSee('buyer-transactions', false);
});

test('owner can view a certificate and non-owners or unpaid orders are rejected', function () {
    $owner = createBuyerDashboardUser('buyer-certificate-owner@example.test');
    $other = createBuyerDashboardUser('buyer-certificate-other@example.test');
    $auditor = User::create([
        'name' => 'Auditor Sertifikat',
        'email' => 'auditor-certificate@example.test',
        'password' => 'password',
        'role' => 'auditor',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
    $project = createBuyerDashboardProject(['standard' => 'VCS + CCB Gold']);

    $certificateOrder = createBuyerDashboardOrder($owner, $project, [
        'order_number' => 'ORDER-CERT-1',
        'status' => 'completed',
        'certificate_number' => 'CAMAR-CERT-TEST-0001',
        'certificate_issued_at' => now(),
        'certificate_issued_by' => $auditor->id,
    ]);

    $this->actingAs($owner)
        ->get(route('buyer.certificates.show', $certificateOrder))
        ->assertOk()
        ->assertSee('CAMAR-CERT-TEST-0001')
        ->assertSee($owner->name)
        ->assertSee($project->name)
        ->assertSee($auditor->name)
        ->assertSee('Kembali ke Dashboard');

    $this->actingAs($other)
        ->get(route('buyer.certificates.show', $certificateOrder))
        ->assertForbidden();

    $paidOrder = createBuyerDashboardOrder($owner, $project, [
        'order_number' => 'ORDER-CERT-PAID-1',
        'status' => 'paid',
    ]);

    $this->actingAs($owner)
        ->get(route('buyer.certificates.show', $paidOrder))
        ->assertNotFound();
});

test('buyer dashboard only shows the authenticated buyers records', function () {
    $buyer = createBuyerDashboardUser('buyer-dashboard-owner@example.test');
    $other = createBuyerDashboardUser('buyer-dashboard-other@example.test');
    $project = createBuyerDashboardProject(['name' => 'Proyek Milik Sendiri']);
    $otherProject = createBuyerDashboardProject(['name' => 'Proyek Milik Orang Lain']);

    createBuyerDashboardOrder($buyer, $project, ['order_number' => 'ORDER-SELF-1']);
    createBuyerDashboardOrder($other, $otherProject, ['order_number' => 'ORDER-OTHER-1']);

    $this->actingAs($buyer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('ORDER-SELF-1')
        ->assertDontSee('ORDER-OTHER-1');
});
