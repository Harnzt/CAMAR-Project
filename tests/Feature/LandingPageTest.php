<?php

use App\Models\EmissionCalculation;
use App\Models\Order;
use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function landingTestBuyer(?array $importance = null): User
{
    $user = User::create([
        'name' => 'Buyer Landing',
        'email' => 'buyer-landing-'.Str::random(6).'@example.test',
        'password' => 'password',
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);

    if ($importance !== null) {
        UserProjectPreference::create([
            'user_id' => $user->id,
            'importance' => $importance,
        ]);
    }

    return $user;
}

function landingTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Landing',
        'company_name' => 'PT Uji Landing',
        'category' => 'IDTBS',
        'location' => 'Jawa Barat',
        'price_per_ton' => 100000,
        'vintage_year' => 2021,
        'description' => 'Proyek uji untuk halaman beranda.',
        'verification_status' => 'approved',
        'project_code' => 'LND-'.Str::upper(Str::random(8)),
    ], $attributes));
}

test('buyer landing Smart Matching section uses SAW ranking, not latest order', function () {
    $buyer = landingTestBuyer(['price' => 1, 'vintage' => 0]);

    // Proyek murah dibuat LEBIH DULU, proyek mahal dibuat kemudian.
    // Urutan "latest" akan menempatkan proyek mahal di depan;
    // SAW dengan bobot harga harus membalik urutan tersebut.
    $cheap = landingTestProject([
        'name' => 'Proyek Murah SAW',
        'price_per_ton' => 70000,
        'vintage_year' => 2021,
    ]);
    $cheap->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();

    $expensive = landingTestProject([
        'name' => 'Proyek Mahal SAW',
        'price_per_ton' => 200000,
        'vintage_year' => 2021,
    ]);

    $response = $this->actingAs($buyer)->get(route('home'));

    $response->assertOk();
    $response->assertSee('Smart Matching');
    $response->assertSee('Proyek Murah SAW');
    $response->assertSee('Proyek Mahal SAW');

    // Section Smart Matching tampil sebelum katalog, jadi kemunculan pertama
    // masing-masing nama mewakili urutan rekomendasi SAW.
    $html = $response->getContent();
    $posCheap = strpos($html, 'Proyek Murah SAW');
    $posExpensive = strpos($html, 'Proyek Mahal SAW');

    expect($posCheap)->not->toBeFalse()
        ->and($posExpensive)->not->toBeFalse()
        ->and($posCheap)->toBeLessThan($posExpensive);
});

test('guest landing shows no Smart Matching recommendations', function () {
    landingTestProject(['name' => 'Proyek Tamu Landing']);

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('Smart Matching');
});

test('buyer landing impact snapshot reflects real offset from paid orders', function () {
    $buyer = landingTestBuyer();

    // Emisi terakhir buyer: 1000 kg (1 ton).
    EmissionCalculation::create([
        'user_id' => $buyer->id,
        'calculation_mode' => 'personal',
        'total_kg' => 1000,
        'total_ton' => 1.0,
    ]);

    $project = landingTestProject(['price_per_ton' => 100000]);
    Order::create([
        'user_id' => $buyer->id,
        'project_id' => $project->id,
        'order_number' => 'IMPACT-TEST-001',
        'quantity' => 2,
        'subtotal' => 200000,
        'tax' => 22000,
        'total_price' => 222000,
        'payment_method' => 'simulasi',
        'buyer_name' => $buyer->name,
        'buyer_email' => $buyer->email,
        'status' => 'paid',
    ]);

    // 2 ton offset -> 2000 kg; pohon = ceil(2000/21.77) = 92; offset 100%.
    $response = $this->actingAs($buyer)->get(route('home'));

    $response->assertOk()
        ->assertSee('Progress Offset')
        ->assertSee('2,000.0', false);
});

test('buyer without emissions still sees zero impact snapshot on landing', function () {
    $buyer = landingTestBuyer();

    $this->actingAs($buyer)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Impact Anda');
});
