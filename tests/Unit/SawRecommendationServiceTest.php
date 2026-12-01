<?php

use App\Models\Project;
use App\Models\User;
use App\Models\UserProjectPreference;
use App\Services\SawRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function sawTestProject(array $attributes = []): Project
{
    return Project::create(array_merge([
        'name' => 'Proyek Uji SAW',
        'company_name' => 'PT Uji SAW',
        'category' => 'Household & Community',
        'country' => 'Peru',
        'location' => 'Peru',
        'standard' => 'Gold Standard',
        'registry' => 'GOLD',
        'registry_status' => 'Gold Standard Certified Project',
        'verification_status' => 'approved',
        'eligible_supply' => 1000,
        'price_per_ton_usd' => 10,
        'project_code' => 'SAW-'.Str::upper(Str::random(8)),
    ], $attributes));
}

function sawTestBuyer(?array $importance = null, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'role' => 'buyer',
        'account_category' => 'personal',
        'status' => 'verified',
    ], $attributes));

    if ($importance !== null) {
        UserProjectPreference::create([
            'user_id' => $user->id,
            'importance' => $importance,
        ]);
    }

    return $user;
}

test('empty eligible set yields empty ranking with equal weights', function () {
    $user = sawTestBuyer();

    $result = app(SawRecommendationService::class)->recommend($user, collect());

    expect($result['rankings'])->toBeEmpty()
        ->and($result['total_ranked'])->toBe(0)
        ->and(array_sum($result['weights']))->toEqualWithDelta(1.0, 1e-9);
});

test('single candidate gets rank one and score from non-neutral criteria', function () {
    $user = sawTestBuyer();
    $project = sawTestProject();

    $result = app(SawRecommendationService::class)->recommend($user, collect([$project]));

    $ranked = $result['rankings']->first();

    // quality: certifications null -> netral 0.5; standard/price/supply: satu-satunya
    // (max = min) -> 1.0; location: user tanpa alamat -> null -> netral 0.5
    expect($ranked->saw_rank)->toBe(1)
        ->and($ranked->saw_score)->toBeGreaterThan(0.5)
        ->and($ranked->saw_score)->toBeLessThanOrEqual(1.0)
        ->and($ranked->saw_normalized_values['price'])->toBe(1.0)
        ->and($ranked->saw_normalized_values['location'])->toBe(0.5);
});

test('benefit criterion is normalized as x over max', function () {
    $user = sawTestBuyer();
    $low = sawTestProject(['certifications' => 'Emission Reduction']);
    $high = sawTestProject(['certifications' => 'Emission Reduction, ICVCM CCP']);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$low, $high]));

    $normalizedLow = $result['rankings']->firstWhere('id', $low->id)->saw_normalized_values['quality'];
    $normalizedHigh = $result['rankings']->firstWhere('id', $high->id)->saw_normalized_values['quality'];

    expect($normalizedHigh)->toBe(1.0)
        ->and($normalizedLow)->toBeLessThan(1.0)
        ->and($normalizedLow)->toBeGreaterThan(0.0);
});

test('cost criterion is normalized as min over x', function () {
    $user = sawTestBuyer();
    $cheap = sawTestProject(['price_per_ton_usd' => 8]);
    $expensive = sawTestProject(['price_per_ton_usd' => 16]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$cheap, $expensive]));

    $cheapNorm = $result['rankings']->firstWhere('id', $cheap->id)->saw_normalized_values['price'];
    $expensiveNorm = $result['rankings']->firstWhere('id', $expensive->id)->saw_normalized_values['price'];

    expect($cheapNorm)->toBe(1.0)
        ->and($expensiveNorm)->toBe(0.5);
});

test('identical column values give every candidate full score on that criterion', function () {
    $user = sawTestBuyer();
    $first = sawTestProject(['price_per_ton_usd' => 12]);
    $second = sawTestProject(['price_per_ton_usd' => 12]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$first, $second]));

    expect($result['rankings']->firstWhere('id', $first->id)->saw_normalized_values['price'])->toBe(1.0)
        ->and($result['rankings']->firstWhere('id', $second->id)->saw_normalized_values['price'])->toBe(1.0);
});

