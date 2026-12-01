<?php

use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use App\Services\ProjectRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function prefTestBuyer(string $email = 'pref-buyer@example.test'): User
{
    return User::factory()->create([
        'email' => $email,
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ]);
}

function prefTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji Preferensi',
        'company_name' => 'PT Uji Preferensi',
        'category' => 'Household & Community',
        'country' => 'Peru',
        'location' => 'Peru',
        'standard' => 'Gold Standard',
        'registry' => 'GOLD',
        'registry_status' => 'Gold Standard Certified Project',
        'verification_status' => 'approved',
        'eligible_supply' => 500,
        'price_per_ton_usd' => 10,
        'project_code' => 'PRF-'.Str::upper(Str::random(8)),
    ], $attributes));
}

function fullImportance(int $quality = 3, int $standard = 3, int $price = 3, int $location = 3, int $supply = 3): array
{
    return [
        'importance' => [
            'quality' => $quality,
            'standard' => $standard,
            'price' => $price,
            'location' => $location,
            'supply' => $supply,
        ],
    ];
}

test('buyer can save preferences on the 1-5 scale', function () {
    $buyer = prefTestBuyer();

    $response = $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), fullImportance(5, 4, 3, 2, 1));

    $response->assertRedirect(route('projects.index'));

    $stored = UserProjectPreference::where('user_id', $buyer->id)->first();

    expect($stored)->not->toBeNull()
        ->and($stored->importance)->toBe([
            'quality' => 5,
            'standard' => 4,
            'price' => 3,
            'location' => 2,
            'supply' => 1,
        ]);
});

test('second save updates the same row instead of creating another', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), fullImportance(1, 1, 1, 1, 1))
        ->assertRedirect();
    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), fullImportance(5, 5, 5, 5, 5))
        ->assertRedirect();

    expect(UserProjectPreference::where('user_id', $buyer->id)->count())->toBe(1)
        ->and(UserProjectPreference::where('user_id', $buyer->id)->value('importance'))
        ->toBe(['quality' => 5, 'standard' => 5, 'price' => 5, 'location' => 5, 'supply' => 5]);
});

test('category filter is preserved when saving preferences', function () {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update', ['category' => 'Renewable Energy']), fullImportance())
        ->assertRedirect(route('projects.index', ['category' => 'Renewable Energy']));
});

test('validation rejects out-of-scale, missing, and non-integer priorities', function (array $importance, array $errors) {
    $buyer = prefTestBuyer();

    $this->actingAs($buyer)
        ->from(route('projects.index'))
        ->post(route('recommendation.preferences.update'), ['importance' => $importance])
        ->assertSessionHasErrors($errors);
})->with([
    'zero' => [[
        'quality' => 0, 'standard' => 3, 'price' => 3, 'location' => 3, 'supply' => 3,
    ], ['importance.quality']],
    'six' => [[
        'quality' => 3, 'standard' => 3, 'price' => 6, 'location' => 3, 'supply' => 3,
    ], ['importance.price']],
    'missing key' => [[
        'quality' => 3, 'standard' => 3, 'location' => 3, 'supply' => 3,
    ], ['importance.price']],
    'non-integer' => [[
        'quality' => 'tinggi', 'standard' => 3, 'price' => 3, 'location' => 3, 'supply' => 3,
    ], ['importance.quality']],
    'all missing' => [[], [
        'importance.quality', 'importance.standard', 'importance.price',
        'importance.location', 'importance.supply',
    ]],
]);

test('non-buyer roles cannot save preferences', function (string $role) {
    $user = User::factory()->create([
        'role' => $role,
        'account_category' => 'personal',
        'status' => 'verified',
    ]);

    $this->actingAs($user)
        ->post(route('recommendation.preferences.update'), fullImportance())
        ->assertForbidden();

    expect(UserProjectPreference::count())->toBe(0);
})->with(['admin', 'auditor']);

test('guests are redirected to login', function () {
    $this->post(route('recommendation.preferences.update'), fullImportance())
        ->assertRedirect(route('login'));

    expect(UserProjectPreference::count())->toBe(0);
});

test('saving preferences re-ranks the recommendations for that user only', function () {
    $buyer = prefTestBuyer();
    $otherBuyer = prefTestBuyer('pref-other@example.test');

    $cheap = prefTestProject([
        'name' => 'Proyek Murah Biasa',
        'price_per_ton_usd' => 8,
        'certifications' => 'Emission Reduction',
    ]);
    $premium = prefTestProject([
        'name' => 'Proyek Premium Tersertifikasi',
        'price_per_ton_usd' => 50,
        'certifications' => 'Emission Reduction, ICVCM CCP, CORSIA 2024-2026 (First Phase)',
    ]);

    $service = app(ProjectRecommendationService::class);

    // Bobot setara: proyek murah menang pada kriteria harga
    expect($service->recommend($buyer, null, 5)->first()->id)->toBe($cheap->id)
        ->and($service->recommend($otherBuyer, null, 5)->first()->id)->toBe($cheap->id);

    // Simpan preferensi buyer: kualitas didominasi, harga minimal
    $this->actingAs($buyer)
        ->post(route('recommendation.preferences.update'), fullImportance(5, 1, 1, 1, 1))
        ->assertRedirect();

    // Buyer ter-ranking ulang; buyer lain tidak terpengaruh.
    // fresh() memuat ulang relasi preferensi dari DB (mirip alur produksi,
    // di mana user di-resolve ulang per request).
    $buyer = $buyer->fresh();

    expect($service->recommend($buyer, null, 5)->first()->id)->toBe($premium->id)
        ->and($service->recommend($otherBuyer, null, 5)->first()->id)->toBe($cheap->id);

    // Halaman rekomendasi buyer menampilkan proyek premium di posisi pertama
    $this->actingAs($buyer)
        ->get(route('projects.index'))
        ->assertOk()
        ->assertSeeInOrder(['Proyek Premium Tersertifikasi', 'Proyek Murah Biasa']);
});