test('null values are neutral and never exclude the project', function () {
    $user = sawTestBuyer();
    $withData = sawTestProject(['certifications' => 'Emission Reduction, ICVCM CCP']);
    $withoutData = sawTestProject([
        'certifications' => null,
        'price_per_ton_usd' => null,
        'registry' => null,
        'standard' => null,
    ]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$withData, $withoutData]));

    // Proyek tanpa data tetap masuk ranking (tidak dieksklusikan oleh data hilang)
    expect($result['rankings'])->toHaveCount(2)
        ->and($result['rankings']->firstWhere('id', $withoutData->id)->saw_normalized_values['quality'])->toBe(0.5)
        ->and($result['rankings']->firstWhere('id', $withoutData->id)->saw_normalized_values['price'])->toBe(0.5)
        ->and($result['rankings']->firstWhere('id', $withoutData->id)->saw_normalized_values['standard'])->toBe(0.5);
});

test('column entirely null gives neutral score for all candidates', function () {
    $user = sawTestBuyer();
    $first = sawTestProject(['certifications' => null]);
    $second = sawTestProject(['certifications' => null]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$first, $second]));

    expect($result['rankings']->every(
        fn (Project $p) => $p->saw_normalized_values['quality'] === 0.5
    ))->toBeTrue();
});

test('non-positive values across the column are handled safely', function () {
    $user = sawTestBuyer();
    $first = sawTestProject(['eligible_supply' => 0]);
    $second = sawTestProject(['eligible_supply' => 0]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$first, $second]));

    // Defensif: kolom benefit seluruhnya <= 0 -> r = 0, skor tetap valid 0..1
    expect($result['rankings']->every(
        fn (Project $p) => $p->saw_normalized_values['supply'] === 0.0
            && $p->saw_score >= 0.0
            && $p->saw_score <= 1.0
    ))->toBeTrue();
});

test('weights are p_j over sum and out-of-scale priorities are clamped', function () {
    $service = app(SawRecommendationService::class);

    // Tanpa preferensi: bobot setara
    $equal = $service->weightsForImportance(null);
    expect(array_sum($equal))->toEqualWithDelta(1.0, 1e-9)
        ->and($equal['quality'])->toEqualWithDelta(0.2, 1e-9);

    // p = (5,1,1,1,1) -> w_quality = 5/9
    $weights = $service->weightsForImportance([
        'quality' => 5,
        'standard' => 1,
        'price' => 1,
        'location' => 1,
        'supply' => 1,
    ]);
    expect($weights['quality'])->toEqualWithDelta(5 / 9, 1e-9)
        ->and(array_sum($weights))->toEqualWithDelta(1.0, 1e-9);

    // Clamp: 0 -> 1, 99 -> 5; kriteria hilang -> default 3
    // (1 + 5 + 3 + 3 + 3 = 15)
    $clamped = $service->weightsForImportance([
        'quality' => 0,
        'standard' => 99,
        'price' => 3,
        // location & supply hilang
    ]);
    expect($clamped['standard'])->toEqualWithDelta(5 / 15, 1e-9)
        ->and($clamped['location'])->toEqualWithDelta(3 / 15, 1e-9)
        ->and($clamped['supply'])->toEqualWithDelta(3 / 15, 1e-9)
        ->and(array_sum($clamped))->toEqualWithDelta(1.0, 1e-9);
});

test('personalization: two users rank the same projects differently', function () {
    $priceFirst = sawTestProject([
        'name' => 'Murah Tapi Biasa',
        'price_per_ton_usd' => 8,
        'certifications' => 'Emission Reduction',
        'eligible_supply' => 500,
    ]);
    $qualityFirst = sawTestProject([
        'name' => 'Mahal Tapi Tersertifikasi',
        'price_per_ton_usd' => 50,
        'certifications' => 'Emission Reduction, ICVCM CCP, CORSIA 2024-2026 (First Phase)',
        'eligible_supply' => 500,
    ]);

    $priceHawk = sawTestBuyer([
        'quality' => 1, 'standard' => 1, 'price' => 5, 'location' => 1, 'supply' => 1,
    ]);
    $qualityHawk = sawTestBuyer([
        'quality' => 5, 'standard' => 1, 'price' => 1, 'location' => 1, 'supply' => 1,
    ]);

    $candidates = collect([$priceFirst, $qualityFirst]);
    $rankingA = app(SawRecommendationService::class)->recommend($priceHawk, $candidates);
    $rankingB = app(SawRecommendationService::class)->recommend($qualityHawk, $candidates);

    expect($rankingA['rankings']->first()->id)->toBe($priceFirst->id)
        ->and($rankingB['rankings']->first()->id)->toBe($qualityFirst->id)
        ->and($rankingA['weights']['price'])->toBe(5 / 9)
        ->and($rankingB['weights']['quality'])->toBe(5 / 9);
});

test('location criterion rewards matching user address and stays neutral without one', function () {
    $withAddress = sawTestBuyer(['quality' => 1, 'standard' => 1, 'price' => 1, 'location' => 5, 'supply' => 1], [
        'country' => 'Peru',
    ]);
    $withoutAddress = sawTestBuyer(['quality' => 1, 'standard' => 1, 'price' => 1, 'location' => 5, 'supply' => 1]);

    $peru = sawTestProject(['country' => 'Peru', 'location' => 'Peru']);
    $brazil = sawTestProject(['country' => 'Brazil', 'location' => 'Brazil']);
    $candidates = collect([$peru, $brazil]);

    $service = app(SawRecommendationService::class);

    // User berdomisili di Peru -> proyek Peru menang
    $rankingAddressed = $service->recommend($withAddress, $candidates);
    expect($rankingAddressed['rankings']->first()->id)->toBe($peru->id)
        ->and($rankingAddressed['rankings']->firstWhere('id', $peru->id)->saw_normalized_values['location'])->toBe(1.0)
        ->and($rankingAddressed['rankings']->firstWhere('id', $brazil->id)->saw_normalized_values['location'])->toBe(0.0);

    // User tanpa data alamat -> kriteria netral, tidak ada yang diuntungkan
    $rankingNoAddress = $service->recommend($withoutAddress, $candidates);
    expect($rankingNoAddress['rankings']->every(
        fn (Project $p) => $p->saw_normalized_values['location'] === 0.5
    ))->toBeTrue();
});

test('category filter is applied after ranking and capped at five per category', function () {
    $projects = [];

    foreach (range(1, 7) as $i) {
        $projects[] = sawTestProject([
            'name' => "Proyek Kategori Uji {$i}",
            'category' => 'Renewable Energy',
            'price_per_ton_usd' => 10 + $i,
        ]);
    }

    $projects[] = sawTestProject([
        'name' => 'Proyek Kategori Lain',
        'category' => 'Agriculture',
    ]);

    $user = sawTestBuyer();
    $candidates = collect($projects);
    $service = app(SawRecommendationService::class);

    // Tanpa filter: 8 ter-ranking
    $all = $service->recommend($user, $candidates);
    expect($all['total_ranked'])->toBe(8);

    // Filter kategori: maksimal 5, semua dari kategori terpilih
    $filtered = $service->recommend($user, $candidates, 'Renewable Energy');
    expect($filtered['total_ranked'])->toBe(8) // normalisasi tetap pada seluruh set
        ->and($filtered['rankings'])->toHaveCount(5)
        ->and($filtered['rankings']->every(
            fn (Project $p) => $p->category === 'Renewable Energy'
        ))->toBeTrue();

    // Kategori kecil: semua masuk
    $small = $service->recommend($user, $candidates, 'Agriculture');
    expect($small['rankings'])->toHaveCount(1)
        ->and($small['rankings']->first()->name)->toBe('Proyek Kategori Lain');
});

test('ties are broken deterministically by project code', function () {
    $user = sawTestBuyer();
    $alpha = sawTestProject(['project_code' => 'AA-1', 'price_per_ton_usd' => 10]);
    $beta = sawTestProject(['project_code' => 'BB-2', 'price_per_ton_usd' => 10]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$beta, $alpha]));

    expect($result['rankings']->first()->project_code)->toBe('AA-1')
        ->and($result['rankings']->last()->project_code)->toBe('BB-2');
});

test('reasons summarize only data that exists on the project', function () {
    $user = sawTestBuyer(null, ['country' => 'Peru']);
    $project = sawTestProject([
        'certifications' => 'Emission Reduction, ICVCM CCP',
        'price_per_ton_usd' => 9,
        'eligible_supply' => 12345,
    ]);

    $result = app(SawRecommendationService::class)->recommend($user, collect([$project]));

    $reasons = $result['rankings']->first()->saw_reasons;

    expect($reasons)->not->toBeEmpty()
        ->and($reasons[0])->toContain('Lokasi proyek sesuai')
        ->and(collect($reasons)->implode(' | '))->toContain('$9');
});
